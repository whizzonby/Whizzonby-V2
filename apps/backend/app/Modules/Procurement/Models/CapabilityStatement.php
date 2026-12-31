<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\Service;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\StatementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A configured capability statement (spec §24): which approved services, industries, projects
 * and credentials it draws on, plus three short authored passages (positioning, methodology,
 * security and quality approach) that are approved together with it.
 *
 * Generated PDFs are immutable CapabilityStatementVersions, each with a snapshot of the exact
 * source data used. Status changes only through CapabilityStatements.
 *
 * @property int $id
 * @property int $capability_statement_template_id
 * @property string $title
 * @property string $slug
 * @property ?string $intended_audience
 * @property ?string $positioning
 * @property ?string $methodology
 * @property ?string $security_quality
 * @property string $contact_setting
 * @property StatementStatus $status
 * @property ?string $review_reason
 * @property ?Carbon $flagged_at
 * @property ?int $procurement_document_id
 * @property DocumentVisibility $library_visibility
 * @property bool $is_fixture
 * @property Carbon $updated_at
 * @property-read CapabilityStatementTemplate $template
 * @property-read ?ProcurementDocument $document
 */
class CapabilityStatement extends Model
{
    use Auditable;

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'status' => 'draft',
        'contact_setting' => 'procurement_email',
        'library_visibility' => 'public',
        'is_fixture' => false,
    ];

    protected $fillable = ['capability_statement_template_id', 'title', 'slug', 'intended_audience', 'positioning', 'methodology',
        'security_quality', 'contact_setting', 'library_visibility'];

    protected function casts(): array
    {
        return [
            'status' => StatementStatus::class,
            'library_visibility' => DocumentVisibility::class,
            'flagged_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (CapabilityStatement $s) => $s->status ??= StatementStatus::Draft);
        static::updating(function (CapabilityStatement $s) {
            if ($s->isDirty('status') && ! CapabilityStatements::isTransitioning()) {
                throw new LogicException('Capability statement status changes only through the capability statement workflow.');
            }
        });
        // updated_by records who last changed the *content* (it is the "author" for four-eyes
        // approval, Sprint 5 §3.6). Workflow bookkeeping doesn't count as authorship.
        static::saving(function (CapabilityStatement $s) {
            $workflowOnly = ['status', 'review_reason', 'flagged_at', 'procurement_document_id', 'submitted_by', 'updated_at'];
            if (! $s->exists || array_diff(array_keys($s->getDirty()), $workflowOnly) !== []) {
                $s->updated_by = auth()->id() ?? $s->updated_by;
            }
        });
    }

    /** @return BelongsTo<CapabilityStatementTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CapabilityStatementTemplate::class, 'capability_statement_template_id');
    }

    /** @return BelongsTo<ProcurementDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ProcurementDocument::class, 'procurement_document_id');
    }

    /** @return HasMany<CapabilityStatementVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CapabilityStatementVersion::class)->orderByDesc('version_number');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<Industry, $this> */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<SupplierCredential, $this> */
    public function credentials(): BelongsToMany
    {
        return $this->belongsToMany(SupplierCredential::class, 'capability_statement_supplier_credential')->withPivot('sort_order')->orderByPivot('sort_order');
    }
}
