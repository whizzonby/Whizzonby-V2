<?php

namespace App\Filament\Resources\Marketing\LandingPages;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\Enums\LandingPageStatus;
use App\Modules\Marketing\MarketingWorkflow;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\PublicPortfolio;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Marketing → Landing pages (spec §19–§20). Structured sections only, explicit indexability, and
 * approval before publication. Editing a published page takes it offline until re-approved.
 */
class LandingPageResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = LandingPage::class;

    protected static ?string $slug = 'marketing/landing-pages';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWindow;

    protected static ?string $recordTitleAttribute = 'title';

    protected static function viewPermission(): Permission
    {
        return Permission::CampaignsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::LandingPagesManage;
    }

    public static function form(Schema $schema): Schema
    {
        $pairs = fn (string $name, string $a, string $b, string $label) => Repeater::make($name)->label($label)->columns(2)->defaultItems(0)->schema([
            TextInput::make($a)->required()->maxLength(160), Textarea::make($b)->rows(2)->maxLength(600),
        ]);

        return $schema->columns(1)->components([
            Section::make()->visibleOn('edit')->columns(3)->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn (LandingPageStatus $state) => $state->label())->color(fn (LandingPageStatus $state) => $state->color()),
                TextEntry::make('url')->label('Address')->state(fn (?LandingPage $record) => $record?->publicPath()),
                TextEntry::make('indexable')->label('Search engines')->formatStateUsing(fn ($state) => $state ? 'May index' : 'noindex'),
            ]),
            Section::make()->schema([
                Callout::make('One page per real audience')->warning()
                    ->description('Write for a specific audience and offer. Don\'t create near-identical pages for keyword or location variations (doorway pages). Experience can cite only approved case studies.'),
            ]),
            Tabs::make()->tabs([
                Tab::make('Page')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                    TextInput::make('slug')->maxLength(120)->helperText('Address: /campaigns/{slug}'),
                    Select::make('marketing_campaign_id')->label('Campaign')->native(false)->options(fn () => Campaign::query()->latest()->pluck('name', 'id')),
                    TextInput::make('audience_label')->label('Audience')->maxLength(160),
                    Toggle::make('indexable')->label('Allow search engines to index this page')->helperText('Off by default. Campaign pages are usually for links you share.'),
                    Select::make('service_id')->label('Main service')->native(false)->options(fn () => Service::query()->published()->pluck('title', 'id')),
                    Select::make('industry_id')->label('Main industry')->native(false)->options(fn () => Industry::query()->published()->pluck('title', 'id')),
                    MarketingUi::mediaSelect('hero_media_id', 'Hero image'),
                ]),
                Tab::make('Sections')->schema([
                    Section::make('Hero')->columns(2)->schema([
                        TextInput::make('content.hero.eyebrow')->label('Eyebrow')->maxLength(80),
                        TextInput::make('content.hero.headline')->label('Headline')->required()->maxLength(160),
                        Textarea::make('content.hero.intro')->label('Introduction')->required()->rows(2)->maxLength(600)->columnSpanFull(),
                    ]),
                    Section::make('The audience\'s problem')->schema([
                        TextInput::make('content.problem.heading')->label('Heading')->maxLength(160),
                        RichEditor::make('content.problem.html')->label('Text')->toolbarButtons([['bold', 'italic', 'link']]),
                    ]),
                    Section::make('Relevant capabilities')->schema([
                        TextInput::make('content.capabilities.heading')->label('Heading')->maxLength(160),
                        $pairs('content.capabilities.items', 'title', 'text', 'Capabilities'),
                    ]),
                    Section::make('Engagement approach')->schema([
                        TextInput::make('content.approach.heading')->label('Heading')->maxLength(160),
                        $pairs('content.approach.steps', 'title', 'text', 'Steps'),
                    ]),
                    Section::make('Approved experience')->schema([
                        TextInput::make('content.experience.heading')->label('Heading')->maxLength(160),
                        Select::make('content.experience.case_study_slugs')->label('Case studies')->multiple()
                            ->options(fn () => collect(app(PublicPortfolio::class)->snapshot()['case_studies'])->mapWithKeys(fn ($c, $slug) => [$slug => $c['title']])->all())
                            ->helperText('Only approved, published case studies are offered.'),
                    ]),
                    Section::make('Frequently asked questions')->schema([$pairs('content.faqs', 'question', 'answer', 'Questions')]),
                    Section::make('Enquiry call to action')->columns(2)->schema([
                        TextInput::make('content.cta.heading')->label('Heading')->maxLength(160),
                        TextInput::make('content.cta.label')->label('Button label')->maxLength(40),
                        Textarea::make('content.cta.text')->label('Text')->rows(2)->maxLength(400)->columnSpanFull(),
                    ]),
                ]),
                Tab::make('SEO and sharing')->schema([
                    Section::make()->relationship('seo')->columns(2)->schema([
                        TextInput::make('meta_title')->maxLength(70),
                        TextInput::make('og_title')->label('Social title')->maxLength(95),
                        Textarea::make('meta_description')->maxLength(170)->rows(2)->columnSpanFull(),
                        MarketingUi::mediaSelect('og_image_id', 'Social image (1200 × 630)'),
                        Textarea::make('og_description')->label('Social description')->maxLength(200)->rows(2),
                    ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')->columns([
            TextColumn::make('title')->weight('medium')->searchable()->description(fn (LandingPage $r) => $r->publicPath()),
            TextColumn::make('campaign.name')->label('Campaign')->placeholder('—'),
            TextColumn::make('status')->badge()->formatStateUsing(fn (LandingPageStatus $state) => $state->label())->color(fn (LandingPageStatus $state) => $state->color()),
            IconColumn::make('indexable')->label('Indexable')->boolean(),
            TextColumn::make('updated_at')->label('Updated')->since(),
        ])->recordActions([EditAction::make()])
            ->emptyStateHeading('No landing pages')->emptyStateDescription('Landing pages are public only after approval and publication.');
    }

    /** @return list<Action> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(MarketingWorkflow::class);
        $step = fn (string $name, string $label, string $method, array $from, Permission $p, string $color = 'gray') => Action::make($name)->label($label)->color($color)
            ->authorize(fn () => MarketingUi::can($p))->visible(fn (LandingPage $record) => in_array($record->status, $from, true))->requiresConfirmation()
            ->action(fn (LandingPage $record, $livewire) => MarketingUi::run(fn () => $wf()->{$method}($record, MarketingUi::user()), $label.': done', $livewire));

        return [
            $step('submit', 'Submit for approval', 'submitPage', [LandingPageStatus::Draft], Permission::LandingPagesManage, 'primary'),
            $step('approve', 'Approve', 'approvePage', [LandingPageStatus::InReview], Permission::CampaignsApprove, 'success'),
            $step('return', 'Return to draft', 'returnPage', [LandingPageStatus::InReview], Permission::CampaignsApprove, 'danger'),
            $step('publish', 'Publish', 'publishPage', [LandingPageStatus::Approved], Permission::CampaignsApprove, 'success'),
            $step('archive', 'Archive (take offline)', 'archivePage', [LandingPageStatus::Draft, LandingPageStatus::InReview, LandingPageStatus::Approved, LandingPageStatus::Published], Permission::CampaignsApprove),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLandingPages::route('/'),
            'create' => Pages\CreateLandingPage::route('/create'),
            'edit' => Pages\EditLandingPage::route('/{record}/edit'),
        ];
    }
}
