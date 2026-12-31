<?php

namespace App\Filament\Marketing;

use App\Filament\Crm\CrmUi;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Filament\Forms\Components\Select;
use Livewire\Component;

/** Shared building blocks for the Sprint 6 admin screens (Marketing, Insights, Analytics, SEO). */
final class MarketingUi
{
    public const MARKETING = 'Marketing';

    public const INSIGHTS = 'Insights';

    public const ANALYTICS = 'Analytics';

    public const SEO = 'SEO';

    public static function user(): User
    {
        return CrmUi::user();
    }

    public static function can(Permission $permission): bool
    {
        return CrmUi::can($permission);
    }

    public static function run(callable $callback, string $done, ?Component $livewire = null): bool
    {
        return CrmUi::run($callback, $done, $livewire);
    }

    /** Public images from the media library (private assets are never offered for public pages). */
    public static function mediaSelect(string $name, string $label): Select
    {
        return Select::make($name)->label($label)->native(false)->searchable()->nullable()
            ->options(fn () => MediaAsset::query()->where('visibility', 'public')->where('mime_type', 'like', 'image/%')->latest()->limit(300)
                ->get()->mapWithKeys(fn (MediaAsset $m) => [$m->id => ($m->original_filename ?: 'Image '.$m->id).($m->alt_text ? '' : '  (no alt text)')]))
            ->helperText('Images from the media library marked public. Add alternative text in the library.');
    }
}
