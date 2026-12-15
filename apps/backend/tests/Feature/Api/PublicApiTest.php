<?php

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\Models\SocialLink;
use App\Modules\Settings\PublicSettings;

describe('GET /api/v1/health', function () {
    it('returns only an overall status and a request id', function () {
        $res = $this->getJson('/api/v1/health')->assertOk();

        expect($res->json('data'))->toBe(['status' => 'ok'])
            ->and(array_keys($res->json()))->toBe(['data', 'meta'])
            ->and($res->json('meta.request_id'))->toBeString()
            ->and($res->headers->get('X-Request-Id'))->toBe($res->json('meta.request_id'));

        $body = strtolower($res->getContent());
        foreach (['version', 'pgsql', 'postgres', 'redis', 'host', 'password', 'php', 'laravel'] as $needle) {
            expect($body)->not->toContain($needle);
        }
    });

    it('sends security headers', function () {
        $this->getJson('/api/v1/health')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('X-Powered-By');
    });

    it('propagates a safe incoming request id and replaces an unsafe one', function () {
        $this->getJson('/api/v1/health', ['X-Request-Id' => 'next-req-12345678'])->assertHeader('X-Request-Id', 'next-req-12345678');
        $res = $this->getJson('/api/v1/health', ['X-Request-Id' => '<script>alert(1)</script>']);
        expect($res->headers->get('X-Request-Id'))->not->toContain('<');
    });
});

describe('GET /api/v1/site/settings', function () {
    it('exposes nothing when no settings are published', function () {
        $data = $this->getJson('/api/v1/site/settings')->assertOk()->json('data');
        expect($data)->toBe(['branding' => [], 'company' => [], 'contact' => [], 'legal' => [], 'social' => []]);
    });

    it('only exposes settings that are verified AND public', function () {
        SiteSetting::create(['group' => 'legal', 'key' => 'company_number', 'value' => '00000001', 'is_public' => true, 'is_verified' => true]);
        SiteSetting::create(['group' => 'contact', 'key' => 'phone', 'value' => '+44 0000 000000', 'is_public' => true, 'is_verified' => false]);
        SiteSetting::create(['group' => 'contact', 'key' => 'general_email', 'value' => 'verified-but-private@example.test', 'is_public' => false, 'is_verified' => true]);

        $data = $this->getJson('/api/v1/site/settings')->assertOk()->json('data');

        expect($data['legal'])->toBe(['company_number' => '00000001'])
            ->and($data['contact'])->toBe([]);
    });

    it('never exposes internal-only (non-publishable) keys even if flagged public', function () {
        $s = new SiteSetting(['group' => 'system', 'key' => 'enquiry_notification_email', 'value' => 'secret@example.test']);
        $s->is_public = true;
        $s->is_verified = true;
        $s->save();

        expect($s->fresh()->is_public)->toBeFalse();
        // Force the flag directly in the database to simulate tampering.
        SiteSetting::query()->whereKey($s->id)->update(['is_public' => true]);
        PublicSettings::forget();

        $raw = $this->getJson('/api/v1/site/settings')->assertOk()->getContent();
        expect($raw)->not->toContain('secret@example.test')->not->toContain('enquiry_notification_email');
    });

    it('removes verification when a value changes, unpublishing it', function () {
        $s = SiteSetting::create(['group' => 'contact', 'key' => 'phone', 'value' => '+44 1', 'is_public' => true, 'is_verified' => true]);
        expect($this->getJson('/api/v1/site/settings')->json('data.contact.phone'))->toBe('+44 1');

        $s->update(['value' => '+44 2']);

        expect($s->fresh()->is_verified)->toBeFalse()
            ->and($this->getJson('/api/v1/site/settings')->json('data.contact'))->toBe([]);
    });

    it('only exposes published social links', function () {
        SocialLink::create(['platform' => 'linkedin', 'label' => 'LinkedIn', 'url' => 'https://www.linkedin.com/company/example', 'is_published' => true]);
        SocialLink::create(['platform' => 'github', 'label' => 'GitHub', 'url' => 'https://github.com/example', 'is_published' => false]);

        $social = $this->getJson('/api/v1/site/settings')->json('data.social');
        expect($social)->toHaveCount(1)->and($social[0]['platform'])->toBe('linkedin');
    });
});

describe('GET /api/v1/site/navigation', function () {
    it('only returns visible items whose pages are published', function () {
        $menu = NavigationMenu::where('key', 'header')->first();
        $live = Page::factory()->published()->create(['slug' => 'about']);
        $draft = Page::factory()->create(['slug' => 'unfinished']);

        NavigationItem::create(['navigation_menu_id' => $menu->id, 'label' => 'About', 'link_type' => 'page', 'page_id' => $live->id, 'is_visible' => true, 'sort_order' => 1]);
        NavigationItem::create(['navigation_menu_id' => $menu->id, 'label' => 'Unfinished', 'link_type' => 'page', 'page_id' => $draft->id, 'is_visible' => true, 'sort_order' => 2]);
        NavigationItem::create(['navigation_menu_id' => $menu->id, 'label' => 'Hidden', 'link_type' => 'page', 'page_id' => $live->id, 'is_visible' => false, 'sort_order' => 3]);
        NavigationItem::create(['navigation_menu_id' => $menu->id, 'label' => 'Evil', 'link_type' => 'url', 'url' => 'javascript:alert(1)', 'is_visible' => true, 'sort_order' => 4]);

        $header = $this->getJson('/api/v1/site/navigation')->assertOk()->json('data.header');

        expect($header)->toHaveCount(1)
            ->and($header[0])->toMatchArray(['label' => 'About', 'href' => '/about', 'external' => false]);
    });

    it('reflects changes immediately (cache invalidation)', function () {
        $menu = NavigationMenu::where('key', 'footer')->first();
        expect($this->getJson('/api/v1/site/navigation')->json('data.footer'))->toBe([]);

        NavigationItem::create(['navigation_menu_id' => $menu->id, 'label' => 'Docs', 'link_type' => 'url', 'url' => 'https://example.org/docs', 'is_visible' => true]);

        expect($this->getJson('/api/v1/site/navigation')->json('data.footer.0.href'))->toBe('https://example.org/docs');
    });
});

describe('API conventions', function () {
    it('returns a consistent 404 envelope for unknown endpoints', function () {
        $this->getJson('/api/v1/does-not-exist')->assertNotFound()
            ->assertJsonPath('error.code', 'not_found')
            ->assertJsonStructure(['error' => ['code', 'message'], 'meta' => ['request_id']]);
    });

    it('returns 405 for unsupported methods', function () {
        $this->postJson('/api/v1/health')->assertStatus(405)->assertJsonPath('error.code', 'method_not_allowed');
    });

    it('rate limits the public API', function () {
        config(['whizzonby.rate_limits.public_api_per_minute' => 3]);
        foreach (range(1, 3) as $_) {
            $this->getJson('/api/v1/health')->assertOk();
        }
        $this->getJson('/api/v1/health')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
    });
});
