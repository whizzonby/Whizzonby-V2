<?php

namespace App\Modules\Seo;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Topic;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\PublicPortfolio;
use Illuminate\Database\Eloquent\Model;

/**
 * Technical SEO checks (spec §40–§41). Lists every public record with its effective title,
 * description, canonical and indexability, and raises warnings: missing or duplicate titles,
 * missing descriptions, invalid canonicals, public images without alternative text, internal links
 * that don't resolve, overdue content reviews, redirect loops, and any manifest path that isn't
 * backed by published content. Warnings help editors; they are not a ranking score.
 */
class SeoAudit
{
    /** @return array{records:list<array<string,mixed>>, issues:list<array{severity:string,type:string,message:string,url:?string}>} */
    public function run(): array
    {
        $records = $this->records();
        $issues = [];
        $titles = [];
        foreach ($records as $r) {
            if ($r['title'] === '') {
                $issues[] = $this->issue('error', 'Missing title', "{$r['type']} has no title", $r['path']);
            } else {
                $titles[mb_strtolower($r['title'])][] = $r['path'];
            }
            if ($r['description'] === '') {
                $issues[] = $this->issue('warning', 'Missing description', "{$r['type']} \"{$r['label']}\" has no meta description or summary", $r['path']);
            }
            if ($r['canonical'] !== null && (! str_starts_with($r['canonical'], 'https://') || filter_var($r['canonical'], FILTER_VALIDATE_URL) === false)) {
                $issues[] = $this->issue('error', 'Invalid canonical URL', "Canonical for \"{$r['label']}\" must be a full https:// address", $r['path']);
            }
            if ($r['review_on'] !== null && $r['review_on'] < today()->toDateString()) {
                $issues[] = $this->issue('info', 'Content review overdue', "\"{$r['label']}\" was due for review on {$r['review_on']}", $r['path']);
            }
        }
        foreach ($titles as $title => $paths) {
            if (count($paths) > 1) {
                $issues[] = $this->issue('warning', 'Duplicate title', "\"{$title}\" is used by ".count($paths).' pages: '.implode(', ', $paths), $paths[0]);
            }
        }
        foreach (MediaAsset::query()->where('visibility', 'public')->where('mime_type', 'like', 'image/%')->where(fn ($q) => $q->whereNull('alt_text')->orWhere('alt_text', ''))->limit(50)->get() as $m) {
            $issues[] = $this->issue('warning', 'Missing alternative text', 'Public image '.($m->original_filename ?? "#{$m->id}").' has no alternative text', null);
        }
        foreach ($this->brokenLinks() as [$from, $to]) {
            $issues[] = $this->issue('error', 'Broken internal link', "{$from} links to {$to}, which is not a published page", $from);
        }
        foreach ($this->redirectProblems() as $message) {
            $issues[] = $this->issue('error', 'Redirect problem', $message, null);
        }
        $published = array_flip(array_column($records, 'path'));
        foreach (app(PublicRoutes::class)->manifest()['paths'] as $path) {
            if (! isset($published[$path]) && ! in_array($path, ['/insights', '/newsletter'], true) && ! str_starts_with($path, '/insights/topics/') && ! str_starts_with($path, '/insights/authors/') && ! str_starts_with($path, '/our-work/')) {
                $issues[] = $this->issue('error', 'Unexpected public page', "{$path} is reachable but has no published record behind it", $path);
            }
        }
        usort($issues, fn ($a, $b) => ['error' => 0, 'warning' => 1, 'info' => 2][$a['severity']] <=> ['error' => 0, 'warning' => 1, 'info' => 2][$b['severity']]);

        return ['records' => $records, 'issues' => $issues];
    }

    /** @return list<array<string,mixed>> */
    public function records(): array
    {
        $out = [];
        $add = function (string $type, Model $m, string $label, string $path, ?string $summary, bool $indexable = true) use (&$out) {
            /** @var SeoMetadata|null $seo */
            $seo = $m->getRelationValue('seo');
            $out[] = [
                'type' => $type, 'label' => $label, 'path' => $path, 'model' => $m::class, 'id' => $m->getKey(),
                'title' => trim((string) ($seo->meta_title ?? $label)),
                'description' => trim((string) ($seo->meta_description ?? $summary ?? '')),
                'canonical' => $seo?->canonical_url,
                'indexable' => $indexable && ! str_contains((string) $seo?->robots, 'noindex'),
                'in_sitemap' => $indexable && ! str_contains((string) $seo?->robots, 'noindex') && ($seo->sitemap_include ?? true),
                'og_image' => $seo?->og_image_id !== null,
                'review_on' => $seo?->review_on?->toDateString(),
            ];
        };
        foreach (Service::query()->published()->with('seo')->get() as $s) {
            $add('Service', $s, $s->title, $s->publicPath(), $s->summary);
        }
        foreach (Page::query()->published()->with('seo')->get() as $p) {
            $add('Page', $p, $p->title, $p->publicPath(), $p->summary);
        }
        foreach (Industry::query()->published()->with('seo')->get() as $i) {
            $add('Industry', $i, $i->title, $i->publicPath(), $i->summary);
        }
        $snap = app(PublicPortfolio::class)->snapshot();
        foreach (CaseStudy::query()->whereIn('slug', array_keys($snap['case_studies']))->with('seo')->get() as $c) {
            $add('Case study', $c, $c->title, $c->publicPath(), $c->summary);
        }
        foreach (Product::query()->whereIn('slug', array_keys($snap['products']))->with('seo')->get() as $p) {
            $add('Product', $p, (string) $p->getAttribute('name'), $p->publicPath(), (string) $p->getAttribute('summary'));
        }
        foreach (Article::query()->live()->with(['seo', 'liveVersion'])->get() as $a) {
            $add('Article', $a, (string) ($a->liveVersion->snapshot['title'] ?? $a->title), $a->publicPath(), $a->liveVersion->snapshot['summary'] ?? $a->summary);
        }
        foreach (LandingPage::query()->published()->with('seo')->get() as $p) {
            $add('Campaign page', $p, $p->title, $p->publicPath(), $p->content['hero']['intro'] ?? null, $p->indexable);
        }
        foreach (Topic::query()->where('is_active', true)->with('seo')->get() as $t) {
            if (in_array($t->publicPath(), app(PublicRoutes::class)->manifest()['paths'], true)) {
                $add('Topic', $t, $t->title, $t->publicPath(), $t->description);
            }
        }

        return $out;
    }

    /** Internal links in live articles, campaign pages and CMS pages that don't resolve. @return list<array{0:string,1:string}> */
    public function brokenLinks(): array
    {
        $valid = array_flip([...app(PublicRoutes::class)->manifest()['paths'], ...array_map(fn ($p) => rtrim($p, '/') ?: '/', (array) config('whizzonby.seo.coded_paths', []))]);
        $redirects = array_column(app(PublicRoutes::class)->manifest()['redirects'], 'from');
        $check = function (string $from, string $html) use ($valid, $redirects): array {
            $out = [];
            preg_match_all('#href="(/[^"\#?]*)#', $html, $m);
            foreach (array_unique($m[1]) as $href) {
                $path = rtrim(strtolower($href), '/') ?: '/';
                if (! isset($valid[$path]) && ! in_array($path, $redirects, true) && ! str_starts_with($path, '/procurement/')) {
                    $out[] = [$from, $href];
                }
            }

            return $out;
        };
        $broken = [];
        foreach (Article::query()->live()->with('liveVersion')->get() as $a) {
            $body = $a->liveVersion->snapshot['body'] ?? [];
            $html = implode(' ', array_map(fn ($b) => ($b['html'] ?? '').(isset($b['items']) ? implode(' ', $b['items']) : '').(isset($b['href']) ? '<a href="'.$b['href'].'">' : ''), $body));
            $broken = [...$broken, ...$check($a->publicPath(), $html)];
        }
        foreach (LandingPage::query()->published()->get() as $p) {
            $broken = [...$broken, ...$check($p->publicPath(), (string) ($p->content['problem']['html'] ?? ''))];
        }
        foreach (Page::query()->published()->get() as $p) {
            $broken = [...$broken, ...$check($p->publicPath(), (string) json_encode($p->sections ?? []).(string) $p->getAttribute('body'))];
        }

        return $broken;
    }

    /** Loops and chains among active redirects (the validator prevents them; this re-checks). @return list<string> */
    public function redirectProblems(): array
    {
        $map = [];
        foreach (app(PublicRoutes::class)->manifest()['redirects'] as $r) {
            if ($r['status'] !== 410) {
                $map[$r['from']] = $r['to'];
            }
        }
        $out = [];
        foreach ($map as $from => $to) {
            if (isset($map[$to])) {
                $out[] = "{$from} → {$to} redirects again (chain)".($map[$to] === $from ? ' and loops back' : '');
            }
        }

        return $out;
    }

    /** @return array{severity:string,type:string,message:string,url:?string} */
    private function issue(string $severity, string $type, string $message, ?string $url): array
    {
        return compact('severity', 'type', 'message', 'url');
    }
}
