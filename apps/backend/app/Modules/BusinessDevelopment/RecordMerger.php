<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Controlled merging of duplicate organisations and contacts (spec §10).
 *
 * - `preview*()` shows exactly what will change; `merge*()` runs only after confirmation.
 * - One transaction with both rows locked. Every related record (enquiry-derived leads, contacts,
 *   opportunities, activities, communications, procurement, proposals, quotations, contracts,
 *   documents: see RecordReferences) is re-pointed to the kept record.
 * - The merged record is kept, archived and marked "merged into", so its audit history and
 *   reference survive. Nothing is deleted.
 * - Restrictions win: do-not-contact and legal holds are kept if either record has them, and the
 *   more restrictive marketing preference is kept (opted out > unknown > opted in).
 */
class RecordMerger
{
    /** Fields the kept record takes from the merged one when it has no value of its own. */
    private const ORG_FILL = ['legal_name', 'trading_name', 'website', 'country', 'region', 'industry_id', 'registration_number', 'email', 'phone', 'address', 'assigned_to', 'lead_source'];

    private const CONTACT_FILL = ['organisation_id', 'job_title', 'department', 'email', 'phone', 'country', 'preferred_channel', 'assigned_to', 'next_follow_up_on'];

    /** @return array{fill:array<string,mixed>, moves:array<string,int>, notes:list<string>} */
    public function previewOrganisations(Organisation $keep, Organisation $merge): array
    {
        $this->guard($keep, $merge);
        $fill = [];
        foreach (self::ORG_FILL as $f) {
            if (blank($keep->{$f}) && filled($merge->{$f})) {
                $fill[$f] = $merge->{$f};
            }
        }

        return ['fill' => $fill, 'moves' => $this->counts('organisation', $merge->id), 'notes' => array_values(array_filter([
            'Relationship types and tags are combined.',
            filled($merge->notes) ? 'The merged organisation\'s notes are appended.' : null,
            "{$merge->name} is archived and marked as merged into {$keep->name}. Its history is kept.",
        ]))];
    }

    public function mergeOrganisations(Organisation $keep, Organisation $merge, User $actor): Organisation
    {
        $this->authorise($actor);
        $this->guard($keep, $merge);

        return DB::transaction(function () use ($keep, $merge, $actor) {
            /** @var Organisation $k */
            $k = Organisation::query()->lockForUpdate()->findOrFail($keep->id);
            /** @var Organisation $m */
            $m = Organisation::query()->lockForUpdate()->findOrFail($merge->id);
            $this->guard($k, $m);
            $preview = $this->previewOrganisations($k, $m);

            foreach ($preview['fill'] as $f => $v) {
                $k->{$f} = $v;
            }
            $k->tags = array_values(array_unique([...($k->tags ?? []), ...($m->tags ?? [])])) ?: null;
            if (filled($m->notes)) {
                $k->notes = trim(($k->notes ? $k->notes."\n\n" : '')."[Merged from {$m->name}]\n{$m->notes}");
            }
            $k->save();
            $k->syncRelationshipTypes([...$k->relationshipTypes(), ...$m->relationshipTypes()]);

            $moved = $this->repoint('organisation', $m->id, $k->id);

            $m->forceFill(['merged_into_id' => $k->id, 'archived_at' => now(), 'archived_by' => $actor->id])->save();
            app(AuditLogger::class)->record('organisation.merged', $k, "Merged {$m->name} (#{$m->id}) into {$k->name}", new: ['moved' => $moved]);

            return $k->refresh();
        });
    }

    /** @return array{fill:array<string,mixed>, moves:array<string,int>, notes:list<string>} */
    public function previewContacts(Contact $keep, Contact $merge): array
    {
        $this->guard($keep, $merge);
        $fill = [];
        foreach (self::CONTACT_FILL as $f) {
            if (blank($keep->{$f}) && filled($merge->{$f})) {
                $fill[$f] = $merge->{$f};
            }
        }
        $marketing = $this->restrictive($keep->marketing_status, $merge->marketing_status);
        $notes = ["{$merge->full_name} is archived and marked as merged. Their history is kept."];
        if ($marketing !== $keep->marketing_status) {
            $notes[] = "Marketing preference becomes \"{$marketing->label()}\" (the more restrictive of the two).";
        }
        if ($merge->do_not_contact && ! $keep->do_not_contact) {
            $notes[] = 'Do-not-contact is kept from the merged contact.';
        }
        if ($merge->legal_hold && ! $keep->legal_hold) {
            $notes[] = 'The legal hold is kept from the merged contact.';
        }

        return ['fill' => $fill, 'moves' => $this->counts('contact', $merge->id), 'notes' => $notes];
    }

    public function mergeContacts(Contact $keep, Contact $merge, User $actor): Contact
    {
        $this->authorise($actor);
        $this->guard($keep, $merge);

        return DB::transaction(function () use ($keep, $merge) {
            /** @var Contact $k */
            $k = Contact::query()->lockForUpdate()->findOrFail($keep->id);
            /** @var Contact $m */
            $m = Contact::query()->lockForUpdate()->findOrFail($merge->id);
            $this->guard($k, $m);
            foreach ($this->previewContacts($k, $m)['fill'] as $f => $v) {
                $k->{$f} = $v;
            }
            $marketing = $this->restrictive($k->marketing_status, $m->marketing_status);
            if ($marketing !== $k->marketing_status) {
                $k->forceFill(['marketing_status' => $marketing, 'marketing_status_at' => now()]);
            }
            $k->do_not_contact = $k->do_not_contact || $m->do_not_contact;
            $k->forceFill(['legal_hold' => $k->legal_hold || $m->legal_hold]);
            $k->restriction_note = $this->join($k->restriction_note, $m->restriction_note);
            if (filled($m->notes)) {
                $k->notes = trim(($k->notes ? $k->notes."\n\n" : '')."[Merged from {$m->full_name}]\n{$m->notes}");
            }
            if ($m->last_contacted_at !== null && ($k->last_contacted_at === null || $m->last_contacted_at->gt($k->last_contacted_at))) {
                $k->forceFill(['last_contacted_at' => $m->last_contacted_at]);
            }
            $k->save();

            $moved = $this->repoint('contact', $m->id, $k->id);
            $m->forceFill(['merged_into_id' => $k->id, 'archived_at' => now()])->save();
            app(AuditLogger::class)->record('contact.merged', $k, "Merged contact #{$m->id} into #{$k->id}", new: ['moved' => $moved]);

            return $k->refresh();
        });
    }

    /** opted out > unknown > opted in */
    public function restrictive(MarketingStatus $a, MarketingStatus $b): MarketingStatus
    {
        $rank = [MarketingStatus::OptedOut->value => 3, MarketingStatus::Unknown->value => 2, MarketingStatus::OptedIn->value => 1];

        return $rank[$a->value] >= $rank[$b->value] ? $a : $b;
    }

    /** @return array<string,int> */
    private function counts(string $entity, int $id): array
    {
        $out = [];
        foreach (RecordReferences::for($entity) as [$table, $column]) {
            $n = DB::table($table)->where($column, $id)->count();
            if ($n > 0) {
                $out["{$table}.{$column}"] = $n;
            }
        }

        return $out;
    }

    /** @return array<string,int> */
    private function repoint(string $entity, int $from, int $to): array
    {
        $moved = [];
        foreach (RecordReferences::for($entity) as [$table, $column]) {
            $n = DB::table($table)->where($column, $from)->update([$column => $to]);
            if ($n > 0) {
                $moved["{$table}.{$column}"] = $n;
            }
        }

        return $moved;
    }

    private function guard(Organisation|Contact $keep, Organisation|Contact $merge): void
    {
        if ($keep->id === $merge->id) {
            throw ValidationException::withMessages(['merge' => 'Choose two different records.']);
        }
        if ($keep->merged_into_id !== null || $merge->merged_into_id !== null) {
            throw ValidationException::withMessages(['merge' => 'One of these records has already been merged.']);
        }
        if ($keep instanceof Contact && ($keep->erased_at !== null || $merge->erased_at !== null)) {
            throw ValidationException::withMessages(['merge' => 'Erased contacts cannot be merged.']);
        }
    }

    private function authorise(User $actor): void
    {
        if (! $actor->canDo(Permission::CrmRecordsMerge)) {
            throw new AuthorizationException('You are not permitted to merge records.');
        }
    }

    private function join(?string $a, ?string $b): ?string
    {
        $parts = array_values(array_unique(array_filter([trim((string) $a), trim((string) $b)])));

        return $parts === [] ? null : mb_substr(implode(' / ', $parts), 0, 500);
    }
}
