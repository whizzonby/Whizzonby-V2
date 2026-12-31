<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Enums\Applicability;
use App\Modules\Procurement\Enums\ReadinessCategory;
use App\Modules\Procurement\Enums\ReadinessStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An internal procurement-preparation item (spec §21). Internal only: never in any public
 * payload. The effective status accounts for expiry dates, so a verified item whose evidence
 * expires shows as Expiring soon and then Expired without anyone editing it.
 *
 * @property int $id
 * @property string $title
 * @property ?string $description
 * @property ReadinessCategory $category
 * @property Applicability $applicability
 * @property ReadinessStatus $status
 * @property ?int $responsible_user_id
 * @property ?string $evidence_reference
 * @property ?int $procurement_document_id
 * @property ?Carbon $review_date
 * @property ?Carbon $expiry_date
 * @property ?string $internal_notes
 * @property ?string $procurement_context
 * @property ?string $source_url
 * @property int $display_order
 */
class ReadinessRequirement extends Model
{
    use Auditable;

    public const EXPIRING_SOON_DAYS = 30;

    protected $table = 'procurement_readiness_requirements';

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'applicability' => 'applicable',
        'status' => 'missing',
        'display_order' => 0,
    ];

    protected $fillable = ['title', 'description', 'category', 'applicability', 'status', 'responsible_user_id', 'evidence_reference',
        'procurement_document_id', 'review_date', 'expiry_date', 'internal_notes', 'procurement_context', 'source_url', 'display_order'];

    protected function casts(): array
    {
        return [
            'category' => ReadinessCategory::class,
            'applicability' => Applicability::class,
            'status' => ReadinessStatus::class,
            'review_date' => 'date',
            'expiry_date' => 'date',
        ];
    }

    public function effectiveStatus(): ReadinessStatus
    {
        if ($this->applicability === Applicability::NotApplicable || $this->status === ReadinessStatus::NotApplicable) {
            return ReadinessStatus::NotApplicable;
        }
        if ($this->expiry_date !== null && in_array($this->status, [ReadinessStatus::Verified, ReadinessStatus::ExpiringSoon, ReadinessStatus::Expired], true)) {
            if ($this->expiry_date->lt(today())) {
                return ReadinessStatus::Expired;
            }
            if ($this->expiry_date->lte(today()->addDays(self::EXPIRING_SOON_DAYS))) {
                return ReadinessStatus::ExpiringSoon;
            }

            return ReadinessStatus::Verified;
        }

        return $this->status;
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<ProcurementDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ProcurementDocument::class, 'procurement_document_id');
    }
}
