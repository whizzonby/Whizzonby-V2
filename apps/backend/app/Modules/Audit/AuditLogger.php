<?php

namespace App\Modules\Audit;

use App\Http\Middleware\AssignRequestId;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes audit records. It is called by the Auditable model trait, by the auth event
 * listeners, and directly for actions that aren't model changes (for example, verifying a setting).
 */
class AuditLogger
{
    /** Keys whose values are always replaced, whatever the model. */
    private const ALWAYS_REDACT = [
        'password', 'password_confirmation', 'remember_token', 'token',
        'app_authentication_secret', 'app_authentication_recovery_codes', 'secret', 'api_key',
    ];

    /**
     * @param  array<string,mixed>|null  $old
     * @param  array<string,mixed>|null  $new
     * @param  list<string>  $redact
     */
    public function record(
        string $event,
        ?Model $subject = null,
        ?string $description = null,
        ?array $old = null,
        ?array $new = null,
        array $redact = [],
        ?int $userId = null,
    ): AuditLog {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $actorId = $userId ?? Auth::id();

        // Data minimisation: IP address and user agent are recorded only for administrator
        // actions and authentication security events, never for anonymous public activity
        // (such as website enquiries, whose submitters' IPs must not be kept long-term).
        $withClientContext = $actorId !== null || str_starts_with($event, 'auth.');
        $clientRequest = $withClientContext ? $request : null;

        return AuditLog::create([
            'user_id' => $actorId,
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'description' => $description ? Str::limit($description, 497) : null,
            'old_values' => $this->redact($old, $redact),
            'new_values' => $this->redact($new, $redact),
            'ip_address' => $clientRequest?->ip(),
            'user_agent' => $clientRequest ? Str::limit((string) $clientRequest->userAgent(), 509) : null,
            'request_id' => $request?->attributes->get(AssignRequestId::ATTRIBUTE),
        ]);
    }

    /**
     * @param  array<string,mixed>|null  $values
     * @param  list<string>  $redact
     * @return array<string,mixed>|null
     */
    private function redact(?array $values, array $redact): ?array
    {
        if ($values === null || $values === []) {
            return null;
        }

        $keys = array_merge(self::ALWAYS_REDACT, $redact);

        foreach ($values as $key => $value) {
            if (in_array($key, $keys, true)) {
                $values[$key] = '[redacted]';
            }
        }

        return $values;
    }
}
