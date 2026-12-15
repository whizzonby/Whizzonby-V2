<?php

namespace App\Modules\Portfolio;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\PublicContent;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\ProjectMedia;
use Illuminate\Support\Facades\Cache;

/**
 * The public view of the portfolio (spec §34), built as one snapshot of everything publicly
 * visible and cached under the shared content version key (bumped on any content change).
 *
 * Visibility is decided in exactly one place (snapshot()):
 * - projects: published, approved, approval fingerprint still matching the claims;
 * - case studies: the same, AND their project visible;
 * - products: the same; a linked project or case study is only referenced if visible;
 * - media: only `publish_permitted` images of visible projects, and logos of visible products.
 *
 * Listings, filters, search, related content, the sitemap and public media access all read
 * the snapshot, so an unpublished record can't leak through any of them.
 */
class PublicPortfolio
{
    private const TTL_MINUTES = 10;

    /** @var array<string,mixed>|null */
    private ?array $memo = null;

    /** @return array{projects:array<string,array<string,mixed>>,case_studies:array<string,array<string,mixed>>,products:array<string,array<string,mixed>>,media:array<string,bool>} */
    public function snapshot(): array
    {
        return $this->memo ??= Cache::remember(PublicContent::versionedKey('portfolio:snapshot'), now()->addMinutes(self::TTL_MINUTES), fn () => $this->build());
    }

    /** @return array<string,mixed> */
    private function build(): array
    {
        $presenter = new PortfolioPresenter;

        $projects = Project::query()->candidatesForPublic()
            ->with(['technologies', 'services', 'industries', 'media.asset', 'seo'])
            ->orderByDesc('is_featured')->orderBy('display_order')->orderBy('title')->get()
            ->filter(fn (Project $p) => $p->isPubliclyVisible());

        $caseStudies = CaseStudy::query()->candidatesForPublic()->with('seo')->get()
            ->filter(fn (CaseStudy $c) => $c->isPubliclyVisible() && $projects->contains('id', $c->project_id));
        $caseStudyByProject = $caseStudies->keyBy('project_id');

        $products = Product::query()->candidatesForPublic()->with(['logo', 'seo'])
            ->orderBy('display_order')->orderBy('name')->get()
            ->filter(fn (Product $p) => $p->isPubliclyVisible() && ($p->logo === null || ! $p->logo->is_fixture));

        $projectData = [];
        $media = [];
        foreach ($projects as $p) {
            $caseStudy = $caseStudyByProject->get($p->id);
            // Canonical route: a project with a published case study is presented by the case study.
            $detail = $presenter->projectDetail($p, $caseStudy?->publicPath());
            $detail['case_study'] = $caseStudy ? ['title' => $caseStudy->title, 'slug' => $caseStudy->slug, 'href' => $caseStudy->publicPath()] : null;
            $detail['products'] = $products->where('project_id', $p->id)
                ->map(fn (Product $pr) => ['name' => $pr->name, 'slug' => $pr->slug, 'href' => $pr->publicPath()])->values()->all();
            $detail['_project_id'] = $p->id;
            $projectData[$p->slug] = $detail;
            foreach ($p->media as $m) {
                /** @var ProjectMedia $m */
                if ($m->publish_permitted && $m->asset !== null && ! $m->asset->is_fixture) {
                    $media[$m->asset->uuid] = true;
                }
            }
        }

        $caseStudyData = [];
        foreach ($caseStudies as $c) {
            $project = collect($projectData)->firstWhere('_project_id', $c->project_id);
            $caseStudyData[$c->slug] = $presenter->caseStudyDetail($c, $project) + [
                'products' => $project['products'],
                '_project_slug' => $project['slug'],
            ];
        }

        $productData = [];
        foreach ($products as $p) {
            $project = $p->project_id ? collect($projectData)->firstWhere('_project_id', $p->project_id) : null;
            $productData[$p->slug] = $presenter->productDetail($p) + [
                'project' => $project ? ['title' => $project['title'], 'href' => $project['href']] : null,
                'case_study' => $project['case_study'] ?? null,
                'technologies' => $project['technologies'] ?? [],
                'media' => $project['media'] ?? [],
            ];
            if ($p->logo !== null) {
                $media[$p->logo->uuid] = true;
            }
        }

        return ['projects' => $projectData, 'case_studies' => $caseStudyData, 'products' => $productData, 'media' => $media];
    }

    /**
     * @param  array{service?:?string,industry?:?string,classification?:?string,technology?:?string,status?:?string,q?:?string,featured?:bool}  $filters
     * @return array{data:list<array<string,mixed>>,meta:array<string,mixed>}
     */
    public function projects(array $filters, int $page = 1, int $perPage = 12): array
    {
        $all = array_values($this->snapshot()['projects']);
        $matches = array_values(array_filter($all, fn (array $p) => $this->matches($p, $filters)));

        return $this->paginate(array_map(fn ($p) => $this->summary($p), $matches), $page, $perPage);
    }

    /** Filter options that actually have published projects behind them (no empty filters). @return array<string,list<array{value:string,label:string,count:int}>> */
    public function facets(): array
    {
        $all = array_values($this->snapshot()['projects']);
        $count = function (callable $extract) use ($all): array {
            $options = [];
            foreach ($all as $p) {
                foreach ($extract($p) as [$value, $label]) {
                    $options[$value] ??= ['value' => $value, 'label' => $label, 'count' => 0];
                    $options[$value]['count']++;
                }
            }
            $options = array_values($options);
            usort($options, fn ($a, $b) => strcmp($a['label'], $b['label']));

            return $options;
        };

        return [
            'service' => $count(fn ($p) => array_map(fn ($s) => [$s['slug'], $s['title']], $p['services'])),
            'industry' => $count(fn ($p) => array_map(fn ($i) => [$i['slug'], $i['title']], $p['industries'])),
            'classification' => $count(fn ($p) => [[$p['classification']['value'], $p['classification']['label']]]),
            'technology' => $count(fn ($p) => array_map(fn ($t) => [$t['slug'], $t['name']], $p['technologies'])),
            'status' => $count(fn ($p) => [[$p['implementation_status']['value'], $p['implementation_status']['label']]]),
        ];
    }

    /** @return array<string,mixed>|null */
    public function project(string $slug): ?array
    {
        $p = $this->snapshot()['projects'][$slug] ?? null;
        if ($p === null) {
            return null;
        }

        return $this->strip($p) + ['related' => $this->relatedProjects($p)];
    }

    /** @return list<array<string,mixed>> */
    public function featuredProjects(int $limit = 3): array
    {
        $featured = array_filter($this->snapshot()['projects'], fn ($p) => $p['is_featured']);

        return array_values(array_map(fn ($p) => $this->summary($p), array_slice($featured, 0, $limit)));
    }

    /**
     * @param  array{service?:?string,industry?:?string}  $filters
     * @return array{data:list<array<string,mixed>>,meta:array<string,mixed>}
     */
    public function caseStudies(array $filters, int $page = 1, int $perPage = 12): array
    {
        $items = array_values(array_filter($this->snapshot()['case_studies'], function (array $c) use ($filters) {
            return $this->matches(['title' => $c['title'], 'summary' => $c['summary']] + $c['project'], $filters);
        }));
        usort($items, fn ($a, $b) => ($b['is_featured'] <=> $a['is_featured']) ?: strcmp($a['title'], $b['title']));
        $items = array_map(fn ($c) => array_intersect_key($c, array_flip(['title', 'slug', 'href', 'summary', 'challenge_excerpt', 'approach_excerpt', 'is_featured', 'project'])), $items);

        return $this->paginate($items, $page, $perPage);
    }

    /** @return array<string,mixed>|null */
    public function caseStudy(string $slug): ?array
    {
        $c = $this->snapshot()['case_studies'][$slug] ?? null;
        if ($c === null) {
            return null;
        }
        $project = $this->snapshot()['projects'][$c['_project_slug']];
        unset($c['_project_slug']);

        return $c + ['related' => $this->relatedProjects($project)];
    }

    /** @return list<array<string,mixed>> */
    public function products(): array
    {
        return array_values(array_map(
            fn ($p) => array_intersect_key($p, array_flip(['name', 'slug', 'href', 'category', 'summary', 'audience', 'availability', 'platforms', 'logo', 'case_study'])),
            $this->snapshot()['products'],
        ));
    }

    /** @return array<string,mixed>|null */
    public function product(string $slug): ?array
    {
        return $this->snapshot()['products'][$slug] ?? null;
    }

    /** Published projects tagged with a service (for service pages). @return list<array<string,mixed>> */
    public function projectsForService(string $serviceSlug, int $limit = 3): array
    {
        return array_slice($this->projects(['service' => $serviceSlug], 1, $limit)['data'], 0, $limit);
    }

    /** @return list<array<string,mixed>> */
    public function projectsForIndustry(string $industrySlug, int $limit = 3): array
    {
        return array_slice($this->projects(['industry' => $industrySlug], 1, $limit)['data'], 0, $limit);
    }

    /** @return list<array<string,mixed>> */
    public function industries(): array
    {
        return Cache::remember(PublicContent::versionedKey('portfolio:industries'), now()->addMinutes(self::TTL_MINUTES), function () {
            $presenter = new PortfolioPresenter;

            return Industry::query()->published()->with('featuredImage')->get()
                ->map(fn (Industry $i) => $presenter->industrySummary($i))->values()->all();
        });
    }

    /** @return array<string,mixed>|null */
    public function industry(string $slug): ?array
    {
        $detail = Cache::remember(PublicContent::versionedKey("portfolio:industry:$slug"), now()->addMinutes(self::TTL_MINUTES), function () use ($slug) {
            $i = Industry::query()->published()->where('slug', $slug)
                ->with(['featuredImage', 'seo', 'services'])->first();

            return $i ? (new PortfolioPresenter)->industryDetail($i) : false;
        });

        return $detail === false ? null : $detail + ['projects' => $this->projectsForIndustry($slug)];
    }

    public function hasPublicContent(): bool
    {
        return $this->snapshot()['projects'] !== [] || $this->snapshot()['products'] !== [];
    }

    /** Whether a private media asset may be served because a visible record permits it. */
    public function mediaIsPublic(MediaAsset $asset): bool
    {
        return ! $asset->is_fixture && isset($this->snapshot()['media'][$asset->uuid]);
    }

    /** Is a slug a published, referenceable record? Used to validate enquiry context. */
    public function exists(string $type, string $slug): bool
    {
        return match ($type) {
            'project' => isset($this->snapshot()['projects'][$slug]),
            'case_study' => isset($this->snapshot()['case_studies'][$slug]),
            'product' => isset($this->snapshot()['products'][$slug]),
            'industry' => Industry::query()->published()->where('slug', $slug)->exists(),
            default => false,
        };
    }

    /** @return list<array{path:string,updated_at:?string}> */
    public function sitemapEntries(): array
    {
        $entries = [];
        // Landing pages exist only while they have published content.
        $snapshot = $this->snapshot();
        foreach (['/our-work' => $snapshot['projects'], '/case-studies' => $snapshot['case_studies'], '/products' => $snapshot['products']] as $path => $items) {
            if ($items !== []) {
                $entries[] = ['path' => $path, 'updated_at' => null];
            }
        }
        if (Industry::query()->published()->exists()) {
            $entries[] = ['path' => '/industries', 'updated_at' => null];
        }
        foreach ($this->snapshot()['projects'] as $p) {
            // Projects presented by a case study are not separate indexable pages.
            if ($p['case_study'] === null) {
                $entries[] = ['path' => $p['href'], 'updated_at' => $p['updated_at']];
            }
        }
        foreach ($this->snapshot()['case_studies'] as $c) {
            $entries[] = ['path' => $c['href'], 'updated_at' => $c['updated_at']];
        }
        foreach ($this->snapshot()['products'] as $p) {
            $entries[] = ['path' => $p['href'], 'updated_at' => $p['updated_at']];
        }
        foreach (Industry::query()->published()->get(['slug', 'updated_at']) as $i) {
            $entries[] = ['path' => $i->publicPath(), 'updated_at' => $i->updated_at?->toIso8601String()];
        }

        return $entries;
    }

    /**
     * @param  array<string,mixed>  $p
     * @param  array<string,mixed>  $filters
     */
    private function matches(array $p, array $filters): bool
    {
        $in = fn (string $key, string $field, ?string $value) => $value === null || $value === ''
            || in_array($value, array_column($p[$key] ?? [], $field), true);

        if (! $in('services', 'slug', $filters['service'] ?? null) || ! $in('industries', 'slug', $filters['industry'] ?? null)
            || ! $in('technologies', 'slug', $filters['technology'] ?? null)) {
            return false;
        }
        if (! empty($filters['classification']) && ($p['classification']['value'] ?? null) !== $filters['classification']) {
            return false;
        }
        if (! empty($filters['status']) && ($p['implementation_status']['value'] ?? null) !== $filters['status']) {
            return false;
        }
        if (! empty($filters['featured']) && empty($p['is_featured'])) {
            return false;
        }
        $q = trim(mb_strtolower((string) ($filters['q'] ?? '')));
        if ($q !== '') {
            // Search covers the title and the approved description only (spec §10).
            $haystack = mb_strtolower(($p['title'] ?? '').' '.($p['summary'] ?? ''));
            foreach (preg_split('/\s+/', $q) ?: [] as $term) {
                if ($term !== '' && ! str_contains($haystack, $term)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string,mixed>  $p
     * @return list<array<string,mixed>>
     */
    private function relatedProjects(array $p, int $limit = 3): array
    {
        $services = array_column($p['services'], 'slug');
        $industries = array_column($p['industries'], 'slug');
        $scored = [];
        foreach ($this->snapshot()['projects'] as $slug => $other) {
            if ($slug === $p['slug']) {
                continue;
            }
            $score = count(array_intersect($services, array_column($other['services'], 'slug'))) * 2
                + count(array_intersect($industries, array_column($other['industries'], 'slug')));
            if ($score > 0) {
                $scored[] = [$score, $other];
            }
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);

        return array_map(fn ($s) => $this->summary($s[1]), array_slice($scored, 0, $limit));
    }

    /**
     * @param  array<string,mixed>  $p
     * @return array<string,mixed>
     */
    private function summary(array $p): array
    {
        return array_intersect_key($p, array_flip([
            'title', 'slug', 'href', 'classification', 'implementation_status', 'summary', 'capabilities', 'is_featured',
            'services', 'industries', 'technologies', 'cover', 'case_study',
        ]));
    }

    /**
     * @param  array<string,mixed>  $p
     * @return array<string,mixed>
     */
    private function strip(array $p): array
    {
        unset($p['_project_id']);

        return $p;
    }

    /**
     * @param  list<array<string,mixed>>  $items
     * @return array{data:list<array<string,mixed>>,meta:array<string,mixed>}
     */
    private function paginate(array $items, int $page, int $perPage): array
    {
        $total = count($items);
        $perPage = max(1, min(48, $perPage));
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        return [
            'data' => array_slice($items, ($page - 1) * $perPage, $perPage),
            'meta' => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $lastPage],
        ];
    }
}
