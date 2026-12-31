<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use App\Modules\Marketing\Enums\CampaignStatus;
use App\Modules\Marketing\Enums\Channel;
use App\Modules\Portfolio\Models\Industry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An internal marketing campaign record (spec §25): planning and attribution only. Nothing is
 * executed externally and no money is spent by the platform.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property ?string $objective
 * @property ?string $audience
 * @property Channel $channel
 * @property ?Carbon $starts_on
 * @property ?Carbon $ends_on
 * @property ?string $budget
 * @property ?string $budget_currency
 * @property ?int $owner_id
 * @property CampaignStatus $status
 * @property array<string,mixed>|null $tracking
 * @property ?string $notes
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property bool $is_fixture
 * @property-read ?User $owner
 */
class Campaign extends Model
{
    use Auditable;

    protected $table = 'marketing_campaigns';

    protected $fillable = ['name', 'slug', 'objective', 'audience', 'channel', 'starts_on', 'ends_on', 'budget', 'budget_currency',
        'owner_id', 'tracking', 'notes'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['channel' => Channel::class, 'status' => CampaignStatus::class, 'starts_on' => 'date', 'ends_on' => 'date',
            'tracking' => 'array', 'approved_at' => 'datetime', 'is_fixture' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Campaign $c) {
            // The slug is the utm_campaign value: lower-case, url-safe, never changed once approved.
            $c->slug = Str::slug($c->slug ?: $c->name);
            if ($c->budget !== null && $c->budget_currency === null) {
                $c->budget_currency = 'GBP';
            }
            $c->updated_by = auth()->id() ?? $c->updated_by;
            $c->created_by ??= auth()->id();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'marketing_campaign_service', 'marketing_campaign_id');
    }

    /** @return BelongsToMany<Industry, $this> */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class, 'marketing_campaign_industry', 'marketing_campaign_id');
    }

    /** @return HasMany<LandingPage, $this> */
    public function landingPages(): HasMany
    {
        return $this->hasMany(LandingPage::class, 'marketing_campaign_id');
    }
}
