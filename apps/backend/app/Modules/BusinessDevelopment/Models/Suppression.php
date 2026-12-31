<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\BusinessDevelopment\Events\MarketingSuppressed;
use App\Modules\BusinessDevelopment\Normalise;
use Illuminate\Database\Eloquent\Model;

/**
 * A suppression entry: an email address that must not be contacted (scope "all") or must not
 * receive direct marketing (scope "marketing"). Stores only an HMAC of the address, so it can be
 * kept after the contact is erased (spec §39) without retaining the address itself.
 *
 * @property int $id
 * @property string $email_hash
 * @property string $scope
 * @property string $reason
 */
class Suppression extends Model
{
    protected $table = 'crm_suppressions';

    protected $fillable = ['scope', 'reason'];

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', (string) Normalise::email($email), (string) config('app.key'));
    }

    public static function record(string $email, string $scope, string $reason): void
    {
        if (Normalise::email($email) === null) {
            return;
        }
        $existing = self::query()->where('email_hash', self::hash($email))->first();
        if ($existing !== null) {
            // Never weaken a suppression: "all" outranks "marketing".
            if ($existing->scope === 'marketing' && $scope === 'all') {
                $existing->forceFill(['scope' => 'all', 'reason' => $reason])->save();
            }
            MarketingSuppressed::dispatch($email, $existing->scope, $reason);

            return;
        }
        $s = new self;
        $s->forceFill(['email_hash' => self::hash($email), 'scope' => $scope, 'reason' => mb_substr($reason, 0, 255), 'created_by' => auth()->id()])->save();
        // Other modules (the newsletter) reflect the suppression straight away (Sprint 6 §24).
        MarketingSuppressed::dispatch($email, $scope, $reason);
    }

    /** True when the address is suppressed for the given purpose ("all" also blocks marketing). */
    public static function blocks(?string $email, string $purpose): bool
    {
        if (Normalise::email($email) === null) {
            return false;
        }
        $scope = self::query()->where('email_hash', self::hash((string) $email))->value('scope');

        return $scope === 'all' || ($scope === 'marketing' && $purpose === 'marketing');
    }
}
