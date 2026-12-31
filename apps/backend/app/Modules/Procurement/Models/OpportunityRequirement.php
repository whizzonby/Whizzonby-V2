<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Concerns\StoresInstantsInAppTimezone;
use App\Modules\Procurement\Enums\RequirementCategory;
use App\Modules\Procurement\Enums\RequirementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;

/**
 * One requirement taken from a tender's documents (spec §31), with where it came from and who
 * is handling it. The status is set by a person only; nothing marks a requirement as met.
 *
 * @property int $id
 * @property int $procurement_opportunity_id
 * @property string $title
 * @property ?string $description
 * @property bool $is_mandatory
 * @property RequirementCategory $category
 * @property ?string $source_document
 * @property ?string $source_reference
 * @property ?int $responsible_user_id
 * @property RequirementStatus $status
 * @property ?string $evidence
 * @property ?int $procurement_document_id
 * @property ?Carbon $due_at
 * @property ?string $internal_notes
 * @property-read Opportunity $opportunity
 */
class OpportunityRequirement extends Model
{
    use Auditable, StoresInstantsInAppTimezone;

    protected $table = 'procurement_opportunity_requirements';

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'status' => 'not_started',
        'is_mandatory' => true,
    ];

    protected $fillable = ['title', 'description', 'is_mandatory', 'category', 'source_document', 'source_reference', 'responsible_user_id',
        'status', 'evidence', 'procurement_document_id', 'due_at', 'internal_notes'];

    protected function casts(): array
    {
        return [
            'category' => RequirementCategory::class,
            'status' => RequirementStatus::class,
            'is_mandatory' => 'boolean',
            'due_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'procurement_opportunity_id');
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

    /** @return MorphOne<Deadline, $this> */
    public function deadline(): MorphOne
    {
        return $this->morphOne(Deadline::class, 'deadlineable');
    }
}
