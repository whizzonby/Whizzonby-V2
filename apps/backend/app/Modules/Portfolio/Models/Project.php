<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Portfolio\ImplementationStatus;
use App\Modules\Portfolio\ProjectClassification;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * A portfolio project (spec §6–8). Holds two kinds of information:
 *
 * - Public claims (summary, overview, capabilities, role, attribution, technologies, media):
 *   shown only once approved and published, and only while the approval fingerprint matches.
 * - An internal verification record (ownership, engineering contribution, third-party
 *   components, deployment details, permissions, evidence): never part of any public payload.
 *
 * Draft records created from the Sprint 3 candidate list are candidates for verification, not
 * approved content.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property ProjectClassification $classification
 * @property ImplementationStatus $implementation_status
 * @property bool $is_featured
 * @property int $display_order
 * @property ?string $summary
 * @property ?string $overview
 * @property ?list<string> $capabilities
 * @property ?string $role_summary
 * @property ?string $attribution_note
 * @property ?string $duration
 * @property ?string $client_name
 * @property ?string $status_note
 * @property ?string $ownership
 * @property ?string $engineering_contribution
 * @property ?string $third_party_components
 * @property ?string $deployment_details
 * @property ?string $internal_notes
 * @property bool $permission_publish
 * @property bool $permission_screenshots
 * @property bool $permission_client_identity
 */
class Project extends PortfolioRecord
{
    use Auditable;

    protected $fillable = [
        'title', 'slug', 'classification', 'implementation_status', 'is_featured', 'display_order',
        'summary', 'overview', 'capabilities', 'role_summary', 'attribution_note', 'duration', 'client_name', 'status_note',
        'ownership', 'engineering_contribution', 'third_party_components', 'deployment_details', 'internal_notes',
        'permission_publish', 'permission_screenshots', 'permission_client_identity',
    ];

    protected function casts(): array
    {
        return [
            'classification' => ProjectClassification::class,
            'implementation_status' => ImplementationStatus::class,
            'is_featured' => 'boolean',
            'display_order' => 'integer',
            'capabilities' => 'array',
            'permission_publish' => 'boolean',
            'permission_screenshots' => 'boolean',
            'permission_client_identity' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Project $p) {
            if ($p->isDirty('overview')) {
                $p->overview = app(HtmlSanitizer::class)->clean($p->overview);
            }
            foreach (['title', 'summary', 'role_summary', 'attribution_note', 'duration', 'client_name', 'status_note'] as $field) {
                if ($p->isDirty($field) && $p->{$field} !== null) {
                    $p->{$field} = trim(strip_tags((string) $p->{$field})) ?: null;
                }
            }
            if ($p->isDirty('capabilities')) {
                $p->capabilities = self::cleanList($p->capabilities);
            }
            $p->updated_by = auth()->id() ?? $p->updated_by;
        });
    }

    /** Internal notes and evidence-like fields stay out of the audit log's clear text. */
    public function auditRedacted(): array
    {
        return ['internal_notes'];
    }

    /**
     * @param  mixed  $values
     * @return list<string>|null
     */
    public static function cleanList($values): ?array
    {
        if (! is_array($values)) {
            return null;
        }
        $clean = array_values(array_filter(array_map(
            fn ($v) => is_string($v) ? trim(strip_tags($v)) : (is_array($v) && isset($v['value']) ? trim(strip_tags((string) $v['value'])) : ''),
            $values,
        ), fn ($v) => $v !== ''));

        return $clean === [] ? null : $clean;
    }

    public function materialClaims(): array
    {
        return [
            'title' => $this->title,
            'slug' => $this->slug,
            'classification' => $this->classification->value,
            'implementation_status' => $this->implementation_status->value,
            'summary' => $this->summary,
            'overview' => $this->overview,
            'capabilities' => $this->capabilities,
            'role_summary' => $this->role_summary,
            'attribution_note' => $this->attribution_note,
            'duration' => $this->duration,
            'client_name' => $this->client_name,
            'status_note' => $this->status_note,
            'permission_publish' => $this->permission_publish,
            'permission_screenshots' => $this->permission_screenshots,
            'permission_client_identity' => $this->permission_client_identity,
            'technologies' => $this->technologies()->orderBy('technologies.id')->pluck('technologies.id')->all(),
            'services' => $this->services()->orderBy('services.id')->pluck('services.id')->all(),
            'industries' => $this->industries()->orderBy('industries.id')->pluck('industries.id')->all(),
            'media' => $this->media()->where('publish_permitted', true)->orderBy('id')
                ->get(['media_asset_id', 'kind', 'title', 'caption', 'description', 'version', 'is_cover'])
                ->map(fn (ProjectMedia $m) => $m->only(['media_asset_id', 'kind', 'title', 'caption', 'description', 'version', 'is_cover']))
                ->all(),
        ];
    }

    public function approvalBlockers(): array
    {
        $blockers = [];
        $required = [
            'summary' => 'Add the approved public summary.',
            'overview' => 'Add the public project overview.',
            'role_summary' => "Describe Whizzonby's role.",
            'ownership' => 'Record who owns the project (verification record).',
            'engineering_contribution' => "Record Whizzonby's engineering contribution (verification record).",
            'deployment_details' => 'Record the deployment status and how it was confirmed (verification record).',
        ];
        foreach ($required as $field => $message) {
            if (blank($this->{$field})) {
                $blockers[] = $message;
            }
        }
        if (! $this->permission_publish) {
            $blockers[] = 'Permission to publish has not been confirmed.';
        }
        if (! $this->technologies()->exists()) {
            $blockers[] = 'Select at least one technology that was actually used.';
        }
        if (! $this->evidence()->whereNotNull('verified_at')->exists()) {
            $blockers[] = 'Add and verify at least one piece of supporting evidence.';
        }
        if (filled($this->client_name) && ! $this->permission_client_identity) {
            $blockers[] = 'A client is named but permission to disclose the client has not been confirmed. Remove the name or record the permission.';
        }
        if ($this->classification === ProjectClassification::TechnologyAdaptation
            && (blank($this->third_party_components) || blank($this->attribution_note))) {
            $blockers[] = 'Technology adaptations must record the third-party components and include a public attribution note.';
        }
        $permittedMedia = $this->media()->where('publish_permitted', true)->with('asset')->get();
        if ($permittedMedia->isNotEmpty() && ! $this->permission_screenshots) {
            $blockers[] = 'Images are marked for publication but permission to use screenshots has not been confirmed.';
        }
        if ($permittedMedia->contains(fn (ProjectMedia $m) => $m->asset === null || $m->asset->is_fixture)) {
            $blockers[] = 'Development fixture images can never be published. Replace them with real, approved images.';
        }

        return $blockers;
    }

    public function publicPath(): string
    {
        return '/our-work/'.$this->slug;
    }

    /** @return BelongsToMany<Technology, $this> */
    public function technologies(): BelongsToMany
    {
        return $this->belongsToMany(Technology::class, 'project_technology')->withPivot('sort_order');
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'project_service')->withPivot('sort_order');
    }

    /** @return BelongsToMany<Industry, $this> */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class, 'project_industry')->withPivot('sort_order');
    }

    /** @return HasMany<ProjectMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(ProjectMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ProjectEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(ProjectEvidence::class)->latest('id');
    }

    /** @return HasOne<CaseStudy, $this> */
    public function caseStudy(): HasOne
    {
        return $this->hasOne(CaseStudy::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}
