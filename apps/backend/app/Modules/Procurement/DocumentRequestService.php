<?php

namespace App\Modules\Procurement;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\RequestStatus;
use App\Modules\Procurement\Models\AccessGrant;
use App\Modules\Procurement\Models\DocumentRequest;
use App\Modules\Procurement\Models\ProcurementDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Restricted document request workflow (spec §15):
 *
 *   Submitted → Pending review → Approved (secure access granted) | Declined
 *   Approved → Revoked (every grant stops working)
 *
 * Nothing is approved automatically, and no document is ever emailed as an attachment.
 * Anti-spam follows the enquiry form: honeypot, minimum fill time, duplicate window and link
 * stuffing, all silent. Spam is stored as such and pruned quickly, and triggers no email.
 */
class DocumentRequestService
{
    public function __construct(private readonly ProcurementMessages $messages) {}

    /**
     * @param  array<string,mixed>  $data  validated input
     * @return array{reference:string, duplicate:bool, request:DocumentRequest}
     */
    public function submit(ProcurementDocument $document, array $data, string $ipHash, ?string $spamReason = null): array
    {
        $email = mb_strtolower(trim((string) $data['email']));
        $fingerprint = hash('sha256', $email.'|'.$document->id.'|'.preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $data['purpose']))));

        $existing = DocumentRequest::query()->where('fingerprint', $fingerprint)
            ->where('created_at', '>=', now()->subMinutes((int) config('whizzonby.enquiries.duplicate_window_minutes')))
            ->latest('id')->first();
        if ($existing !== null) {
            return ['reference' => $existing->reference, 'duplicate' => true, 'request' => $existing];
        }

        if ($spamReason === null && preg_match_all('~https?://~i', (string) $data['purpose']) > 3) {
            $spamReason = 'excessive_links';
        }

        $request = DB::transaction(function () use ($document, $data, $email, $fingerprint, $ipHash, $spamReason) {
            $r = new DocumentRequest;
            $r->reference = $this->newReference();
            $r->procurement_document_id = $document->id;
            $r->full_name = $data['full_name'];
            $r->email = $email;
            $r->organisation = $data['organisation'];
            $r->job_title = $data['job_title'] ?? null;
            $r->country = $data['country'] ?? null;
            $r->procurement_reference = $data['procurement_reference'] ?? null;
            $r->purpose = $data['purpose'];
            $r->status = $spamReason !== null ? RequestStatus::Spam : RequestStatus::Pending;
            $r->spam_reason = $spamReason;
            $r->privacy_notice_version = (string) config('whizzonby.enquiries.privacy_notice_version');
            $r->ip_hash = $ipHash;
            $r->fingerprint = $fingerprint;
            $r->save();

            return $r;
        });

        if (! $request->isSpam()) {
            $request->setRelation('document', $document);
            $this->messages->requestAcknowledgement($request);
            $this->messages->requestInternal($request);
            $request->forceFill(['acknowledged_at' => now(), 'internal_notified_at' => now()])->saveQuietly();
        } else {
            Log::info('Document request classified as spam', ['reference' => $request->reference, 'reason' => $spamReason]);
        }

        return ['reference' => $request->reference, 'duplicate' => false, 'request' => $request];
    }

    /**
     * Approves a request and issues one access grant to the requester's address for the
     * document's current published version. Returns the plaintext token (shown nowhere else).
     */
    public function approve(DocumentRequest $request, User $actor, ?string $note = null, ?int $ttlDays = null, ?int $maxDownloads = null): string
    {
        $this->authorise($actor, Permission::RequestsDecide);
        $plain = AccessGrant::newToken();

        $grant = DB::transaction(function () use ($request, $actor, $note, $ttlDays, $maxDownloads, $plain) {
            $r = DocumentRequest::query()->lockForUpdate()->with('document.publishedVersion.document')->findOrFail($request->id);
            if ($r->status !== RequestStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending requests can be approved.']);
            }
            $version = $r->document->publishedVersion;
            if ($version === null || ! $version->isDistributable()) {
                throw ValidationException::withMessages(['document' => 'The document has no published, current version to share. Publish one first, or decline the request.']);
            }

            $r->status = RequestStatus::Approved;
            $r->decided_by = $actor->id;
            $r->decided_at = now();
            $r->decision_note = $note;
            $r->save();

            $grant = new AccessGrant;
            $grant->forceFill([
                'procurement_document_request_id' => $r->id,
                'procurement_document_version_id' => $version->id,
                'token_hash' => AccessGrant::hashToken($plain),
                'recipient_email' => $r->email,
                'expires_at' => now()->addDays(max(1, min(90, $ttlDays ?? (int) config('whizzonby.procurement.access.ttl_days')))),
                'max_downloads' => $maxDownloads ?? ((int) config('whizzonby.procurement.access.max_downloads') ?: null),
                'requires_email_verification' => $r->document->requires_email_verification,
                'granted_by' => $actor->id,
            ])->save();
            $request->setRawAttributes($r->getAttributes(), true);

            return $grant->load(['request', 'version.document']);
        });

        app(AuditLogger::class)->record('procurement_access_grant.created', $grant,
            "Access granted for request {$request->reference}, version {$grant->version->version_label}, expires {$grant->expires_at->toDateString()}");
        $this->messages->accessApproved($grant, $plain);

        return $plain;
    }

    public function decline(DocumentRequest $request, User $actor, string $note, bool $notifyRequester = true): void
    {
        $this->authorise($actor, Permission::RequestsDecide);
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Record why the request is declined (internal).']);
        }
        DB::transaction(function () use ($request, $actor, $note) {
            $r = DocumentRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($r->status !== RequestStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only pending requests can be declined.']);
            }
            $r->status = RequestStatus::Declined;
            $r->decided_by = $actor->id;
            $r->decided_at = now();
            $r->decision_note = $note;
            $r->save();
            $request->setRawAttributes($r->getAttributes(), true);
        });
        if ($notifyRequester) {
            $this->messages->requestDeclined($request);
        }
    }

    /** Revokes an approved request and every grant issued for it. */
    public function revoke(DocumentRequest $request, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::RequestsDecide);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason for revoking access.']);
        }
        DB::transaction(function () use ($request, $actor, $reason) {
            $r = DocumentRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($r->status !== RequestStatus::Approved) {
                throw ValidationException::withMessages(['status' => 'Only approved requests can be revoked.']);
            }
            $r->status = RequestStatus::Revoked;
            $r->decision_note = trim(($r->decision_note ? $r->decision_note."\n" : '').'Revoked: '.$reason);
            $r->save();
            $r->grants()->whereNull('revoked_at')->get()->each(fn (AccessGrant $g) => $g->revoke($actor, $reason));
            $request->setRawAttributes($r->getAttributes(), true);
        });
    }

    /** Ends one grant early without changing the request (e.g. a link sent to the wrong place). */
    public function revokeGrant(AccessGrant $grant, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::RequestsDecide);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason for revoking access.']);
        }
        $grant->revoke($actor, $reason);
    }

    /**
     * Retention (spec §43): erases request records whose purpose has ended. Grants and their
     * download events go with them (download events keep only the document version, unlinked).
     * Records under an active grant are never erased.
     *
     * @return array<string,int>
     */
    public function prune(?Carbon $now = null): array
    {
        $now ??= now();
        $cfg = (array) config('whizzonby.procurement.retention');

        $spam = DocumentRequest::query()->where('status', RequestStatus::Spam)
            ->where('created_at', '<', $now->copy()->subDays((int) $cfg['spam_days']))->delete();
        $declined = DocumentRequest::query()->where('status', RequestStatus::Declined)
            ->where('decided_at', '<', $now->copy()->subDays((int) $cfg['declined_request_days']))->delete();
        $decided = DocumentRequest::query()->whereIn('status', [RequestStatus::Approved, RequestStatus::Revoked])
            ->where('decided_at', '<', $now->copy()->subDays((int) $cfg['request_days']))
            ->whereDoesntHave('grants', fn ($q) => $q->whereNull('revoked_at')->where('expires_at', '>', $now))
            ->delete();
        $ipHashes = DocumentRequest::query()->whereNotNull('ip_hash')
            ->where('created_at', '<', $now->copy()->subDays((int) $cfg['ip_hash_days']))->update(['ip_hash' => null]);

        return ['spam' => $spam, 'declined' => $declined, 'decided' => $decided, 'ip_hashes' => $ipHashes];
    }

    private function authorise(User $actor, Permission $permission): void
    {
        if (! $actor->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to decide document requests.');
        }
    }

    private function newReference(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        do {
            $ref = 'DR-';
            for ($i = 0; $i < 8; $i++) {
                $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DocumentRequest::query()->where('reference', $ref)->exists());

        return $ref;
    }
}
