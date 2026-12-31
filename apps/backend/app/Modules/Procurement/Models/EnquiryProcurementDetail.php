<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Procurement\Enums\EngagementModel;
use App\Modules\Procurement\Enums\OrganisationType;
use App\Modules\Procurement\Enums\ProcurementStage;
use App\Modules\Procurement\Enums\RequirementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Procurement-specific fields of an enquiry (spec §26). The enquiry itself is an ordinary
 * Enquiry (category "procurement"), so procurement leads live in the same module, retention and
 * admin screens as every other enquiry: there is no separate lead database. Erasing the enquiry
 * cascades to this row.
 *
 * @property int $id
 * @property int $enquiry_id
 * @property OrganisationType $organisation_type
 * @property ?string $job_title
 * @property RequirementType $requirement_type
 * @property ?list<string> $service_slugs
 * @property ?string $opportunity_title
 * @property ?string $tender_reference
 * @property ?string $estimated_value
 * @property ?string $currency
 * @property ?Carbon $submission_deadline
 * @property ?ProcurementStage $procurement_stage
 * @property ?EngagementModel $engagement_model
 */
class EnquiryProcurementDetail extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'organisation_type' => OrganisationType::class,
            'requirement_type' => RequirementType::class,
            'procurement_stage' => ProcurementStage::class,
            'engagement_model' => EngagementModel::class,
            'service_slugs' => 'array',
            'estimated_value' => 'decimal:2',
            'submission_deadline' => 'date',
        ];
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** @return array<string,string> human-readable lines for the admin view and the team email */
    public function lines(): array
    {
        return array_filter([
            'Organisation type' => $this->organisation_type->label(),
            'Job title' => $this->job_title,
            'Requirement' => $this->requirement_type->label(),
            'Relevant services' => $this->service_slugs ? implode(', ', $this->service_slugs) : null,
            'Opportunity title' => $this->opportunity_title,
            'Tender reference' => $this->tender_reference,
            'Estimated value (buyer\'s figure)' => $this->estimated_value !== null ? trim(($this->currency ?? '').' '.number_format((float) $this->estimated_value, 2)) : null,
            'Submission deadline' => $this->submission_deadline?->format('j M Y'),
            'Procurement stage' => $this->procurement_stage?->label(),
            'Preferred engagement model' => $this->engagement_model?->label(),
        ], fn ($v) => filled($v));
    }
}
