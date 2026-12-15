<?php

namespace App\Modules\Portfolio;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\PreviewToken;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds draft previews for an administrator's expiring preview token (spec §33).
 *
 * Previews are never cached, never part of the public snapshot and only reachable with a
 * valid token through the internal API (Next.js server). Archived records are excluded.
 */
class PortfolioPreview
{
    /** @return array{type:string,data:array<string,mixed>}|null */
    public function build(PreviewToken $token, string $plainToken): ?array
    {
        $presenter = new PortfolioPresenter($plainToken);

        if ($token->scope === PreviewToken::SCOPE_PORTFOLIO) {
            $projects = $this->projectsQuery()->get();

            return ['type' => 'portfolio', 'data' => [
                'projects' => $projects->map(function (Project $p) use ($presenter) {
                    return $presenter->projectSummary($p) + ['publication_status' => $p->publication_status->label()];
                })->values()->all(),
            ]];
        }

        $record = $token->previewable;
        if ($record instanceof Project && ! $this->archived($record)) {
            $record->load(['technologies', 'services', 'industries', 'media.asset', 'seo']);

            return ['type' => 'project', 'data' => $presenter->projectDetail($record) + $this->meta($record)];
        }
        if ($record instanceof CaseStudy && ! $this->archived($record)) {
            $project = $record->project()->withTrashed()->with(['technologies', 'services', 'industries', 'media.asset', 'seo'])->first();
            if ($project === null) {
                return null;
            }

            return ['type' => 'case_study', 'data' => $presenter->caseStudyDetail($record->load('seo'), $presenter->projectDetail($project)) + $this->meta($record)];
        }
        if ($record instanceof Product && ! $this->archived($record)) {
            $record->load(['logo', 'seo']);
            $project = $record->project()->with(['technologies', 'services', 'industries', 'media.asset'])->first();

            return ['type' => 'product', 'data' => $presenter->productDetail($record) + [
                'technologies' => $project ? $presenter->projectSummary($project)['technologies'] : [],
                'media' => $project ? $presenter->projectDetail($project)['media'] : [],
            ] + $this->meta($record)];
        }

        return null;
    }

    /** Can this asset be shown in this preview? Only images belonging to the previewed content. */
    public function mediaAllowed(PreviewToken $token, MediaAsset $asset): bool
    {
        if ($token->scope === PreviewToken::SCOPE_PORTFOLIO) {
            return $this->projectsQuery()->whereHas('media', fn ($q) => $q->where('media_asset_id', $asset->id))->exists();
        }
        $record = $token->previewable;
        $projectId = match (true) {
            $record instanceof Project => $record->id,
            $record instanceof CaseStudy, $record instanceof Product => $record->project_id,
            default => null,
        };
        if ($record instanceof Product && $record->logo_media_id === $asset->id) {
            return true;
        }

        return $projectId !== null && Project::withTrashed()->whereKey($projectId)
            ->whereHas('media', fn ($q) => $q->where('media_asset_id', $asset->id))->exists();
    }

    /** @return Builder<Project> */
    private function projectsQuery()
    {
        return Project::query()->where('publication_status', '!=', PublicationStatus::Archived->value)
            ->with(['technologies', 'services', 'industries', 'media.asset'])
            ->orderByDesc('is_featured')->orderBy('display_order')->orderBy('title');
    }

    private function archived(Project|CaseStudy|Product $record): bool
    {
        return $record->publication_status === PublicationStatus::Archived;
    }

    /** @return array{preview:array{publication_status:string,approval_current:bool}} */
    private function meta(Project|CaseStudy|Product $record): array
    {
        return ['preview' => [
            'publication_status' => $record->publication_status->label(),
            'approval_current' => $record->approvalIsCurrent(),
        ]];
    }
}
