<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\PartnershipStatus;
use App\Modules\BusinessDevelopment\Enums\PartnershipType;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A partner relationship held on the organisation register (spec §21). "Active" requires a
 * recorded approval with evidence; status changes go through PartnershipWorkflow. Partner logos
 * are never published by this record.
 *
 * @property int $id
 * @property int $organisation_id
 * @property PartnershipType $partnership_type
 * @property PartnershipStatus $status
 * @property ?int $owner_id
 * @property ?string $geographic_markets
 * @property ?string $collaboration_areas
 * @property ?Carbon $review_on
 * @property ?string $approval_evidence
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?string $notes
 * @property bool $is_fixture
 * @property-read Organisation $organisation
 */
class Partnership extends Model
{
    use Auditable;

    protected $fillable = ['organisation_id', 'partnership_type', 'owner_id', 'geographic_markets', 'collaboration_areas', 'review_on', 'notes'];

    protected function casts(): array
    {
        return [
            'partnership_type' => PartnershipType::class,
            'status' => PartnershipStatus::class,
            'review_on' => 'date',
            'approved_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (Partnership $p) => $p->status ??= PartnershipStatus::Identified);
        static::saving(function (Partnership $p) {
            if ($p->status === PartnershipStatus::Active && ($p->approved_by === null || blank($p->approval_evidence))) {
                throw new LogicException('An active partnership needs a recorded approval and evidence.');
            }
        });
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    /** @return HasMany<CommercialOpportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(CommercialOpportunity::class);
    }
}
