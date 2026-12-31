<?php

namespace App\Filament\Resources\CaseStudies;

use App\Filament\Forms\PageSectionsField;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\RelationManagers\ApprovalHistoryRelationManager;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\PublicationStatus;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Portfolio → Case Studies (spec §28): how a project was engineered. Facts (classification,
 * role, technologies, status, images, diagrams) come from the project and are not repeated.
 */
class CaseStudyResource extends Resource
{
    protected static ?string $model = CaseStudy::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'case study';

    public static function form(Schema $schema): Schema
    {
        $rich = fn (string $name, string $label) => RichEditor::make($name)->label($label)->columnSpanFull()
            ->toolbarButtons([['bold', 'italic', 'link'], ['h3'], ['bulletList', 'orderedList', 'blockquote'], ['undo', 'redo']]);
        $rows = fn (string $name, string $label, string $a, string $b, int $max) => Repeater::make($name)->label($label)->schema([
            TextInput::make($a)->required()->maxLength(120),
            Textarea::make($b)->required()->maxLength(1200)->rows(3),
        ])->maxItems($max)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state[$a] ?? null)->defaultItems(0)->columnSpanFull();

        return $schema->columns(1)->components([
            Section::make('Workflow')->columns(4)->visibleOn('edit')->schema(ProjectResource::statusEntries()),
            Section::make()->schema([
                Callout::make('Describe what was built, not what was hoped for')
                    ->description('Separate objectives from achieved outcomes. Only describe measures that were actually implemented, or label them as proposed. No invented figures: use qualitative outcomes unless numbers are evidenced. Do not present internal products as client success stories.')
                    ->warning(),
            ]),
            Tabs::make()->tabs([
                Tab::make('Story')->columns(2)->schema([
                    Select::make('project_id')->label('Project')->relationship('project', 'title')->required()->searchable()->preload()
                        ->unique(ignoreRecord: true)->helperText('One case study per project. It becomes the canonical page for the project.'),
                    TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->helperText('Page address: /case-studies/{slug}.'),
                    TextInput::make('title')->required()->maxLength(160)->columnSpanFull(),
                    Textarea::make('summary')->maxLength(400)->rows(2)->columnSpanFull(),
                    $rich('overview', 'Project overview'),
                    $rich('challenge', 'The challenge'),
                    Repeater::make('objectives')->label('Engineering objectives (intended, not achieved)')
                        ->simple(TextInput::make('value')->required()->maxLength(240))->maxItems(10)->reorderable()->defaultItems(0)->columnSpanFull(),
                    $rich('solution', 'Technical solution'),
                    Toggle::make('is_featured')->label('Featured case study'),
                ]),
                Tab::make('Architecture & technology')->schema([
                    $rows('architecture', 'Architecture and implementation', 'area', 'text', 10)
                        ->helperText('e.g. Frontend, Backend, Database, Integrations, Infrastructure, Security, Deployment. Diagrams are attached to the project.'),
                    $rows('technology_rationale', 'Why these technologies', 'technology', 'reason', 10),
                    Repeater::make('considerations')->label('Engineering considerations')->schema([
                        TextInput::make('title')->required()->maxLength(120)->helperText('e.g. Security, Scalability, Accessibility'),
                        Textarea::make('text')->required()->maxLength(1200)->rows(3),
                        Select::make('status')->options(['implemented' => 'Implemented', 'proposed' => 'Proposed (not yet implemented)'])
                            ->default('implemented')->required()->native(false),
                    ])->maxItems(10)->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null)->defaultItems(0),
                ]),
                Tab::make('Status & outcomes')->schema([
                    $rich('implementation_status_detail', 'Implementation status: what is built, operational and still in development'),
                    Repeater::make('outcomes')->label('Outcomes and demonstrated capabilities')
                        ->simple(TextInput::make('value')->required()->maxLength(300))->maxItems(8)->reorderable()->defaultItems(0)
                        ->helperText('Qualitative unless a figure is supported by approved evidence.'),
                ]),
                Tab::make('Additional sections')->schema([
                    PageSectionsField::make()->label('Optional content sections'),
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
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->description(fn (CaseStudy $r) => $r->project?->title),
                TextColumn::make('publication_status')->label('Publication')->badge()
                    ->formatStateUsing(fn (PublicationStatus $state) => $state->label())->color(fn (PublicationStatus $state) => ProjectResource::statusColor($state)),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('publication_status')->label('Publication')->options(PublicationStatus::options())])
            ->recordActions([EditAction::make(), ProjectResource::restoreAction()])
            ->emptyStateHeading('No case studies yet');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('project');
    }

    public static function getRelations(): array
    {
        return [ApprovalHistoryRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCaseStudies::route('/'),
            'create' => Pages\CreateCaseStudy::route('/create'),
            'edit' => Pages\EditCaseStudy::route('/{record}/edit'),
        ];
    }
}
