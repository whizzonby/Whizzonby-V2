<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Enums\CommunicationChannel;
use App\Modules\BusinessDevelopment\Enums\CommunicationDirection;
use App\Modules\BusinessDevelopment\Enums\CommunicationStatus;
use App\Modules\BusinessDevelopment\Enums\TemplatePurpose;
use App\Modules\BusinessDevelopment\Jobs\SendCommunication;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Communication;
use App\Modules\BusinessDevelopment\Models\CommunicationTemplate;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Communication history (spec §19).
 *
 * - `record()`: manually record something that already happened (incoming or outgoing email,
 *   call, meeting summary). Status "Recorded". Nothing is sent.
 * - `draftFromTemplate()`: a Draft for a person to review and edit.
 * - `queue()`: after human review, queue one outgoing email to one contact. Blocked for
 *   do-not-contact, suppressed or erased contacts and while placeholders are missing. Sending is
 *   one message at a time: there is no bulk or campaign sending (spec §20).
 * - Delivery status is honest: SendCommunication marks a message "Sent" only when a real mail
 *   transport accepted it. With the log mailer (development) it stays "Queued", transport "log".
 *
 * Mailbox synchronisation is not implemented. `external_message_id` is the boundary a future
 * Gmail or Microsoft 365 integration would fill (ADR-043).
 */
class CommunicationService
{
    public function __construct(private readonly TemplateRenderer $templates) {}

    /** @param array<string,mixed> $data */
    public function record(User $actor, array $data): Communication
    {
        $this->authorise($actor, Permission::CrmCommunicationsManage);
        $c = new Communication;
        $c->fill($data);
        $c->status = CommunicationStatus::Recorded;
        $c->occurred_at ??= now();
        $c->save();
        $this->touchContact($c);

        return $c;
    }

    public function draftFromTemplate(User $actor, CommunicationTemplate $template, ?Contact $contact, ?Organisation $organisation = null, ?CommercialOpportunity $opportunity = null): Communication
    {
        $this->authorise($actor, Permission::CrmCommunicationsManage);
        if (! $template->is_active) {
            throw ValidationException::withMessages(['template' => 'This template is not active.']);
        }
        if ($contact !== null && ! $contact->mayBeContacted()) {
            throw ValidationException::withMessages(['contact' => 'This contact must not be contacted (do-not-contact, suppressed or erased).']);
        }
        $rendered = $this->templates->render($template, $contact, $organisation, $opportunity, $actor);
        $c = new Communication;
        $c->fill([
            'direction' => CommunicationDirection::Outbound,
            'channel' => CommunicationChannel::Email,
            'subject' => mb_substr($rendered['subject'], 0, 200),
            'body' => $rendered['body'],
            'to_addresses' => $contact?->email ? [$contact->email] : null,
            'organisation_id' => $organisation->id ?? $contact?->organisation_id,
            'contact_id' => $contact?->id,
            'commercial_opportunity_id' => $opportunity?->id,
            'communication_template_id' => $template->id,
        ]);
        $c->status = CommunicationStatus::Draft;
        $c->save();

        return $c;
    }

    /** @return list<string> reasons the draft can't be queued yet */
    public function sendBlockers(Communication $c): array
    {
        $contact = $c->contact;

        return array_values(array_filter([
            $c->status !== CommunicationStatus::Draft ? 'Only drafts can be queued.' : null,
            $c->channel !== CommunicationChannel::Email || $c->direction !== CommunicationDirection::Outbound ? 'Only outgoing emails can be sent.' : null,
            $contact === null ? 'Link the contact the email is for.' : null,
            $contact !== null && ! $contact->mayBeContacted() ? 'The contact must not be contacted (do-not-contact, suppressed or erased).' : null,
            $contact !== null && blank($contact->email) ? 'The contact has no email address.' : null,
            str_contains((string) $c->subject.(string) $c->body, '[missing:') ? 'Fill in the missing values marked [missing: …].' : null,
            preg_match('/\{\{\s*[a-z_.]+\s*\}\}/', (string) $c->subject.(string) $c->body) ? 'Remove unknown placeholders.' : null,
            $c->template?->purpose !== null && ! in_array($c->template->purpose, TemplatePurpose::cases(), true) ? 'Unsupported template purpose.' : null,
        ]));
    }

    /** Human review step: the reviewer confirms the content and the email is queued for delivery. */
    public function queue(Communication $c, User $actor): void
    {
        $this->authorise($actor, Permission::CrmCommunicationsSend);
        $blockers = $this->sendBlockers($c);
        if ($blockers !== []) {
            throw ValidationException::withMessages(['communication' => $blockers]);
        }
        $c->forceFill([
            'status' => CommunicationStatus::Queued,
            'to_addresses' => [$c->contact->email],
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'occurred_at' => now(),
        ])->save();
        SendCommunication::dispatch($c->id)->afterCommit();
        app(AuditLogger::class)->record('communication.queued', $c, 'Outgoing email queued after review');
    }

    private function touchContact(Communication $c): void
    {
        if ($c->contact_id !== null) {
            Contact::query()->whereKey($c->contact_id)->update(['last_contacted_at' => $c->occurred_at ?? now()]);
        }
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to perform this action.');
        }
    }
}
