<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\OrganisationType;
use App\Modules\BusinessDevelopment\Enums\RelationshipStatus;
use App\Modules\BusinessDevelopment\Enums\RelationshipType;
use App\Modules\BusinessDevelopment\Normalise;
use App\Modules\Identity\Models\User;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Procurement\Models\Opportunity as ProcurementOpportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The central organisation register (spec §8): clients, prospects, public bodies, partners,
 * suppliers. Archived, never deleted, so history survives. Internal only.
 *
 * @property int $id
 * @property string $name
 * @property ?string $legal_name
 * @property ?string $trading_name
 * @property OrganisationType $organisation_type
 * @property ?string $website
 * @property ?string $website_domain
 * @property ?string $country
 * @property ?string $region
 * @property ?int $industry_id
 * @property ?string $registration_number
 * @property ?string $registration_key
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $address
 * @property RelationshipStatus $relationship_status
 * @property ?int $assigned_to
 * @property ?LeadSource $lead_source
 * @property ?array<int,string> $tags
 * @property ?string $notes
 * @property bool $is_fixture
 * @property ?Carbon $archived_at
 * @property ?int $merged_into_id
 * @property Carbon $created_at
 */
class Organisation extends Model
{
    use Auditable;

    protected $fillable = ['name', 'legal_name', 'trading_name', 'organisation_type', 'website', 'country', 'region', 'industry_id',
        'registration_number', 'email', 'phone', 'address', 'relationship_status', 'assigned_to', 'lead_source', 'tags', 'notes'];

    protected function casts(): array
    {
        return [
            'organisation_type' => OrganisationType::class,
            'relationship_status' => RelationshipStatus::class,
            'lead_source' => LeadSource::class,
            'tags' => 'array',
            'is_fixture' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Organisation $o) {
            $o->website_domain = Normalise::domain($o->website);
            $o->registration_key = Normalise::registration($o->registration_number);
            $o->created_by ??= auth()->id();
        });
    }

    /** @return list<RelationshipType> */
    public function relationshipTypes(): array
    {
        return DB::table('organisation_relationships')->where('organisation_id', $this->id)->orderBy('type')->pluck('type')
            ->map(fn (string $t) => RelationshipType::from($t))->all();
    }

    /** @param list<string|RelationshipType> $types */
    public function syncRelationshipTypes(array $types): void
    {
        $values = array_values(array_unique(array_map(fn ($t) => $t instanceof RelationshipType ? $t->value : RelationshipType::from($t)->value, $types)));
        DB::transaction(function () use ($values) {
            DB::table('organisation_relationships')->where('organisation_id', $this->id)->whereNotIn('type', $values)->delete();
            DB::table('organisation_relationships')->insertOrIgnore(array_map(fn ($v) => ['organisation_id' => $this->id, 'type' => $v], $values));
        });
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<Industry, $this> */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'merged_into_id');
    }

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return HasMany<CommercialOpportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(CommercialOpportunity::class);
    }

    /** @return HasMany<ProcurementOpportunity, $this> */
    public function procurementOpportunities(): HasMany
    {
        return $this->hasMany(ProcurementOpportunity::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @return HasMany<Partnership, $this> */
    public function partnerships(): HasMany
    {
        return $this->hasMany(Partnership::class);
    }

    /** @param Builder<Organisation> $q */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('archived_at')->whereNull('merged_into_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
