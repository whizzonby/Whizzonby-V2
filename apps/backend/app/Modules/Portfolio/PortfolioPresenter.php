<?php

namespace App\Modules\Portfolio;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Content\PublicContent;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\ProjectMedia;
use App\Modules\Portfolio\Models\Technology;

/**
 * Turns portfolio models into explicit, allowlisted public arrays (spec §34). Nothing is
 * serialised from a model directly: internal verification fields, evidence, reviewer
 * identities, storage paths and workflow metadata are never read here.
 *
 * In preview mode (an administrator's expiring preview token), unapproved records and media
 * are included, every image URL goes through the token-checked preview media route, and each
 * image says whether it is permitted for publication.
 */
class PortfolioPresenter
{
    public function __construct(private readonly ?string $previewToken = null) {}

    public function isPreview(): bool
    {
        return $this->previewToken !== null;
    }

    /** @return array<string,mixed> */
    public function projectSummary(Project $p, ?string $canonicalPath = null): array
    {
        $media = $this->projectMedia($p);
        $cover = collect($media)->firstWhere('is_cover', true)
            ?? collect($media)->first(fn ($m) => in_array($m['kind'], [MediaKind::DesktopScreenshot->value, MediaKind::Photo->value, MediaKind::MobileScreenshot->value], true));

        return [
            'title' => $p->title,
            'slug' => $p->slug,
            'href' => $canonicalPath ?? $p->publicPath(),
            'classification' => ['value' => $p->classification->value, 'label' => $p->classification->label()],
            'implementation_status' => ['value' => $p->implementation_status->value, 'label' => $p->implementation_status->label()],
            'summary' => $p->summary,
            'capabilities' => $p->capabilities ?? [],
            'is_featured' => $p->is_featured,
            'services' => $p->services->sortBy('pivot.sort_order')
                ->filter(fn (Service $s) => $this->isPreview() || $s->isPublished())
                ->map(fn (Service $s) => ['title' => $s->title, 'slug' => $s->slug])->values()->all(),
            'industries' => $p->industries->sortBy('pivot.sort_order')
                ->filter(fn (Industry $i) => $this->isPreview() || $i->isPublished())
                ->map(fn (Industry $i) => ['title' => $i->title, 'slug' => $i->slug])->values()->all(),
            'technologies' => $p->technologies->sortBy('pivot.sort_order')
                ->map(fn (Technology $t) => $this->technology($t))->values()->all(),
            'cover' => $cover,
        ];
    }

    /** @return array<string,mixed> */
    public function projectDetail(Project $p, ?string $canonicalPath = null): array
    {
        return $this->projectSummary($p, $canonicalPath) + [
            'overview' => $p->overview,
            'role_summary' => $p->role_summary,
            'attribution_note' => $p->attribution_note,
            'duration' => $p->duration,
            // A client is named only when disclosure has been permitted.
            'client' => $p->permission_client_identity ? $p->client_name : null,
            'status_note' => $p->status_note,
            'media' => $this->projectMedia($p),
            'seo' => $this->seo($p->seo),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string,mixed>  $projectDetail
     * @return array<string,mixed>
     */
    public function caseStudySummary(CaseStudy $c, array $projectDetail): array
    {
        return [
            'title' => $c->title,
            'slug' => $c->slug,
            'href' => $c->publicPath(),
            'summary' => $c->summary ?? $projectDetail['summary'],
            'challenge_excerpt' => $this->excerpt($c->challenge, 220),
            'approach_excerpt' => $this->excerpt($c->solution, 220),
            'is_featured' => $c->is_featured,
            'project' => array_intersect_key($projectDetail, array_flip([
                'title', 'slug', 'classification', 'implementation_status', 'capabilities', 'services', 'industries', 'technologies', 'cover',
            ])),
        ];
    }

    /**
     * @param  array<string,mixed>  $projectDetail
     * @return array<string,mixed>
     */
    public function caseStudyDetail(CaseStudy $c, array $projectDetail): array
    {
        $content = app(PublicContent::class);

        return $this->caseStudySummary($c, $projectDetail) + [
            'overview' => $c->overview,
            'challenge' => $c->challenge,
            'objectives' => $c->objectives ?? [],
            'solution' => $c->solution,
            'architecture' => $c->architecture ?? [],
            'technology_rationale' => $c->technology_rationale ?? [],
            'considerations' => $c->considerations ?? [],
            'implementation_status_detail' => $c->implementation_status_detail,
            'outcomes' => $c->outcomes ?? [],
            'sections' => array_map(fn (array $s) => $content->resolvePublicSection($s), $c->sections ?? []),
            'facts' => array_intersect_key($projectDetail, array_flip([
                'classification', 'implementation_status', 'role_summary', 'duration', 'client', 'attribution_note',
                'technologies', 'industries', 'services', 'status_note',
            ])),
            'media' => $projectDetail['media'],
            'seo' => $this->seo($c->seo),
            'updated_at' => $c->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string,mixed> */
    public function productSummary(Product $p): array
    {
        return [
            'name' => $p->name,
            'slug' => $p->slug,
            'href' => $p->publicPath(),
            'category' => $p->category,
            'summary' => $p->summary,
            'audience' => $p->audience,
            'availability' => ['value' => $p->availability->value, 'label' => $p->availability->label()],
            'platforms' => array_map(fn (string $v) => ['value' => $v, 'label' => ProductPlatform::from($v)->label()], $p->platforms ?? []),
            'logo' => $p->logo ? $this->image($p->logo, null) : null,
        ];
    }

    /** @return array<string,mixed> */
    public function productDetail(Product $p): array
    {
        // Only verified destinations get a link (spec §15).
        $links = array_values(array_filter([
            $p->website_verified && $p->website_url ? ['type' => 'website', 'label' => 'Visit the product website', 'url' => $p->website_url] : null,
            $p->app_store_verified && $p->app_store_url ? ['type' => 'app_store', 'label' => 'Download on the App Store', 'url' => $p->app_store_url] : null,
            $p->play_store_verified && $p->play_store_url ? ['type' => 'play_store', 'label' => 'Get it on Google Play', 'url' => $p->play_store_url] : null,
        ]));

        return $this->productSummary($p) + [
            'description' => $p->description,
            'problem' => $p->problem,
            'features' => $p->features ?? [],
            'availability_note' => $p->availability_note,
            'highlights' => $p->highlights ?? [],
            'links' => $links,
            'seo' => $this->seo($p->seo),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string,mixed> */
    public function industrySummary(Industry $i): array
    {
        return [
            'title' => $i->title,
            'slug' => $i->slug,
            'href' => $i->publicPath(),
            'eyebrow' => $i->eyebrow,
            'summary' => $i->summary,
            'image' => $i->featuredImage && ! $i->featuredImage->isPrivate() ? $this->image($i->featuredImage, null) : null,
        ];
    }

    /** @return array<string,mixed> */
    public function industryDetail(Industry $i): array
    {
        return $this->industrySummary($i) + [
            'headline' => $i->headline,
            'introduction' => $i->introduction,
            'challenges' => $i->challenges ?? [],
            'opportunities' => $i->opportunities ?? [],
            'solutions' => $i->solutions ?? [],
            'considerations' => $i->considerations ?? [],
            'delivery_note' => $i->delivery_note,
            'faqs' => $i->faqs ?? [],
            'cta_heading' => $i->cta_heading,
            'cta_text' => $i->cta_text,
            'services' => $i->services->filter(fn (Service $s) => $s->isPublished())->sortBy('pivot.sort_order')
                ->map(fn (Service $s) => ['title' => $s->title, 'slug' => $s->slug, 'summary' => $s->summary])->values()->all(),
            'seo' => $this->seo($i->seo),
            'updated_at' => $i->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string,mixed>> */
    private function projectMedia(Project $p): array
    {
        return $p->media
            ->filter(fn (ProjectMedia $m) => $m->asset !== null && ! $m->asset->trashed() && ($this->isPreview() || $m->publish_permitted))
            ->map(function (ProjectMedia $m) {
                $item = $this->image($m->asset, $m->kind === MediaKind::Diagram ? $m->title : null);
                $item['caption'] = $m->caption ?? $item['caption'];
                $item['kind'] = $m->kind->value;
                $item['is_cover'] = $m->is_cover;
                $item['title'] = $m->title;
                $item['description'] = $m->description;
                $item['version'] = $m->version;
                if ($this->isPreview()) {
                    $item['publish_permitted'] = $m->publish_permitted;
                    $item['is_fixture'] = $m->asset->is_fixture;
                }

                return $item;
            })->values()->all();
    }

    /** @return array<string,mixed> */
    private function technology(Technology $t): array
    {
        return [
            'name' => $t->name,
            'slug' => $t->slug,
            'category' => ['value' => $t->category->value, 'label' => $t->category->label()],
        ];
    }

    /** @return array{url:string,alt:string,width:?int,height:?int,caption:?string} */
    private function image(MediaAsset $m, ?string $altFallback): array
    {
        $url = $this->isPreview()
            ? '/media/preview/'.$this->previewToken.'/'.$m->uuid.'.'.pathinfo($m->path, PATHINFO_EXTENSION)
            : $m->publicUrl();

        return [
            'url' => $url,
            'alt' => $m->alt_text ?: ($altFallback ?? ''),
            'width' => $m->width,
            'height' => $m->height,
            'caption' => $m->caption,
        ];
    }

    private function excerpt(?string $html, int $length): ?string
    {
        if ($html === null) {
            return null;
        }
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))) ?? '');

        return $text === '' ? null : (mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)).'…' : $text);
    }

    /** @return array<string,string>|null */
    private function seo(?SeoMetadata $seo): ?array
    {
        if ($seo === null) {
            return null;
        }
        $data = array_filter([
            'title' => $seo->meta_title,
            'description' => $seo->meta_description,
        ]);

        return $data === [] ? null : $data;
    }
}
