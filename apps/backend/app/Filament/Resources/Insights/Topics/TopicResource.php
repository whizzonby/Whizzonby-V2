<?php

namespace App\Filament\Resources\Insights\Topics;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Insights\Models\Topic;
use App\Modules\Insights\PublicInsights;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Insights → Topics (spec §14). A topic page exists only with live articles; indexable only with enough of them. */
class TopicResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Topic::class;

    protected static ?string $slug = 'insights/topics';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::INSIGHTS;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static bool $isGloballySearchable = false;

    protected static function viewPermission(): Permission
    {
        return Permission::InsightsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::TopicsManage;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(160),
                TextInput::make('slug')->maxLength(120)->helperText('Address: /insights/topics/{slug}'),
                Textarea::make('description')->rows(3)->maxLength(600)->columnSpanFull()->helperText('Shown at the top of the topic page.'),
                TextInput::make('display_order')->numeric()->default(0),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $topics = app(PublicInsights::class)->snapshot()['topics'];
        $min = PublicInsights::indexableTopicMin();

        return $table->defaultSort('display_order')->reorderable('display_order')
            ->columns([
                TextColumn::make('title')->weight('medium')->searchable(),
                TextColumn::make('live')->label('Live articles')->state(fn (Topic $r) => $topics[$r->slug]['article_count'] ?? 0),
                TextColumn::make('page')->label('Public page')->state(fn (Topic $r) => match (true) {
                    ($topics[$r->slug]['article_count'] ?? 0) === 0 => 'No page (no live articles)',
                    ($topics[$r->slug]['article_count'] ?? 0) < $min => 'Page, not indexed (fewer than '.$min.' articles)',
                    default => 'Indexed',
                }),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTopics::route('/'),
            'create' => Pages\CreateTopic::route('/create'),
            'edit' => Pages\EditTopic::route('/{record}/edit'),
        ];
    }
}
