<?php

namespace App\Filament\Widgets;

use App\Modules\Content\Models\Page;
use App\Modules\Identity\Models\User;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\SettingsRegistry;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Counts taken straight from the platform database: the setup state of the platform itself,
 * not business performance.
 */
class PlatformStatusWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Platform set-up';

    protected function getStats(): array
    {
        $admins = User::query()->active()->count();
        $withMfa = User::query()->active()->whereNotNull('app_authentication_secret')->count();

        $publishable = collect(SettingsRegistry::definitions())->where('publishable', true)->count();
        $published = SiteSetting::query()->publiclyVisible()->get()->filter->isPublished()->count();

        $pagesPublished = Page::query()->published()->count();
        $pagesDraft = Page::query()->where('status', Page::STATUS_DRAFT)->count();

        return [
            Stat::make('Active administrators', $admins)
                ->description("{$withMfa} of {$admins} have MFA enabled")
                ->color($withMfa === $admins ? 'success' : 'warning'),
            Stat::make('Verified public company information', "{$published} / {$publishable}")
                ->description($published === 0 ? 'Nothing published yet: verify details in Settings' : 'Fields verified and published'),
            Stat::make('Pages', $pagesPublished.' published')
                ->description("{$pagesDraft} in draft"),
        ];
    }
}
