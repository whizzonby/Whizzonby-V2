<?php

use App\Modules\Content\Routes\PublicRoutes;
use App\Modules\Seo\Models\Redirect;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SeoLegacyRedirectSeeder;
use Illuminate\Validation\ValidationException;

/*
| Sprint 6 §42 (ADR-048): managed redirects are internal-only, loop-free, chain-free, never
| shadow live pages, and reach the route manifest only when active.
*/

beforeEach(function () {
    $this->seed(ContentSeeder::class);
    $this->actingAs(admin());
});

function seoRedirect(array $attributes): Redirect
{
    $r = new Redirect;
    $r->fill($attributes + ['status_code' => 301, 'reason' => 'Test', 'is_active' => true]);
    $r->save();

    return $r;
}

it('accepts an internal redirect to a published page and publishes it in the manifest', function () {
    seoRedirect(['source_path' => '/Old-Cloud-Page/', 'destination' => '/services/cloud-devops']);
    expect(collect(app(PublicRoutes::class)->manifest()['redirects'])->firstWhere('from', '/old-cloud-page'))
        ->toMatchArray(['to' => '/services/cloud-devops', 'status' => 301]);
});

it('blocks open redirects in every disguise', function (string $destination) {
    expect(fn () => seoRedirect(['source_path' => '/promo', 'destination' => $destination]))->toThrow(ValidationException::class);
})->with(['https://evil.example', '//evil.example', '/\evil.example', 'javascript:alert(1)', '/%0d%0aLocation:evil', ' https://evil.example', '/path with space']);

it('rejects loops, chains, self-redirects and redirects that would hide a live page', function () {
    seoRedirect(['source_path' => '/a', 'destination' => '/services/cloud-devops']);
    expect(fn () => seoRedirect(['source_path' => '/b', 'destination' => '/a']))->toThrow(ValidationException::class) // chain
        ->and(fn () => seoRedirect(['source_path' => '/services/cloud-devops', 'destination' => '/services']))->toThrow(ValidationException::class) // live page
        ->and(fn () => seoRedirect(['source_path' => '/contact', 'destination' => '/services']))->toThrow(ValidationException::class) // coded route
        ->and(fn () => seoRedirect(['source_path' => '/c', 'destination' => '/c']))->toThrow(ValidationException::class)
        ->and(fn () => seoRedirect(['source_path' => '/d', 'destination' => '/services/not-published']))->toThrow(ValidationException::class);
    // A new redirect into a source that is already redirected would form a chain from the other side.
    seoRedirect(['source_path' => '/e', 'destination' => '/services/cybersecurity']);
    expect(fn () => seoRedirect(['source_path' => '/services/old', 'destination' => '/services/cybersecurity', 'is_active' => true]))->not->toThrow(ValidationException::class);
});

it('supports 410 Gone without a destination', function () {
    seoRedirect(['source_path' => '/retired-portal', 'destination' => '/ignored', 'status_code' => 410]);
    expect(collect(app(PublicRoutes::class)->manifest()['redirects'])->firstWhere('from', '/retired-portal')['status'])->toBe(410)
        ->and(Redirect::query()->where('source_path', '/retired-portal')->value('destination'))->toBeNull();
});

it('imports the legacy map inactive: nothing reaches the manifest until verified', function () {
    $this->seed(SeoLegacyRedirectSeeder::class);
    $this->seed(SeoLegacyRedirectSeeder::class); // idempotent
    expect(Redirect::query()->where('origin', 'legacy')->count())->toBe(13)
        ->and(Redirect::query()->active()->count())->toBe(0)
        ->and(app(PublicRoutes::class)->manifest()['redirects'])->toBe([]);
});

it('never activates a legacy redirect whose destination is not live', function () {
    $this->seed(SeoLegacyRedirectSeeder::class);
    $r = Redirect::query()->where('source_path', '/privacy-policy')->firstOrFail();
    $r->is_active = true;
    expect(fn () => $r->save())->toThrow(ValidationException::class);
});
