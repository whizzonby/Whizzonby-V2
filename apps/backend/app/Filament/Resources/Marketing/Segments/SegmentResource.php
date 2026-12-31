<?php

namespace App\Filament\Resources\Marketing\Segments;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Insights\Models\Topic;
use App\Modules\Marketing\Audience;
use App\Modules\Marketing\Models\AudienceSegment;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Marketing → Audience segments (spec §28): transparent rules, no profiling. */
class SegmentResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = AudienceSegment::class;

    protected static ?string $slug = 'marketing/segments';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 60;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static ?string $navigationLabel = 'Audience segments';

    protected static bool $isGloballySearchable = false;

    protected static function viewPermission(): Permission
    {
        return Permission::CampaignsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::EmailCampaignsManage;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Callout::make('Simple, transparent rules')->info()->columnSpanFull()
                    ->description('Only confirmed subscribers are ever included, and suppressed addresses are always excluded. Empty rules mean no restriction. Subscribers who chose no topics receive everything.'),
                TextInput::make('name')->required()->maxLength(160),
                Textarea::make('description')->rows(2)->maxLength(500),
                Select::make('rules.topics')->label('Topic preferences (any of)')->multiple()->options(fn () => Topic::query()->pluck('title', 'slug')),
                Select::make('rules.sources')->label('Subscription source')->multiple()
                    ->options(fn () => NewsletterSubscriber::query()->distinct()->pluck('source', 'source')->all() + ['newsletter_page' => 'newsletter_page', 'article' => 'article', 'footer' => 'footer']),
                Select::make('rules.campaign_ids')->label('Subscribed through campaign')->multiple()->options(fn () => Campaign::query()->pluck('name', 'id')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('medium')->description(fn (AudienceSegment $r) => $r->description),
            TextColumn::make('eligible')->label('Eligible now')->state(fn (AudienceSegment $r) => app(Audience::class)->preview($r->rules)['eligible']),
            TextColumn::make('rules')->label('Rules')->state(fn (AudienceSegment $r) => collect(['topics' => 'topics', 'sources' => 'sources', 'campaign_ids' => 'campaigns'])
                ->filter(fn ($l, $k) => ! empty($r->rules[$k]))->map(fn ($l, $k) => count($r->rules[$k]).' '.$l)->implode(', ') ?: 'All confirmed subscribers'),
        ])->recordActions([EditAction::make()])->emptyStateHeading('No segments');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSegments::route('/'),
            'create' => Pages\CreateSegment::route('/create'),
            'edit' => Pages\EditSegment::route('/{record}/edit'),
        ];
    }
}
