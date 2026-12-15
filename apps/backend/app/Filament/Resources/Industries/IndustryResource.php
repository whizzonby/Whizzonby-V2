<?php

namespace App\Filament\Resources\Industries;

use App\Filament\Resources\Services\ServiceResource;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\Industry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Website Management → Industries (spec §30). Capability-oriented copy: how Whizzonby can help
 * organisations in a sector, never claims of past sector engagements. Related projects are
 * added automatically from published projects tagged with the industry.
 */
class IndustryResource extends Resource
{
    protected static ?string $model = Industry::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function canPublish(): bool
    {
        return (bool) auth()->user()?->can(Permission::IndustriesManage->value);
    }

    public static function form(Schema $schema): Schema
    {
        $titled = fn (string $name, string $label, int $max) => Repeater::make($name)->label($label)->schema([
            TextInput::make('title')->required()->maxLength(120),
            Textarea::make('text')->maxLength(500)->rows(2),
        ])->maxItems($max)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null)->defaultItems(0);

        return $schema->columns(1)->components([
            Section::make()->schema([
                Callout::make('Capabilities, not claimed experience')
                    ->description('Use language such as "we can help organisations explore", "our capabilities are relevant to", "potential solutions include". Do not claim contracts, framework membership, certifications (e.g. PCI DSS, NHS, HIPAA), licences or past sector engagements unless verified.')
                    ->warning(),
            ]),
            Tabs::make()->tabs([
                Tab::make('Overview')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(120),
                    TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->disabled(fn (?Industry $record) => $record && in_array($record->slug, Industry::APPROVED_SLUGS, true))
                        ->helperText('Page address: /industries/{slug}. The seven sector slugs are fixed.'),
                    TextInput::make('eyebrow')->maxLength(80),
                    TextInput::make('display_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
                    Select::make('status')->options([Industry::STATUS_DRAFT => 'Draft', Industry::STATUS_PUBLISHED => 'Published'])
                        ->default(Industry::STATUS_DRAFT)->required()->native(false)->disabled(fn () => ! static::canPublish()),
                    Select::make('featured_image_id')->label('Hero image')->options(fn () => ServiceResource::imageOptions())->searchable()->nullable()
                        ->helperText('A public, licensed photograph. Never imply it shows a client.'),
                    TextInput::make('headline')->maxLength(200)->columnSpanFull(),
                    Textarea::make('summary')->required()->maxLength(400)->rows(2)->columnSpanFull(),
                    RichEditor::make('introduction')->columnSpanFull()
                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList'], ['undo', 'redo']]),
                ]),
                Tab::make('Challenges & solutions')->schema([
                    Repeater::make('challenges')->label('Common organisational challenges')->simple(TextInput::make('value')->required()->maxLength(240))
                        ->maxItems(8)->reorderable()->defaultItems(0),
                    $titled('opportunities', 'Technology opportunities', 8),
                    $titled('solutions', 'Potential solutions', 10),
                    $titled('considerations', 'Security and data protection considerations', 6),
                    RichEditor::make('delivery_note')->label('Delivery approach')
                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList'], ['undo', 'redo']]),
                ]),
                Tab::make('Services, FAQs & CTA')->columns(2)->schema([
                    Select::make('services')->relationship('services', 'title')->multiple()->preload()->maxItems(5)->columnSpanFull(),
                    Repeater::make('faqs')->label('Frequently asked questions')->schema([
                        TextInput::make('question')->required()->maxLength(200),
                        Textarea::make('answer')->required()->maxLength(1500)->rows(3),
                    ])->maxItems(8)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['question'] ?? null)->defaultItems(0)->columnSpanFull(),
                    TextInput::make('cta_heading')->maxLength(160),
                    Textarea::make('cta_text')->maxLength(400)->rows(2),
                ]),
                Tab::make('Search engines')->schema([
                    Section::make()->relationship('seo')->schema([
                        TextInput::make('meta_title')->maxLength(70),
                        Textarea::make('meta_description')->rows(2)->maxLength(170),
                    ]),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('display_order')->defaultSort('display_order')
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->description(fn (Industry $r) => '/industries/'.$r->slug),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === Industry::STATUS_PUBLISHED ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('togglePublish')
                    ->label(fn (Industry $record) => $record->status === Industry::STATUS_PUBLISHED ? 'Unpublish' : 'Publish')
                    ->requiresConfirmation()->visible(fn () => static::canPublish())
                    ->action(function (Industry $record) {
                        $record->status = $record->status === Industry::STATUS_PUBLISHED ? Industry::STATUS_DRAFT : Industry::STATUS_PUBLISHED;
                        $record->save();
                        Notification::make()->title($record->status === Industry::STATUS_PUBLISHED ? 'Industry page published' : 'Industry page unpublished')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No industry pages yet')
            ->emptyStateDescription('Run the content seeder to load the seven sector pages.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIndustries::route('/'),
            'create' => Pages\CreateIndustry::route('/create'),
            'edit' => Pages\EditIndustry::route('/{record}/edit'),
        ];
    }
}
