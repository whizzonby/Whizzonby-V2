<?php

namespace App\Filament\Widgets;

use App\Filament\Support\IndicatorStat;
use App\Modules\Content\Models\Page;
use App\Modules\Identity\Models\User;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\SettingsRegistry;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;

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

        $pct = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;

        return [
            IndicatorStat::make('Active administrators', $admins)->icon(Heroicon::OutlinedShieldCheck)
                ->description($withMfa === $admins ? 'Everyone has MFA enabled' : 'Some administrators have no MFA')
                ->descriptionColor($withMfa === $admins ? 'success' : 'warning')->attention($withMfa < $admins)
                ->progress($pct($withMfa, $admins), "{$withMfa} of {$admins} have MFA enabled", $withMfa === $admins ? 'success' : 'warning'),
            IndicatorStat::make('Verified company information', "{$published} / {$publishable}")->icon(Heroicon::OutlinedBuildingOffice2)
                ->description($published === 0 ? 'Nothing published yet: verify details in Settings' : 'Fields verified and published')
                ->progress($pct($published, $publishable), $publishable > 0 ? $pct($published, $publishable).'% of public fields verified' : null, 'primary'),
            IndicatorStat::make('Pages', $pagesPublished.' published')->icon(Heroicon::OutlinedDocumentText)
                ->description("{$pagesDraft} in draft")
                ->progress($pct($pagesPublished, $pagesPublished + $pagesDraft), ($pagesPublished + $pagesDraft) > 0 ? "{$pagesPublished} of ".($pagesPublished + $pagesDraft).' pages live' : null, 'success'),
        ];
    }
}
