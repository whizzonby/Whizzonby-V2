<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\BusinessDevelopment\CrmPrivacy;
use App\Modules\BusinessDevelopment\DuplicateDetector;
use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Enums\RelationshipType;
use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\BusinessDevelopment\RecordMerger;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Identity\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §8–§10, §39: organisations, contacts, duplicate detection, merging and privacy.
*/

beforeEach(fn () => $this->actingAs(admin()));

describe('organisations', function () {
    it('normalises website and registration keys and supports several relationship types', function () {
        $o = crmOrganisation(['website' => 'https://www.Example-Council.gov.uk/about', 'registration_number' => 'sc 123 456']);
        expect($o->website_domain)->toBe('example-council.gov.uk')->and($o->registration_key)->toBe('SC123456');

        $o->syncRelationshipTypes([RelationshipType::ProspectiveClient, RelationshipType::GovernmentBuyer]);
        $o->syncRelationshipTypes([...$o->relationshipTypes(), RelationshipType::Partner]);
        expect(array_map(fn ($t) => $t->value, $o->relationshipTypes()))->toEqualCanonicalizing(['prospective_client', 'government_buyer', 'partner']);
    });

    it('archives without deleting history', function () {
        $o = crmOrganisation();
        $c = crmContact(['organisation_id' => $o->id]);
        $o->forceFill(['archived_at' => now()])->save();
        expect(Organisation::query()->active()->find($o->id))->toBeNull()
            ->and(Organisation::query()->find($o->id))->not->toBeNull()
            ->and($c->refresh()->organisation_id)->toBe($o->id);
    });
});

describe('duplicate detection', function () {
    it('flags strong matches as likely and similar names only as possible', function () {
        $existing = crmOrganisation(['name' => 'Example Borough Council', 'website' => 'example.gov.uk', 'registration_number' => 'GB123']);
        $d = app(DuplicateDetector::class);

        $byDomain = $d->organisations(['name' => 'Something else', 'website' => 'https://www.example.gov.uk']);
        expect($byDomain[0]['organisation']->id)->toBe($existing->id)->and($byDomain[0]['strength'])->toBe('likely');

        $byEmail = $d->organisations(['name' => 'X', 'email' => 'buyer@example.gov.uk']);
        expect($byEmail[0]['strength'])->toBe('likely');

        $byName = $d->organisations(['name' => 'The Example Borough Council Ltd']);
        expect($byName[0]['strength'])->toBe('possible')->and($byName[0]['reasons'])->toContain('Same name');

        // Free webmail domains never identify an organisation.
        expect($d->organisations(['name' => 'Q', 'email' => 'someone@gmail.com']))->toBe([]);
    });

    it('matches contacts by normalised email', function () {
        $c = crmContact(['email' => 'Ada@Example.test']);
        expect(app(DuplicateDetector::class)->contactsByEmail(' ada@example.TEST ')->pluck('id')->all())->toBe([$c->id]);
    });
});

describe('merging', function () {
    it('moves every related record, keeps restrictions and archives the merged record, in one transaction', function () {
        $keep = crmOrganisation(['name' => 'Keep Ltd', 'tags' => ['public-sector']]);
        $merge = crmOrganisation(['name' => 'Keep Limited', 'website' => 'keep.example', 'tags' => ['framework'], 'notes' => 'Met at event']);
        $merge->syncRelationshipTypes([RelationshipType::Partner]);
        $contact = crmContact(['organisation_id' => $merge->id]);
        $opportunity = crmOpportunity(['organisation_id' => $merge->id]);
        $activity = Activity::query()->create(['subject' => 'Call', 'type' => 'call', 'occurred_at' => now(), 'organisation_id' => $merge->id]);
        $contract = new Contract;
        $contract->fill(['title' => 'Support', 'contract_type' => 'retainer', 'organisation_id' => $merge->id]);
        $contract->save();

        $preview = app(RecordMerger::class)->previewOrganisations($keep, $merge);
        expect($preview['fill'])->toHaveKey('website')->and($preview['moves'])->toHaveKeys(['contacts.organisation_id', 'contracts.organisation_id']);

        $result = app(RecordMerger::class)->mergeOrganisations($keep, $merge, admin());
        expect($result->website)->toBe('keep.example')
            ->and($result->tags)->toEqualCanonicalizing(['public-sector', 'framework'])
            ->and($result->notes)->toContain('Met at event')
            ->and(array_map(fn ($t) => $t->value, $result->relationshipTypes()))->toContain('partner');
        foreach ([$contact, $opportunity, $activity, $contract] as $record) {
            expect($record->refresh()->organisation_id)->toBe($keep->id);
        }
        expect($merge->refresh()->merged_into_id)->toBe($keep->id)->and($merge->archived_at)->not->toBeNull()
            ->and(AuditLog::query()->where('event', 'organisation.merged')->exists())->toBeTrue();
    });

    it('keeps the more restrictive marketing preference and any do-not-contact or legal hold', function () {
        $keep = crmContact(['email' => 'same@example.test']);
        $keep->forceFill(['marketing_status' => MarketingStatus::OptedIn])->save();
        $merge = crmContact(['email' => 'same@example.test', 'do_not_contact' => true]);
        $merge->forceFill(['marketing_status' => MarketingStatus::OptedOut, 'legal_hold' => true])->save();

        $result = app(RecordMerger::class)->mergeContacts($keep, $merge, admin());
        expect($result->marketing_status)->toBe(MarketingStatus::OptedOut)
            ->and($result->do_not_contact)->toBeTrue()
            ->and($result->legal_hold)->toBeTrue();
    });

    it('requires the merge permission and refuses to merge a record into itself', function () {
        $a = crmOrganisation();
        $b = crmOrganisation();
        expect(fn () => app(RecordMerger::class)->mergeOrganisations($a, $b, admin(Role::ProcurementManager)))->toThrow(AuthorizationException::class)
            ->and(fn () => app(RecordMerger::class)->mergeOrganisations($a, $a, admin()))->toThrow(ValidationException::class);
    });
});

describe('privacy', function () {
    it('erases a contact but keeps commercial history and a hashed suppression entry', function () {
        $c = crmContact(['email' => 'erase.me@example.test']);
        $opportunity = crmOpportunity(['contact_id' => $c->id]);
        app(CrmPrivacy::class)->optOutOfMarketing($c, admin());
        app(CrmPrivacy::class)->erase($c->refresh(), admin(), 'Data subject request', suppress: true);

        $c->refresh();
        expect($c->email)->toBeNull()->and($c->first_name)->toBe('Erased')->and($c->erased_at)->not->toBeNull()
            ->and($opportunity->refresh()->contact_id)->toBe($c->id)
            ->and(Suppression::blocks('erase.me@example.test', 'marketing'))->toBeTrue()
            ->and(Suppression::query()->where('email_hash', 'like', '%erase%')->exists())->toBeFalse();
    });

    it('refuses erasure under a legal hold', function () {
        $c = crmContact();
        app(CrmPrivacy::class)->setLegalHold($c, admin(), true, 'Dispute');
        expect(fn () => app(CrmPrivacy::class)->erase($c->refresh(), admin(), 'Request', false))->toThrow(ValidationException::class);
    });

    it('does not treat unknown marketing status as consent', function () {
        $c = crmContact();
        expect($c->marketing_status)->toBe(MarketingStatus::Unknown)->and($c->mayReceiveMarketing())->toBeFalse()->and($c->mayBeContacted())->toBeTrue();
    });

    it('keeps personal details out of the audit log', function () {
        crmContact(['email' => 'private.person@example.test', 'first_name' => 'Privata']);
        $log = AuditLog::query()->where('auditable_type', (new Contact)->getMorphClass())->get()->map(fn ($l) => json_encode($l->new_values))->implode(' ');
        expect($log)->not->toContain('private.person@example.test')->and($log)->not->toContain('Privata');
    });
});
