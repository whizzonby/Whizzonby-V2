<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\BusinessDevelopment\Models\Communication;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Data protection operations on CRM contacts (spec §39).
 *
 * - Marketing opt-out and do-not-contact are recorded on the contact and in the suppression list.
 * - Access requests: `export()` returns the personal data held about a contact.
 * - Erasure anonymises the contact (name, email, phone, notes) instead of deleting it, so the
 *   commercial history (opportunities, proposals) stays intact. Communications recorded with the
 *   contact lose their bodies and addresses. A suppression entry (an HMAC of the address, never
 *   the address) is kept when the person opted out or asked not to be contacted.
 * - A legal hold blocks erasure until it is lifted (with a reason).
 * - No retention period is applied automatically to CRM contacts: proposed review periods are in
 *   docs/business/CRM_OWNER_ACTIONS.md for owner and legal review.
 */
class CrmPrivacy
{
    public function optOutOfMarketing(Contact $c, User $actor, string $reason = 'Asked not to receive marketing'): void
    {
        $this->authorise($actor, Permission::CrmContactsManage);
        $c->forceFill(['marketing_status' => MarketingStatus::OptedOut, 'marketing_status_at' => now()])->save();
        if ($c->email) {
            Suppression::record($c->email, 'marketing', $reason);
        }
        app(AuditLogger::class)->record('contact.marketing_opt_out', $c, $reason);
    }

    public function doNotContact(Contact $c, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::CrmContactsManage);
        $c->forceFill(['do_not_contact' => true, 'restriction_note' => mb_substr($reason, 0, 500)])->save();
        if ($c->email) {
            Suppression::record($c->email, 'all', $reason);
        }
        app(AuditLogger::class)->record('contact.do_not_contact', $c, 'Do-not-contact recorded');
    }

    public function setLegalHold(Contact $c, User $actor, bool $hold, string $reason): void
    {
        $this->authorise($actor, Permission::CrmContactsPrivacy);
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Record the reason for the legal hold decision.']);
        }
        $c->forceFill(['legal_hold' => $hold])->save();
        app(AuditLogger::class)->record($hold ? 'contact.legal_hold_set' : 'contact.legal_hold_lifted', $c, $reason);
    }

    /** @return array<string,mixed> the personal data held about the contact (for an access request) */
    public function export(Contact $c, User $actor): array
    {
        $this->authorise($actor, Permission::CrmContactsPrivacy);
        app(AuditLogger::class)->record('contact.exported', $c, 'Personal data exported for an access request');

        return [
            'contact' => $c->only(['first_name', 'last_name', 'job_title', 'department', 'email', 'phone', 'country',
                'preferred_channel', 'relationship_role', 'source', 'source_detail', 'purpose', 'marketing_status',
                'do_not_contact', 'restriction_note', 'notes', 'created_at', 'last_contacted_at']),
            'organisation' => $c->organisation?->name,
            'activities' => Activity::query()->where('contact_id', $c->id)->get(['subject', 'type', 'occurred_at', 'outcome'])->toArray(),
            'communications' => Communication::query()->where('contact_id', $c->id)->get(['direction', 'channel', 'subject', 'occurred_at', 'status'])->toArray(),
            'suppressed' => $c->email ? Suppression::blocks($c->email, 'marketing') : false,
        ];
    }

    public function erase(Contact $c, User $actor, string $reason, bool $suppress): void
    {
        $this->authorise($actor, Permission::CrmContactsPrivacy);
        if ($c->legal_hold) {
            throw ValidationException::withMessages(['legal_hold' => 'This contact is under a legal hold. Lift the hold (with a reason) before erasing.']);
        }
        if ($c->erased_at !== null) {
            return;
        }
        DB::transaction(function () use ($c, $reason, $suppress) {
            if ($c->email && ($suppress || $c->do_not_contact || $c->marketing_status === MarketingStatus::OptedOut)) {
                Suppression::record($c->email, $c->do_not_contact ? 'all' : 'marketing', 'Kept after erasure: '.$reason);
            }
            Communication::query()->where('contact_id', $c->id)->update(['body' => null, 'from_address' => null, 'to_addresses' => null]);
            Activity::query()->where('contact_id', $c->id)->update(['notes' => null]);
            $c->forceFill([
                'first_name' => 'Erased', 'last_name' => 'contact', 'job_title' => null, 'department' => null,
                'email' => null, 'phone' => null, 'notes' => null, 'restriction_note' => null, 'source_detail' => null,
                'do_not_contact' => true, 'marketing_status' => MarketingStatus::OptedOut, 'erased_at' => now(), 'archived_at' => now(),
            ])->save();
        });
        app(AuditLogger::class)->record('contact.erased', $c, 'Personal data erased: '.mb_substr($reason, 0, 200));
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}
