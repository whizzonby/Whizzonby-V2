<?php

namespace App\Modules\Content\Routes;

use App\Modules\Content\PublicContent;
use Illuminate\Support\Facades\Cache;

/**
 * The public route manifest (Sprint 6 §3.2, ADR-046).
 *
 * The Next.js Proxy reads it (cached in memory) to answer, before rendering starts, whether a
 * dynamic path exists (else a real 404) or redirects (a real 301/302/307/308). Modules register
 * providers, so Content does not depend on Portfolio, Insights, Marketing or SEO. Cached under
 * the shared content version, which every publication change bumps.
 */
class PublicRoutes
{
    /** @var list<class-string<PublicRouteProvider>> */
    private static array $providers = [];

    /** @param class-string<PublicRouteProvider> $provider */
    public static function register(string $provider): void
    {
        if (! in_array($provider, self::$providers, true)) {
            self::$providers[] = $provider;
        }
    }

    /** @return array{version:int, paths:list<string>, redirects:list<array{from:string,to:string,status:int}>} */
    public function manifest(): array
    {
        return Cache::remember(PublicContent::versionedKey('route-manifest'), now()->addMinutes(10), function () {
            $paths = [];
            $redirects = [];
            foreach (self::$providers as $class) {
                $provider = app($class);
                foreach ($provider->paths() as $p) {
                    $paths[$this->normalise($p)] = true;
                }
                foreach ($provider->redirects() as $r) {
                    $from = $this->normalise($r['from']);
                    // A managed redirect never shadows a published page, and the first registration wins.
                    if (! isset($paths[$from]) && ! isset($redirects[$from])) {
                        $redirects[$from] = ['from' => $from, 'to' => $r['to'], 'status' => $r['status']];
                    }
                }
            }
            foreach (array_keys($redirects) as $from) {
                if (isset($paths[$from])) {
                    unset($redirects[$from]);
                }
            }
            $paths = array_keys($paths);
            sort($paths);

            return ['version' => (int) Cache::get('public-content:version', 1), 'paths' => $paths, 'redirects' => array_values($redirects)];
        });
    }

    public function normalise(string $path): string
    {
        $path = '/'.trim(strtolower($path), '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
