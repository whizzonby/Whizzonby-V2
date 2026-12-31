<?php

namespace App\Modules\Seo;

use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Seo\Models\Redirect;
use Illuminate\Validation\ValidationException;

/**
 * Rules for managed redirects (spec §42, ADR-048):
 *  - source and destination are site paths ("/…"), never a scheme, host or protocol-relative URL,
 *    so the redirect manager can't become an open redirect;
 *  - a source can't be a published page or a coded route (that would hide the page);
 *  - no redirect to itself, no loops and no chains (the destination may not itself redirect);
 *  - 410 Gone has no destination; every other status needs one;
 *  - an active redirect's destination must exist (published page or coded route).
 * The full manifest is checked again on every save, so a later change can't create a loop.
 */
class RedirectValidator
{
    public function __construct(private readonly PublicRoutes $routes) {}

    public static function normalise(?string $path): string
    {
        $path = trim((string) $path);
        $path = (string) (parse_url($path, PHP_URL_PATH) ?? '');

        return '/'.trim(strtolower(rawurldecode($path)), '/');
    }

    public function validate(Redirect $r): void
    {
        $errors = [];
        $raw = trim($r->source_path);
        if (! $this->isSitePath($raw)) {
            $errors['source_path'] = 'The source must be a path on this site, starting with a single "/" (for example /old-page).';
        }
        $r->source_path = self::normalise($raw);
        if (! in_array($r->status_code, array_keys(Redirect::STATUSES), true)) {
            $errors['status_code'] = 'Choose a supported status.';
        }
        if (trim((string) $r->reason) === '') {
            $errors['reason'] = 'Record why this redirect exists.';
        }

        if ($r->status_code === 410) {
            $r->destination = null;
        } else {
            $dest = trim((string) $r->destination);
            if ($dest === '' || ! $this->isSitePath($dest)) {
                $errors['destination'] = 'The destination must be a path on this site, starting with a single "/". External addresses are not allowed.';
            } else {
                $r->destination = self::normalise($dest);
                if ($r->destination === $r->source_path) {
                    $errors['destination'] = 'A page can\'t redirect to itself.';
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $manifest = $this->routes->manifest();
        $published = array_flip($manifest['paths']);
        $coded = array_flip(array_map([self::class, 'normalise'], (array) config('whizzonby.seo.coded_paths', [])));
        if (isset($published[$r->source_path]) || isset($coded[$r->source_path])) {
            throw ValidationException::withMessages(['source_path' => 'This address is a live page. Withdraw or rename the page before redirecting its address.']);
        }

        $others = Redirect::query()->active()->whereKeyNot($r->id ?? 0)->pluck('destination', 'source_path')->all();
        if ($r->is_active && $r->destination !== null) {
            if (isset($others[$r->destination])) {
                throw ValidationException::withMessages(['destination' => 'The destination redirects again (to '.($others[$r->destination] ?? 'a removed page').'). Point straight at the final page to avoid a chain or loop.']);
            }
            if (! isset($published[$r->destination]) && ! isset($coded[$r->destination])) {
                throw ValidationException::withMessages(['destination' => 'The destination is not a published page on this site.']);
            }
        }
        // An existing redirect that points at this source would now form a chain.
        if ($r->is_active && in_array($r->source_path, array_values(array_filter($others)), true)) {
            throw ValidationException::withMessages(['source_path' => 'Another redirect points to this address. Update that redirect to the final destination first.']);
        }
    }

    private function isSitePath(string $value): bool
    {
        return $value !== '' && str_starts_with($value, '/') && ! str_starts_with($value, '//') && ! str_contains($value, '\\')
            && ! preg_match('#^/+[a-z][a-z0-9+.-]*:#i', $value) && ! preg_match('/[\x00-\x1F\x7F\s]/', $value);
    }
}
