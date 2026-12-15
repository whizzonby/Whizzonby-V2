<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\ContentSections;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Portfolio\PublicationStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * The technical case study for a project (spec §13): how it was engineered. One per project,
 * and it is the canonical public page when it exists (the project's own page redirects to it).
 *
 * Facts (classification, role, technologies, status, images) come from the project, so they are
 * never duplicated or allowed to drift. A case study can be approved only while its project's
 * claims are approved, and is visible only while the project is visible too.
 *
 * @property int $id
 * @property int $project_id
 * @property string $title
 * @property string $slug
 * @property ?string $summary
 * @property ?string $overview
 * @property ?string $challenge
 * @property ?list<string> $objectives
 * @property ?string $solution
 * @property ?list<array{area:string,text:string}> $architecture
 * @property ?list<array{technology:string,reason:string}> $technology_rationale
 * @property ?list<array{title:string,text:string,status?:string}> $considerations
 * @property ?string $implementation_status_detail
 * @property ?list<string> $outcomes
 * @property ?list<array{type:string,data:array<string,mixed>}> $sections
 * @property bool $is_featured
 */
class CaseStudy extends PortfolioRecord
{
    use Auditable;

    protected $fillable = [
        'project_id', 'title', 'slug', 'summary', 'overview', 'challenge', 'objectives', 'solution', 'architecture',
        'technology_rationale', 'considerations', 'implementation_status_detail', 'outcomes', 'sections', 'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'objectives' => 'array',
            'architecture' => 'array',
            'technology_rationale' => 'array',
            'considerations' => 'array',
            'outcomes' => 'array',
            'sections' => 'array',
            'is_featured' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CaseStudy $c) {
            $html = app(HtmlSanitizer::class);
            foreach (['overview', 'challenge', 'solution', 'implementation_status_detail'] as $field) {
                if ($c->isDirty($field)) {
                    $c->{$field} = $html->clean($c->{$field});
                }
            }
            foreach (['title', 'summary'] as $field) {
                if ($c->{$field} !== null) {
                    $c->{$field} = trim(strip_tags($c->{$field}));
                }
            }
            foreach (['objectives', 'outcomes'] as $field) {
                if ($c->isDirty($field)) {
                    $c->{$field} = Project::cleanList($c->{$field});
                }
            }
            foreach (['architecture', 'technology_rationale', 'considerations'] as $field) {
                if ($c->isDirty($field)) {
                    $c->{$field} = self::cleanRows($c->{$field});
                }
            }
            if ($c->isDirty('sections')) {
                $c->sections = app(ContentSections::class)->normalise($c->sections);
            }
            $c->updated_by = auth()->id() ?? $c->updated_by;
        });
    }

    /**
     * @param  mixed  $rows
     * @return list<array<string,string>>|null
     */
    private static function cleanRows($rows): ?array
    {
        if (! is_array($rows)) {
            return null;
        }
        $clean = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $item = array_filter(array_map(fn ($v) => is_scalar($v) ? trim(strip_tags((string) $v)) : '', $row), fn ($v) => $v !== '');
            if ($item !== []) {
                $clean[] = $item;
            }
        }

        return $clean === [] ? null : $clean;
    }

    public function materialClaims(): array
    {
        return $this->only([
            'project_id', 'title', 'slug', 'summary', 'overview', 'challenge', 'objectives', 'solution', 'architecture',
            'technology_rationale', 'considerations', 'implementation_status_detail', 'outcomes', 'sections',
        ]);
    }

    public function approvalBlockers(): array
    {
        $blockers = [];
        $project = $this->project()->withTrashed()->first();
        if ($project === null || ! in_array($project->publication_status, [PublicationStatus::Approved, PublicationStatus::Published], true)
            || ! $project->approvalIsCurrent()) {
            $blockers[] = "The project's claims must be approved first. The case study relies on them for its facts.";
        }
        foreach (['summary' => 'Add a summary.', 'overview' => 'Add the project overview.', 'challenge' => 'Describe the challenge.', 'solution' => 'Describe the technical solution.'] as $field => $message) {
            if (blank($this->{$field})) {
                $blockers[] = $message;
            }
        }

        return $blockers;
    }

    public function publicationBlockers(): array
    {
        $project = $this->project()->first();

        return $project !== null && $project->isPubliclyVisible()
            ? []
            : ['Publish the project first. A case study is never visible without its project.'];
    }

    public function publicPath(): string
    {
        return '/case-studies/'.$this->slug;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}
