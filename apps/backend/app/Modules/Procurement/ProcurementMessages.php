<?php

namespace App\Modules\Procurement;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Jobs\SendProcurementEmail;
use App\Modules\Procurement\Mail\ProcurementMessage;
use App\Modules\Procurement\Models\AccessGrant;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\DocumentRequest;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Settings\SettingsRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Composes and queues procurement emails (spec §38).
 *
 * Content rules:
 * - External emails never repeat what the requester wrote (the address might be mistyped) and
 *   promise no response times.
 * - Internal emails contain the minimum needed to act and link to the admin record; requester
 *   details stay in the admin panel.
 * - Confidential documents are never attached: approved access is a controlled link.
 * - Internal recipients are verified settings (procurement or enquiry notification address) or
 *   active administrators holding the relevant permission. Nothing is sent to unverified addresses.
 */
class ProcurementMessages
{
    public function requestAcknowledgement(DocumentRequest $r): void
    {
        $this->queue("request-ack:{$r->id}", 'document_request_acknowledgement', $r->email, new ProcurementMessage(
            subjectLine: "We've received your document request ({$r->reference})",
            heading: 'Document request received',
            paragraphs: [
                "Dear {$r->full_name},",
                'Thank you for your interest in Whizzonby. We have received your request for a restricted procurement document. A member of our team will review it.',
                'If your request is approved, we will email you a secure link. We do not send restricted documents as email attachments.',
                "Your reference is {$r->reference}. Please quote it if you contact us about this request.",
                'If you did not make this request, you can ignore this email.',
            ],
        ));
    }

    public function requestInternal(DocumentRequest $r): void
    {
        $to = $this->internalRecipient();
        if ($to === null) {
            return;
        }
        $this->queue("request-internal:{$r->id}", 'document_request_internal', $to, new ProcurementMessage(
            subjectLine: "New document request {$r->reference}",
            heading: 'New restricted document request',
            paragraphs: ['A visitor has requested a restricted procurement document. Review the request in the administration panel. Requester details are shown there, not in this email.'],
            facts: ['Reference' => $r->reference, 'Document' => $r->document->title, 'Received' => $r->created_at->timezone('Europe/London')->format('j M Y, H:i').' (UK time)'],
            action: ['label' => 'Review the request', 'url' => $this->adminUrl("procurement/document-requests/{$r->id}")],
        ));
    }

    public function accessApproved(AccessGrant $grant, string $plainToken): void
    {
        $r = $grant->request;
        $v = $grant->version;
        $url = rtrim((string) config('whizzonby.frontend_url'), '/').'/procurement/access/'.$plainToken;
        $this->queue("access:{$grant->id}", 'document_access_approved', $grant->recipient_email, new ProcurementMessage(
            subjectLine: "Your document request has been approved ({$r->reference})",
            heading: 'Document access approved',
            paragraphs: array_values(array_filter([
                "Dear {$r->full_name},",
                "Your request for \"{$v->document->title}\" has been approved. Use the secure link below to download it.",
                $grant->requires_email_verification
                    ? 'For this document we will also send a one-time code to this email address when you open the link.' : null,
                'Please do not forward this email: anyone with the link can use it until it expires.',
            ])),
            facts: array_filter([
                'Reference' => $r->reference,
                'Document' => $v->document->title.' (version '.$v->version_label.')',
                'Link expires' => $grant->expires_at->timezone('Europe/London')->format('j M Y, H:i').' (UK time)',
                'Downloads allowed' => $grant->max_downloads !== null ? (string) $grant->max_downloads : null,
            ]),
            action: ['label' => 'Open the secure download page', 'url' => $url],
            footnote: 'If you did not request this document, please ignore this email and let us know.',
        ), accessGrantId: $grant->id);
    }

    public function requestDeclined(DocumentRequest $r): void
    {
        $this->queue("request-declined:{$r->id}", 'document_request_declined', $r->email, new ProcurementMessage(
            subjectLine: "Your document request ({$r->reference})",
            heading: 'Document request update',
            paragraphs: [
                "Dear {$r->full_name},",
                "Thank you for your request. We are not able to provide this document in response to request {$r->reference}.",
                'If you are working on a specific procurement and need information from us, please contact us through the procurement enquiry form on our website.',
            ],
        ));
    }

    public function approvalRequested(DocumentVersion $v): void
    {
        foreach ($this->usersWith(Permission::DocumentsApprove) as $user) {
            $this->queue("approval-request:{$v->id}:{$v->submitted_at?->timestamp}:{$user->id}", 'document_approval_request', $user->email, new ProcurementMessage(
                subjectLine: "Approval requested: {$v->document->title} v{$v->version_label}",
                heading: 'A procurement document is waiting for approval',
                paragraphs: ['A new document version has been submitted for approval.'],
                facts: array_filter([
                    'Document' => $v->document->title,
                    'Version' => $v->version_label,
                    'Security review' => $v->scan_status->label(),
                ]),
                action: ['label' => 'Review the document', 'url' => $this->adminUrl("procurement/documents/{$v->procurement_document_id}/edit")],
            ));
        }
    }

    /** Deadline reminder: tender deadlines, credential, insurance and registration renewals, policy reviews. */
    public function reminder(Deadline $d, string $offsetLabel, User $recipient, int $reminderId): void
    {
        [$subject, $heading] = match ($d->kind) {
            DeadlineKind::Clarification, DeadlineKind::Submission, DeadlineKind::InternalReview,
            DeadlineKind::DocumentPreparation, DeadlineKind::PartnerResponse => ['Upcoming tender deadline', 'Upcoming tender deadline'],
            DeadlineKind::CredentialRenewal => ['Upcoming credential expiry', 'A credential is due to expire'],
            DeadlineKind::InsuranceRenewal => ['Upcoming insurance expiry', 'An insurance policy is due to expire'],
            DeadlineKind::RegistrationRenewal => ['Upcoming registration renewal', 'A supplier registration is due for renewal'],
            DeadlineKind::PolicyReview, DeadlineKind::DocumentExpiry => ['Upcoming policy review', 'A procurement document is due for review'],
            default => ['Upcoming deadline', 'A deadline is approaching'],
        };
        $this->queue("reminder:{$reminderId}:user:{$recipient->id}", 'reminder_'.$d->kind->value, $recipient->email, new ProcurementMessage(
            subjectLine: "{$subject}: {$offsetLabel}",
            heading: $heading,
            paragraphs: ["This is a reminder that the following is due {$offsetLabel}."],
            facts: ['Item' => $d->title, 'Type' => $d->kind->label(), 'Due' => $d->localDueAt()],
            action: ['label' => 'Open deadlines', 'url' => $this->adminUrl('procurement/deadlines')],
            footnote: 'You receive this because you are responsible for this item, or because no one is assigned and you manage procurement.',
        ));
    }

    /** Verified internal address for procurement notifications, if any. */
    public function internalRecipient(): ?string
    {
        foreach (['procurement_notification_email', 'enquiry_notification_email'] as $key) {
            $value = SettingsRegistry::verifiedValue('system', $key);
            if (is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }
        }
        Log::notice('Procurement notification not sent: no verified notification recipient configured');

        return null;
    }

    /** @return Collection<int, User> */
    public function usersWith(Permission $permission): Collection
    {
        return User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->canDo($permission))->values();
    }

    private function adminUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.trim((string) config('whizzonby.admin.path'), '/').'/'.$path;
    }

    private function queue(string $key, string $type, string $to, ProcurementMessage $mail, ?int $accessGrantId = null): void
    {
        SendProcurementEmail::dispatch($key, $type, $to, $mail, $accessGrantId)->afterCommit();
    }
}
