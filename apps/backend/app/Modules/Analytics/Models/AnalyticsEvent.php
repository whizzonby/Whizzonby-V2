<?php

namespace App\Modules\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A first-party analytics event (ADR-050): event name, page path, referring host and allowlisted
 * campaign parameters. No personal data, IP address, user agent, cookie or visitor identifier.
 * Raw events are aggregated daily and pruned after config('whizzonby.analytics.raw_retention_days').
 *
 * @property int $id
 * @property string $event
 * @property ?string $path
 * @property ?string $referrer_host
 * @property ?string $utm_source
 * @property ?string $utm_medium
 * @property ?string $utm_campaign
 * @property ?string $utm_content
 * @property ?string $utm_term
 * @property ?int $marketing_campaign_id
 * @property ?string $subject_slug
 * @property ?string $dedupe_key
 * @property bool $is_fixture
 * @property Carbon $created_at
 */
class AnalyticsEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_fixture' => 'boolean'];
    }
}
