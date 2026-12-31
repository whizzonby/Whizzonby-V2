<?php

namespace App\Filament\Pages\Seo;

use App\Filament\Marketing\MarketingUi;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Permission;
use App\Modules\Seo\Models\SocialImage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * SEO → Social images (spec §45). A default sharing image per page type, chosen from approved
 * public media. A record's own image wins; with neither, the site's generated template is used.
 */
class SocialImages extends Page
{
    protected string $view = 'filament.pages.seo.social-images';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::SEO;

    protected static ?int $navigationSort = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $slug = 'seo/social-images';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::SeoManage);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $set = SocialImage::query()->with('media')->get()->keyBy('page_type');

        return ['types' => SocialImage::TYPES, 'set' => $set];
    }

    public function chooseAction(): Action
    {
        return Action::make('choose')->label('Choose image')->link()
            ->authorize(fn () => MarketingUi::can(Permission::SeoManage))
            ->fillForm(fn (array $arguments) => ['media_asset_id' => SocialImage::query()->where('page_type', $arguments['type'] ?? '')->value('media_asset_id')])
            ->schema([MarketingUi::mediaSelect('media_asset_id', 'Image (1200 × 630 recommended)')->helperText('Empty uses the generated template.')])
            ->action(function (array $data, array $arguments) {
                $type = $arguments['type'] ?? '';
                abort_unless(array_key_exists($type, SocialImage::TYPES), 404);
                SocialImage::query()->updateOrCreate(['page_type' => $type], ['media_asset_id' => $data['media_asset_id'] ?: null]);
                app(AuditLogger::class)->record('seo.social_image_updated', null, "Default sharing image set for {$type}");
                Notification::make()->title('Sharing image saved')->success()->send();
            });
    }
}
