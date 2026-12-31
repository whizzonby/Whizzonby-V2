<?php

namespace App\Filament\Resources\Insights\Articles;

use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Insights\ArticleBody;
use App\Modules\Insights\ArticleReferences;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Enums\ArticleType;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;
use App\Modules\Portfolio\Models\PreviewToken;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/**
 * Insights → Articles (spec §10–§12). Editors work on the article; readers see only its live
 * version. Every workflow step is a header action with the permission it needs.
 */
class ArticleResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Article::class;

    protected static ?string $slug = 'insights/articles';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::INSIGHTS;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $recordTitleAttribute = 'title';

    protected static function viewPermission(): Permission
    {
        return Permission::InsightsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::InsightsEdit;
    }

    public static function canCreate(): bool
    {
        return MarketingUi::can(Permission::InsightsCreate);
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Article::query()->where('status', ArticleStatus::InReview)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        $inline = ['bold', 'italic', 'link', 'code'];

        return $schema->columns(1)->components([
            Section::make()->visibleOn('edit')->columns(4)->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn (ArticleStatus $state) => $state->label())->color(fn (ArticleStatus $state) => $state->color()),
                TextEntry::make('live')->label('On the website')->state(fn (?Article $record) => $record?->isLive() ? 'Live: '.$record->publicPath() : 'Not public')
                    ->color(fn (?Article $record) => $record?->isLive() ? 'success' : 'gray'),
                TextEntry::make('scheduled_for')->label('Scheduled for')->dateTime('j M Y, H:i', 'Europe/London')->placeholder('—'),
                TextEntry::make('reading')->label('Reading time')->state(fn (?Article $record) => $record ? ArticleBody::readingMinutes($record->body ?? []).' min' : null),
            ]),
            Section::make()->visibleOn('edit')->schema([
                Callout::make('Readers see the approved version')->info()
                    ->description('Edits after approval send the article back to Draft. A published article stays online in its approved form until a new version is approved and published.'),
            ]),
            Tabs::make()->tabs([
                Tab::make('Article')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                    TextInput::make('slug')->maxLength(160)->helperText('Address: /insights/{slug}. Leave empty to generate from the title.'),
                    Select::make('article_type')->options(ArticleType::options())->required()->native(false),
                    TextInput::make('subtitle')->maxLength(300)->columnSpanFull(),
                    Textarea::make('summary')->required()->rows(3)->maxLength(600)->columnSpanFull()->helperText('Shown in lists, search results and social previews.'),
                    Select::make('primary_topic_id')->label('Primary topic')->required()->native(false)
                        ->options(fn () => Topic::query()->where('is_active', true)->orderBy('display_order')->pluck('title', 'id')),
                    Select::make('topics')->label('Secondary topics')->relationship('topics', 'title')->multiple()->preload(),
                    Select::make('author_id')->label('Author')->required()->native(false)
                        ->options(fn () => Author::query()->orderBy('display_name')->get()->mapWithKeys(fn (Author $a) => [$a->id => $a->display_name.($a->isVisible() ? '' : ' (not verified yet)')]))
                        ->helperText('Only verified, public authors can be published.'),
                    MarketingUi::mediaSelect('featured_media_id', 'Featured image'),
                    TextInput::make('image_caption')->maxLength(300)->columnSpanFull(),
                    TagsInput::make('tags')->columnSpanFull()->helperText('Optional labels for editors. No tag pages are generated.'),
                ]),
                Tab::make('Content')->schema([
                    Builder::make('body')->hiddenLabel()->blockNumbers(false)->collapsible()->cloneable()->reorderableWithButtons()
                        ->addActionLabel('Add block')->blocks([
                            Block::make('heading')->icon(Heroicon::OutlinedHashtag)->schema([
                                TextInput::make('text')->required()->maxLength(200),
                                Select::make('level')->options([2 => 'Section (H2)', 3 => 'Subsection (H3)'])->default(2)->native(false),
                            ])->columns(2),
                            Block::make('paragraph')->icon(Heroicon::OutlinedBars3BottomLeft)->schema([
                                RichEditor::make('html')->hiddenLabel()->required()->toolbarButtons([$inline]),
                            ]),
                            Block::make('list')->icon(Heroicon::OutlinedListBullet)->schema([
                                Toggle::make('ordered')->label('Numbered list'),
                                Textarea::make('items_text')->label('Items (one per line)')->required()->rows(5),
                            ]),
                            Block::make('table')->icon(Heroicon::OutlinedTableCells)->schema([
                                TextInput::make('caption')->maxLength(300),
                                TagsInput::make('header')->label('Column headings')->required(),
                                Repeater::make('rows')->schema([TagsInput::make('cells')->hiddenLabel()->required()])->minItems(1)->defaultItems(1),
                            ]),
                            Block::make('code')->icon(Heroicon::OutlinedCodeBracket)->schema([
                                TextInput::make('language')->maxLength(24)->placeholder('bash, php, typescript, yaml…'),
                                Textarea::make('code')->required()->rows(8)->extraInputAttributes(['class' => 'font-mono']),
                            ]),
                            Block::make('quote')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->schema([
                                Textarea::make('text')->required()->rows(3),
                                TextInput::make('source')->maxLength(200)->helperText('Who said or wrote it. Never invent quotations.'),
                            ]),
                            Block::make('image')->icon(Heroicon::OutlinedPhoto)->schema([
                                MarketingUi::mediaSelect('media_id', 'Image')->required(),
                                TextInput::make('alt')->label('Alternative text')->required()->maxLength(300),
                                TextInput::make('caption')->maxLength(300),
                                Toggle::make('diagram')->label('This is a technical diagram'),
                            ]),
                            Block::make('callout')->icon(Heroicon::OutlinedInformationCircle)->schema([
                                Select::make('variant')->options(['note' => 'Note', 'warning' => 'Warning', 'limitation' => 'Limitation / not professional advice'])->default('note')->native(false),
                                TextInput::make('title')->maxLength(120),
                                RichEditor::make('html')->label('Text')->required()->toolbarButtons([$inline]),
                            ]),
                            Block::make('cta')->label('Call to action')->icon(Heroicon::OutlinedCursorArrowRays)->schema([
                                TextInput::make('text')->required()->maxLength(300),
                                TextInput::make('label')->label('Button label')->required()->maxLength(60),
                                TextInput::make('href')->label('Link (a page on this site)')->required()->placeholder('/contact?service=cloud-devops')->maxLength(300),
                            ])->columns(3),
                        ]),
                ]),
                Tab::make('References')->schema([
                    Callout::make('Record the actual source and the date you checked it')->warning()
                        ->description('Unverified references (no access date) are counted on the editorial review screen.'),
                    Repeater::make('references')->hiddenLabel()->columns(2)->defaultItems(0)->addActionLabel('Add reference')->schema([
                        TextInput::make('title')->required()->maxLength(300)->columnSpanFull(),
                        TextInput::make('publisher')->maxLength(160),
                        TextInput::make('url')->url()->rule('starts_with:https://')->maxLength(2048),
                        DatePicker::make('accessed_on')->label('Accessed on')->maxDate(today()),
                        TextInput::make('note')->maxLength(300),
                    ]),
                ]),
                Tab::make('Related')->columns(2)->schema([
                    Select::make('relatedServices')->label('Services')->relationship('relatedServices', 'title')->multiple()->preload()
                        ->helperText('The article appears on these service pages once published.'),
                    Select::make('relatedIndustries')->label('Industries')->relationship('relatedIndustries', 'title')->multiple()->preload(),
                    Select::make('relatedCaseStudies')->label('Case studies')->relationship('relatedCaseStudies', 'title')->multiple()->preload(),
                    Select::make('relatedArticles')->label('Related articles')->relationship('relatedArticles', 'title')->multiple()->preload(),
                ]),
                Tab::make('SEO and sharing')->schema([
                    Section::make()->relationship('seo')->columns(2)->schema([
                        TextInput::make('meta_title')->maxLength(70)->helperText('Defaults to the title.'),
                        TextInput::make('canonical_url')->url()->rule('starts_with:https://')->maxLength(2048)->helperText('Only if this article is republished elsewhere first.'),
                        Textarea::make('meta_description')->maxLength(170)->rows(2)->columnSpanFull()->helperText('Defaults to the summary.'),
                        TextInput::make('og_title')->label('Social title')->maxLength(95),
                        MarketingUi::mediaSelect('og_image_id', 'Social image (1200 × 630)'),
                        Textarea::make('og_description')->label('Social description')->maxLength(200)->rows(2)->columnSpanFull(),
                        Select::make('robots')->options(['' => 'Index (default)', 'noindex, follow' => 'Do not index'])->native(false),
                        DatePicker::make('review_on')->label('Review content by'),
                        Toggle::make('sitemap_include')->label('Include in the sitemap')->default(true),
                    ]),
                ]),
                Tab::make('Editorial')->columns(2)->schema([
                    Select::make('reviewer_id')->label('Reviewer')->native(false)->searchable()
                        ->options(fn () => User::query()->active()->orderBy('name')->get()
                            ->filter(fn ($u) => $u->canDo(Permission::InsightsReview))->pluck('name', 'id')),
                    DatePicker::make('last_reviewed_on')->label('Last technical review'),
                    Toggle::make('is_featured')->label('Feature on the homepage and Insights page'),
                    Textarea::make('editorial_notes')->rows(4)->columnSpanFull()->helperText('Internal only. Never published.'),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['author', 'primaryTopic']))
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->wrap()->description(fn (Article $r) => $r->primaryTopic?->title),
                TextColumn::make('article_type')->label('Type')->formatStateUsing(fn (ArticleType $state) => $state->label())->toggleable(),
                TextColumn::make('author.display_name')->label('Author')->placeholder('—'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (ArticleStatus $state) => $state->label())->color(fn (ArticleStatus $state) => $state->color()),
                IconColumn::make('live')->label('Live')->state(fn (Article $r) => $r->isLive())->boolean(),
                TextColumn::make('refs')->label('Unverified refs')->state(fn (Article $r) => ArticleReferences::unverifiedCount($r->references ?? []))
                    ->color(fn ($state) => $state > 0 ? 'warning' : null)->toggleable(),
                TextColumn::make('published_at')->label('Published')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ArticleStatus::options()),
                SelectFilter::make('primary_topic_id')->label('Topic')->options(fn () => Topic::query()->pluck('title', 'id')),
                SelectFilter::make('article_type')->label('Type')->options(ArticleType::options()),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No articles yet')
            ->emptyStateDescription('Drafts stay private until they are reviewed, approved and published.');
    }

    /** @return list<Action|ActionGroup> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(ArticleWorkflow::class);

        return [
            Action::make('preview')->label('Preview')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn (Article $record) => rtrim((string) config('whizzonby.frontend_url'), '/').'/preview/'.PreviewToken::issue(MarketingUi::user(), $record))
                ->openUrlInNewTab(),
            Action::make('submit')->label('Submit for review')->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize(fn () => MarketingUi::can(Permission::InsightsEdit))
                ->visible(fn (Article $record) => in_array($record->status, [ArticleStatus::Draft, ArticleStatus::Returned], true))
                ->schema([Textarea::make('note')->label('Note for the reviewer')->maxLength(1000)])
                ->action(fn (Article $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->submitForReview($record, MarketingUi::user(), $data['note'] ?? null), 'Submitted for review', $livewire)),
            Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => MarketingUi::can(Permission::InsightsApprove))
                ->visible(fn (Article $record) => $record->status === ArticleStatus::InReview)
                ->modalDescription(fn (Article $record) => 'Approval freezes this content as a new version. '.
                    (($n = ArticleReferences::unverifiedCount($record->references ?? [])) > 0 ? "{$n} reference(s) have no access date. Check them first." : 'All references have access dates.'))
                ->schema([Textarea::make('note')->label('Approval note')->maxLength(1000)])
                ->action(fn (Article $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->approve($record, MarketingUi::user(), $data['note'] ?? null), 'Approved: a new version was created', $livewire)),
            Action::make('return')->label('Return for revision')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                ->authorize(fn () => MarketingUi::can(Permission::InsightsReview))
                ->visible(fn (Article $record) => $record->status === ArticleStatus::InReview)
                ->schema([Textarea::make('note')->label('What needs revising')->required()->maxLength(2000)])
                ->action(fn (Article $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->returnForRevision($record, MarketingUi::user(), $data['note']), 'Returned for revision', $livewire)),
            Action::make('publish')->label('Publish now')->icon(Heroicon::OutlinedGlobeAlt)->color('success')
                ->authorize(fn () => MarketingUi::can(Permission::InsightsPublish))
                ->visible(fn (Article $record) => $record->status === ArticleStatus::Approved)->requiresConfirmation()
                ->modalDescription('The approved version goes live straight away, and the sitemap and pages update immediately.')
                ->action(fn (Article $record, $livewire) => MarketingUi::run(fn () => $wf()->publish($record, MarketingUi::user()), 'Published', $livewire)),
            Action::make('schedule')->label('Schedule')->icon(Heroicon::OutlinedClock)->color('gray')
                ->authorize(fn () => MarketingUi::can(Permission::InsightsPublish))
                ->visible(fn (Article $record) => $record->status === ArticleStatus::Approved)
                ->schema([DateTimePicker::make('at')->label('Publish at (UK time)')->required()->seconds(false)->timezone('Europe/London')->minDate(now())])
                ->action(fn (Article $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->schedule($record, MarketingUi::user(), Carbon::parse((string) $data['at'], 'UTC')), 'Scheduled', $livewire)),
            ActionGroup::make([
                Action::make('unschedule')->label('Cancel schedule')->authorize(fn () => MarketingUi::can(Permission::InsightsPublish))
                    ->visible(fn (Article $record) => $record->status === ArticleStatus::Scheduled)->requiresConfirmation()
                    ->action(fn (Article $record, $livewire) => MarketingUi::run(fn () => $wf()->unschedule($record, MarketingUi::user()), 'Schedule cancelled', $livewire)),
                Action::make('withdraw')->label('Withdraw from the website')->color('danger')->authorize(fn () => MarketingUi::can(Permission::InsightsPublish))
                    ->visible(fn (Article $record) => $record->live_version_id !== null || $record->status === ArticleStatus::Scheduled)
                    ->modalDescription('The article returns a 404 and leaves the sitemap immediately.')
                    ->schema([Textarea::make('reason')->required()->maxLength(500)])
                    ->action(fn (Article $record, array $data, $livewire) => MarketingUi::run(fn () => $wf()->withdraw($record, MarketingUi::user(), $data['reason']), 'Withdrawn', $livewire)),
                Action::make('archive')->label('Archive')->authorize(fn () => MarketingUi::can(Permission::InsightsPublish))
                    ->visible(fn (Article $record) => in_array($record->status, [ArticleStatus::Draft, ArticleStatus::Returned, ArticleStatus::Withdrawn], true) && $record->live_version_id === null)
                    ->requiresConfirmation()->action(fn (Article $record, $livewire) => MarketingUi::run(fn () => $wf()->archive($record, MarketingUi::user()), 'Archived', $livewire)),
                Action::make('restore')->label('Restore to draft')->authorize(fn () => MarketingUi::can(Permission::InsightsEdit))
                    ->visible(fn (Article $record) => in_array($record->status, [ArticleStatus::Archived, ArticleStatus::Withdrawn], true))
                    ->action(fn (Article $record, $livewire) => MarketingUi::run(fn () => $wf()->restore($record, MarketingUi::user()), 'Restored to draft', $livewire)),
            ])->label('More')->button()->color('gray'),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\VersionsRelationManager::class, RelationManagers\EventsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListArticles::route('/'),
            'create' => Pages\CreateArticle::route('/create'),
            'edit' => Pages\EditArticle::route('/{record}/edit'),
        ];
    }

    /** @return array<string,string> */
    public static function serviceOptions(): array
    {
        return Service::query()->published()->pluck('title', 'id')->all();
    }
}
