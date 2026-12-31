<?php

use App\Modules\Content\ContentSections;
use App\Modules\Content\HtmlSanitizer;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\Service;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\ContentSeeder;
use Illuminate\Validation\ValidationException;

describe('services API', function () {
    beforeEach(fn () => $this->seed(ContentSeeder::class));

    it('lists the seven published services in display order', function () {
        $data = $this->getJson('/api/v1/services')->assertOk()->json('data');
        expect(array_column($data, 'slug'))->toBe(Service::APPROVED_SLUGS);
    });

    it('returns full service detail with related services', function () {
        $s = $this->getJson('/api/v1/services/cloud-devops')->assertOk()->json('data');
        expect($s['title'])->toBe('Cloud Engineering & DevOps')
            ->and($s['capabilities'])->not->toBeEmpty()
            ->and($s['faqs'])->not->toBeEmpty()
            ->and(array_column($s['related'], 'slug'))->toContain('cybersecurity');
    });

    it('hides unpublished services from the API, related lists and navigation, and shows changes immediately (cache invalidation)', function () {
        expect($this->getJson('/api/v1/services/cybersecurity')->status())->toBe(200);

        Service::where('slug', 'cybersecurity')->firstOrFail()->update(['status' => Service::STATUS_DRAFT]);

        $this->getJson('/api/v1/services/cybersecurity')->assertNotFound();
        expect(array_column($this->getJson('/api/v1/services')->json('data'), 'slug'))->not->toContain('cybersecurity')
            ->and(array_column($this->getJson('/api/v1/services/cloud-devops')->json('data.related'), 'slug'))->not->toContain('cybersecurity');

        $children = collect($this->getJson('/api/v1/site/navigation')->json('data.header'))->firstWhere('label', 'Services')['children'];
        expect(array_column($children, 'href'))->not->toContain('/services/cybersecurity')->toContain('/services/cloud-devops');
    });

    it('blocks deleting a service that navigation links to', function () {
        $s = Service::where('slug', 'cloud-devops')->firstOrFail();
        expect(fn () => $s->delete())->toThrow(ValidationException::class)
            ->and(Service::where('slug', 'cloud-devops')->exists())->toBeTrue();
    });

    it('sanitises service descriptions', function () {
        $s = Service::where('slug', 'ai-data')->firstOrFail();
        $s->update(['description' => '<p>Safe</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>']);
        expect($s->fresh()->description)->toContain('<p>Safe</p>')->not->toContain('script')->not->toContain('javascript:');
    });

    it('rejects malformed slugs', function () {
        $this->getJson('/api/v1/services/..%2F..%2Fetc')->assertNotFound();
        $this->getJson('/api/v1/pages/UPPER')->assertNotFound();
    });
});

describe('CMS pages API', function () {
    it('returns a published page with resolved sections', function () {
        Page::create([
            'title' => 'Working with us', 'slug' => 'working-with-us', 'status' => Page::STATUS_PUBLISHED,
            'sections' => [
                ['type' => 'feature_list', 'data' => ['heading' => 'Why', 'items' => [['title' => 'Clear', 'text' => 'Plain language.']]]],
                ['type' => 'cta', 'data' => ['heading' => 'Talk', 'primary_label' => 'Contact', 'primary_href' => '/contact']],
            ],
        ]);

        $d = $this->getJson('/api/v1/pages/working-with-us')->assertOk()->json('data');
        expect($d['sections'][0]['type'])->toBe('feature_list')->and($d['sections'][1]['data']['primary_href'])->toBe('/contact');
    });

    it('never exposes draft, scheduled or deleted pages', function () {
        Page::create(['title' => 'Draft', 'slug' => 'draft-page', 'status' => Page::STATUS_DRAFT]);
        Page::create(['title' => 'Later', 'slug' => 'later-page', 'status' => Page::STATUS_PUBLISHED, 'published_at' => now()->addDay()]);
        $deleted = Page::create(['title' => 'Gone', 'slug' => 'gone-page', 'status' => Page::STATUS_PUBLISHED]);
        $deleted->delete();

        foreach (['draft-page', 'later-page', 'gone-page'] as $slug) {
            $this->getJson("/api/v1/pages/$slug")->assertNotFound();
        }
        expect(array_column($this->getJson('/api/v1/site/sitemap')->json('data'), 'path'))->not->toContain('/draft-page', '/later-page', '/gone-page');
    });

    it('keeps seeded legal notices private and refuses to publish them without an approved review', function () {
        $this->seed(ContentSeeder::class);
        $this->getJson('/api/v1/pages/privacy')->assertNotFound();

        $privacy = Page::where('slug', 'privacy')->firstOrFail();
        expect(fn () => $privacy->update(['status' => Page::STATUS_PUBLISHED]))->toThrow(ValidationException::class);

        $privacy->update(['legal_review_status' => Page::LEGAL_APPROVED, 'legal_reviewed_by' => 'Test Reviewer', 'legal_reviewed_on' => now()->toDateString()]);
        $privacy->update(['status' => Page::STATUS_PUBLISHED]);
        $this->getJson('/api/v1/pages/privacy')->assertOk();
    });

    it('validates and sanitises content sections', function () {
        $page = Page::create(['title' => 'X', 'slug' => 'x-page', 'sections' => [
            ['type' => 'rich_text', 'data' => ['html' => '<p onclick="steal()">Hi <strong>there</strong></p><iframe src="https://evil.example"></iframe>', 'unexpected' => 'dropped']],
        ]]);
        $section = $page->fresh()->sections[0];
        expect($section['data']['html'])->toBe('<p>Hi <strong>there</strong></p>')->and($section['data'])->not->toHaveKey('unexpected');

        expect(fn () => Page::create(['title' => 'Y', 'slug' => 'y-page', 'sections' => [['type' => 'raw_html', 'data' => ['html' => '<script></script>']]]]))
            ->toThrow(ValidationException::class);
        expect(fn () => Page::create(['title' => 'Z', 'slug' => 'z-page', 'sections' => [['type' => 'cta', 'data' => ['heading' => 'Go', 'primary_label' => 'Go', 'primary_href' => 'javascript:alert(1)']]]]))
            ->toThrow(ValidationException::class);
    });

    it('sanitiser keeps safe links and strips unsafe schemes', function () {
        $clean = app(HtmlSanitizer::class)->clean('<a href="https://example.org">ok</a> <a href="/contact">rel</a> <a href="javascript:x()">bad</a> <a href="data:text/html,x">bad2</a>');
        expect($clean)->toContain('href="https://example.org"')->toContain('href="/contact"')
            ->toContain('rel="noopener noreferrer"')
            ->not->toContain('javascript:')->not->toContain('data:text');
    });

    it('exposes all section types', function () {
        expect(array_keys(ContentSections::TYPES))->toBe(['hero', 'rich_text', 'image_text', 'feature_list', 'service_overview', 'process_steps', 'faq', 'cta']);
    });
});

describe('security.txt contact', function () {
    it('is unavailable until a security contact is verified and public', function () {
        $this->getJson('/api/v1/site/security-contact')->assertNotFound();

        SiteSetting::create(['group' => 'contact', 'key' => 'security_email', 'value' => 'security@example.test', 'is_public' => true, 'is_verified' => false]);
        $this->getJson('/api/v1/site/security-contact')->assertNotFound();

        SiteSetting::where('key', 'security_email')->first()->update(['is_verified' => true]);
        $this->getJson('/api/v1/site/security-contact')->assertOk()->assertJsonPath('data.contact', 'mailto:security@example.test');
    });
});

describe('navigation structure', function () {
    it('publishes only completed sections and marks the contact CTA', function () {
        $this->seed(ContentSeeder::class);
        $header = $this->getJson('/api/v1/site/navigation')->json('data.header');

        // Sprint 3: Industries is live. Our Work is visible in the CMS but dropped publicly
        // while no portfolio content is published.
        // Sprint 4: Procurement is live (its overview, capabilities, tender collaboration and enquiry
        // pages need no owner-verified content).
        expect(array_column($header, 'label'))->toBe(['Services', 'Industries', 'Company', 'Procurement', 'Contact us'])
            ->and(end($header)['style'])->toBe('cta');
        expect(NavigationItem::where('label', 'Our Work')->first()->is_visible)->toBeTrue();
        // Future sections exist but are hidden.
        expect(NavigationItem::where('label', 'Insights')->first()->is_visible)->toBeFalse();
    });

    it('builds the full footer and procurement menu whichever seeder runs first', function () {
        // DatabaseSeeder (run by RefreshDatabase) already ran ProcurementSeeder before any content navigation existed.
        $this->seed(ContentSeeder::class);
        $footer = NavigationMenu::where('key', 'footer')->first()->items();
        expect((clone $footer)->where('label', 'Privacy notice')->exists())->toBeTrue()
            ->and((clone $footer)->where('url', '/procurement')->count())->toBe(1);

        $root = NavigationItem::whereNull('parent_id')->where('url', '/procurement')
            ->whereHas('menu', fn ($q) => $q->where('key', 'header'))->first();
        expect($root->is_visible)->toBeTrue()
            ->and($root->children()->count())->toBe(7);

        // Re-running is harmless.
        $this->seed(ContentSeeder::class);
        expect(NavigationItem::where('url', '/procurement')->count())->toBe(3);
    });

    it('hides footer links to legal pages until they are published', function () {
        $this->seed(ContentSeeder::class);
        $footer = array_column($this->getJson('/api/v1/site/navigation')->json('data.footer'), 'label');
        expect($footer)->not->toContain('Privacy notice');
        expect(NavigationMenu::where('key', 'footer')->first()->items()->where('label', 'Privacy notice')->exists())->toBeTrue();
    });
});
