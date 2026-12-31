<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\ContactSource;
use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\OpportunityType;
use App\Modules\BusinessDevelopment\Enums\OrganisationType;
use App\Modules\BusinessDevelopment\Enums\RelationshipStatus;
use App\Modules\BusinessDevelopment\Enums\RelationshipType;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Converts an enquiry (website or procurement) into CRM records (spec §12).
 *
 * Steps, all in one transaction with the enquiry row locked:
 *   1. link an existing organisation, create one, or none;
 *   2. link an existing contact, create one from the enquiry (source and purpose recorded), or none;
 *   3. create a lead or an opportunity, assigned to a responsible person;
 *   4. optionally schedule a follow-up task.
 *
 * Idempotent: an enquiry yields at most one lead (unique enquiry_id) and one opportunity. A second
 * attempt, including a concurrent one, returns the records created the first time. The enquiry
 * and its reference are kept unchanged apart from moving New → Under review.
 */
class EnquiryConversion
{
    public function __construct(
        private readonly DuplicateDetector $duplicates,
        private readonly TaskService $tasks,
    ) {}

    /** The records already created from this enquiry, if any. @return array{lead:?Lead,opportunity:?CommercialOpportunity} */
    public function existing(Enquiry $enquiry): array
    {
        return [
            'lead' => Lead::query()->where('enquiry_id', $enquiry->id)->first(),
            'opportunity' => CommercialOpportunity::query()->where('enquiry_id', $enquiry->id)->first(),
        ];
    }

    /**
     * @param  array{organisation_mode:string, organisation_id?:?int, organisation_name?:?string, organisation_type?:?string,
     *               contact_mode:string, contact_id?:?int, allow_duplicate_contact?:bool,
     *               create?:string, title?:?string, assigned_to?:?int, follow_up_at?:?string, follow_up_timezone?:?string}  $o
     * @return array{lead:?Lead,opportunity:?CommercialOpportunity,organisation:?Organisation,contact:?Contact,created:bool}
     */
    public function convert(Enquiry $enquiry, User $actor, array $o): array
    {
        if (! $actor->canDo(Permission::CrmLeadsConvert) || ! $actor->canDo(Permission::EnquiriesView)) {
            throw new AuthorizationException('You are not permitted to convert enquiries.');
        }
        if ($enquiry->isSpam()) {
            throw ValidationException::withMessages(['enquiry' => 'Spam enquiries are not converted.']);
        }

        return DB::transaction(function () use ($enquiry, $actor, $o) {
            /** @var Enquiry $locked */
            $locked = Enquiry::query()->lockForUpdate()->findOrFail($enquiry->id);
            $existing = $this->existing($locked);
            $wantOpportunity = ($o['create'] ?? 'lead') === 'opportunity';
            if ($existing['lead'] !== null || ($wantOpportunity && $existing['opportunity'] !== null)) {
                return $existing + ['organisation' => null, 'contact' => null, 'created' => false];
            }

            $organisation = $this->organisation($locked, $actor, $o);
            $contact = $this->contact($locked, $actor, $o, $organisation);
            $procurement = $locked->category === EnquiryCategory::Procurement;
            $title = trim((string) ($o['title'] ?? '')) ?: $this->defaultTitle($locked, $organisation);
            $assignee = $this->assignee($o['assigned_to'] ?? null);
            $serviceIds = $this->serviceIds($locked);

            $lead = null;
            $opportunity = null;
            if ($wantOpportunity) {
                $opportunity = app(PipelineWorkflow::class)->create($actor, [
                    'title' => $title,
                    'organisation_id' => $organisation?->id,
                    'contact_id' => $contact?->id,
                    'opportunity_type' => $procurement ? OpportunityType::Procurement->value : OpportunityType::DirectEngagement->value,
                    'description' => $locked->description,
                    'assigned_to' => $assignee?->id,
                ], ['enquiry_id' => $locked->id, 'marketing_campaign_id' => $locked->marketing_campaign_id, 'channel' => $locked->channel], $serviceIds);
            } else {
                if (! $actor->canDo(Permission::CrmLeadsManage)) {
                    throw new AuthorizationException('You are not permitted to create leads.');
                }
                $lead = new Lead;
                $lead->fill([
                    'title' => $title,
                    'organisation_id' => $organisation?->id,
                    'contact_id' => $contact?->id,
                    'source' => $procurement ? LeadSource::ProcurementEnquiry : LeadSource::WebsiteEnquiry,
                    'source_reference' => $locked->reference,
                    'description' => $locked->description,
                    'assigned_to' => $assignee?->id,
                ]);
                // Sprint 6: marketing attribution travels with the record (ADR-050).
                $lead->forceFill(['enquiry_id' => $locked->id, 'status' => LeadStatus::New, 'marketing_campaign_id' => $locked->marketing_campaign_id, 'channel' => $locked->channel]);
                $lead->save();
                $lead->services()->sync($serviceIds);
                app(LeadWorkflow::class)->recordCreated($lead, $actor, "Created from enquiry {$locked->reference}");
                app(CrmNotifications::class)->leadAssigned($lead, $actor);
            }

            if (! empty($o['follow_up_at'])) {
                $tz = (string) ($o['follow_up_timezone'] ?? 'Europe/London');
                $this->tasks->create($actor, [
                    'title' => "Follow up enquiry {$locked->reference}",
                    'description' => "Respond to {$locked->full_name}".($organisation ? " ({$organisation->name})" : '').'.',
                    'assigned_to' => $assignee->id ?? $actor->id,
                    'due_at' => Carbon::parse((string) $o['follow_up_at'], $tz),
                    'due_timezone' => $tz,
                ], $lead ?? $opportunity);
            }

            if ($locked->status === EnquiryStatus::New) {
                $locked->update(['status' => EnquiryStatus::UnderReview]);
            }
            app(AuditLogger::class)->record('enquiry.converted', $locked, sprintf('Enquiry %s converted to %s', $locked->reference,
                $lead ? "lead {$lead->reference}" : 'opportunity '.($opportunity->reference ?? '')));

            return ['lead' => $lead, 'opportunity' => $opportunity, 'organisation' => $organisation, 'contact' => $contact, 'created' => true];
        });
    }

    /** @param array<string,mixed> $o */
    private function organisation(Enquiry $e, User $actor, array $o): ?Organisation
    {
        return match ($o['organisation_mode'] ?? 'none') {
            'existing' => Organisation::query()->active()->findOr((int) ($o['organisation_id'] ?? 0),
                fn () => throw ValidationException::withMessages(['organisation_id' => 'Choose an existing, active organisation.'])),
            'new' => $this->newOrganisation($e, $actor, $o),
            default => null,
        };
    }

    /** @param array<string,mixed> $o */
    private function newOrganisation(Enquiry $e, User $actor, array $o): Organisation
    {
        if (! $actor->canDo(Permission::CrmOrganisationsManage)) {
            throw new AuthorizationException('You are not permitted to create organisations.');
        }
        $name = trim((string) ($o['organisation_name'] ?? $e->organisation ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['organisation_name' => 'Enter the organisation name.']);
        }
        $org = new Organisation;
        $org->fill([
            'name' => $name,
            'organisation_type' => $o['organisation_type'] ?? OrganisationType::Other->value,
            'country' => $e->country,
            'relationship_status' => RelationshipStatus::Prospect,
            'lead_source' => $e->category === EnquiryCategory::Procurement ? LeadSource::ProcurementEnquiry : LeadSource::WebsiteEnquiry,
            'assigned_to' => $o['assigned_to'] ?? null,
        ]);
        $org->save();
        $org->syncRelationshipTypes([$e->category === EnquiryCategory::Partnership ? RelationshipType::Partner : RelationshipType::ProspectiveClient]);

        return $org;
    }

    /** @param array<string,mixed> $o */
    private function contact(Enquiry $e, User $actor, array $o, ?Organisation $org): ?Contact
    {
        $mode = $o['contact_mode'] ?? 'none';
        if ($mode === 'existing') {
            return Contact::query()->active()->findOr((int) ($o['contact_id'] ?? 0),
                fn () => throw ValidationException::withMessages(['contact_id' => 'Choose an existing, active contact.']));
        }
        if ($mode !== 'new') {
            return null;
        }
        if (! $actor->canDo(Permission::CrmContactsManage)) {
            throw new AuthorizationException('You are not permitted to create contacts.');
        }
        if (empty($o['allow_duplicate_contact']) && $this->duplicates->contactsByEmail($e->email)->isNotEmpty()) {
            throw ValidationException::withMessages(['contact_mode' => 'A contact with this email address already exists. Link the existing contact instead.']);
        }
        [$first, $last] = $this->splitName($e->full_name);
        $contact = new Contact;
        $contact->fill([
            'organisation_id' => $org?->id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $e->email,
            'phone' => $e->phone,
            'country' => $e->country,
            'source' => $e->category === EnquiryCategory::Procurement ? ContactSource::ProcurementEnquiry : ContactSource::WebsiteEnquiry,
            'source_detail' => "Enquiry {$e->reference}",
            'purpose' => "Responding to enquiry {$e->reference} and related business discussions.",
            'assigned_to' => $o['assigned_to'] ?? null,
        ]);
        $contact->save();

        return $contact;
    }

    private function assignee(mixed $id): ?User
    {
        if (blank($id)) {
            return null;
        }
        $user = User::query()->find((int) $id);
        if ($user === null || ! $user->is_active || ! $user->canDo(Permission::CrmLeadsView)) {
            throw ValidationException::withMessages(['assigned_to' => 'That user cannot be assigned CRM records.']);
        }

        return $user;
    }

    /** @return list<int> */
    private function serviceIds(Enquiry $e): array
    {
        $slugs = array_filter([$e->service_slug, ...($e->procurementDetail->service_slugs ?? [])]);

        return $slugs === [] ? [] : Service::query()->whereIn('slug', $slugs)->pluck('id')->all();
    }

    private function defaultTitle(Enquiry $e, ?Organisation $org): string
    {
        $who = $org->name ?? $e->organisation ?? $e->full_name;
        $what = $e->procurementDetail?->opportunity_title ?: $e->category->label();

        return mb_substr("{$what}: {$who}", 0, 200);
    }

    /** @return array{0:string,1:?string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [$name];

        return [mb_substr($parts[0], 0, 80), isset($parts[1]) ? mb_substr($parts[1], 0, 80) : null];
    }
}
