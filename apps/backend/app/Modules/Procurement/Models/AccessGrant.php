<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Controlled access to one restricted document version for one approved request (spec §16).
 *
 * Security model:
 * - The token is 64 random alphanumeric characters (~381 bits). Only its SHA-256 is stored, so a
 *   database read can't be turned into a working link.
 * - A grant is bound to the request and to the exact document version approved. Another
 *   document's slug, a later version or a guessed token resolve to nothing.
 * - It expires (configurable), can be limited to a number of downloads, and is revoked
 *   automatically when the request is revoked, or the version is withdrawn, expires, is archived
 *   or superseded.
 * - **A link is a bearer credential**: whoever holds it can use it, so it is not proof of the
 *   recipient's identity. Documents marked "requires email verification" also need a one-time
 *   code sent to the approved address, which proves control of that mailbox at the time of download.
 *
 * @property int $id
 * @property int $procurement_document_request_id
 * @property int $procurement_document_version_id
 * @property string $token_hash
 * @property string $recipient_email
 * @property Carbon $expires_at
 * @property ?int $max_downloads
 * @property int $download_count
 * @property ?Carbon $first_downloaded_at
 * @property ?Carbon $last_downloaded_at
 * @property bool $requires_email_verification
 * @property ?string $verification_code_hash
 * @property ?Carbon $verification_code_expires_at
 * @property int $verification_attempts
 * @property int $codes_sent
 * @property ?string $session_hash
 * @property ?Carbon $session_expires_at
 * @property ?Carbon $revoked_at
 * @property ?int $revoked_by
 * @property ?string $revocation_reason
 * @property ?int $granted_by
 * @property ?Carbon $access_email_sent_at
 * @property Carbon $created_at
 * @property-read DocumentRequest $request
 * @property-read DocumentVersion $version
 */
class AccessGrant extends Model
{
    protected $table = 'procurement_access_grants';

    protected $guarded = ['*'];

    protected $hidden = ['token_hash', 'verification_code_hash', 'session_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'first_downloaded_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
            'requires_email_verification' => 'boolean',
            'verification_code_expires_at' => 'datetime',
            'session_expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'access_email_sent_at' => 'datetime',
        ];
    }

    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }

    /** Looks a token up without revealing whether it ever existed. Shape is checked first. */
    public static function findByToken(string $plain): ?self
    {
        if (! preg_match('/^[A-Za-z0-9]{64}$/', $plain)) {
            return null;
        }

        return self::query()->with(['version.document', 'request'])->where('token_hash', self::hashToken($plain))->first();
    }

    /** @return BelongsTo<DocumentRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class, 'procurement_document_request_id');
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'procurement_document_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /** @return HasMany<DocumentDownload, $this> */
    public function downloads(): HasMany
    {
        return $this->hasMany(DocumentDownload::class, 'procurement_access_grant_id');
    }

    /** Why the grant can't be used right now, or null if it can. Never shown verbatim to the holder. */
    public function unusableReason(): ?string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            $this->max_downloads !== null && $this->download_count >= $this->max_downloads => 'download_limit',
            $this->request->status !== RequestStatus::Approved => 'request_not_approved',
            // Internal-only documents are never served through any download endpoint (spec §12),
            // even through links issued while the document was still available on request.
            $this->version->document->visibility === DocumentVisibility::Internal,
            ! $this->version->isDistributable() => 'version_unavailable',
            default => null,
        };
    }

    public function isUsable(): bool
    {
        return $this->unusableReason() === null;
    }

    public function status(): string
    {
        return match ($this->unusableReason()) {
            null => $this->download_count > 0 ? 'Active (downloaded)' : 'Active',
            'revoked' => 'Revoked',
            'expired' => 'Expired',
            'download_limit' => 'Download limit reached',
            'request_not_approved' => 'Request no longer approved',
            default => 'Document unavailable',
        };
    }

    public function revoke(?User $actor, string $reason): void
    {
        if ($this->revoked_at !== null) {
            return;
        }
        $this->forceFill([
            'revoked_at' => now(),
            'revoked_by' => $actor?->id,
            'revocation_reason' => $reason,
            'session_hash' => null,
            'session_expires_at' => null,
            'verification_code_hash' => null,
        ])->save();
        app(AuditLogger::class)->record('procurement_access_grant.revoked', $this, $reason, userId: $actor?->id);
    }
}
