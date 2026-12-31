<?php

use App\Modules\Content\MediaUploader;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Identity\Role;
use App\Modules\Insights\Models\Article;
use App\Modules\Procurement\Enums\StatementStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\ContentSeeder;
use Database\Seeders\InsightsEditorialSeeder;
use Database\Seeders\NavigationMenusSeeder;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Support\Facades\Storage;

/* The production launch: a fresh database reaches the approved launch state in one idempotent run. */

beforeEach(function () {
    Storage::fake(MediaUploader::DISK);
    Storage::fake('procurement_documents');
    foreach ([NavigationMenusSeeder::class, ContentSeeder::class, PortfolioSeeder::class, InsightsEditorialSeeder::class] as $seeder) {
        $this->seed($seeder);
    }
});

it('refuses to run without a super administrator', function () {
    $this->artisan('whizzonby:launch-content --admin=nobody@example.test')->assertFailed();
});

it('publishes the approved launch content on a fresh database, and a second run changes nothing', function () {
    admin(Role::SuperAdministrator, ['email' => 'owner@example.test']);
    $this->artisan('whizzonby:launch-content --admin=owner@example.test')->assertSuccessful();

    expect(SiteSetting::query()->where(['group' => 'legal', 'key' => 'legal_name'])->first()->isPublished())->toBeTrue()
        ->and(SiteSetting::query()->where(['group' => 'contact', 'key' => 'general_email'])->value('value'))->toBe('hello@whizzonby.com');

    $live = Article::query()->live()->get();
    expect($live)->toHaveCount(12)->and($live->whereNull('featured_media_id'))->toHaveCount(0);
    $this->getJson('/api/v1/insights?per_page=12')->assertOk()->assertJsonCount(12, 'data');

    expect($this->getJson('/api/v1/procurement/documents')->json('data'))->toHaveCount(15)
        ->and(CapabilityStatement::query()->where('status', StatementStatus::Published)->count())->toBe(2)
        ->and(NavigationItem::query()->where('url', '/insights')->where('is_visible', true)->count())->toBe(2);

    $versions = DB::table('article_versions')->count();
    $this->artisan('whizzonby:launch-content --admin=owner@example.test')->assertSuccessful();
    expect(DB::table('article_versions')->count())->toBe($versions)
        ->and($this->getJson('/api/v1/procurement/documents')->json('data'))->toHaveCount(15);
});
