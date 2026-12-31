<?php

namespace App\Filament\Resources\Projects;

use App\Modules\Identity\Permission;
use App\Modules\Portfolio\ImplementationStatus;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\ProjectClassification;
use App\Modules\Portfolio\PublicationStatus;
use App\Modules\Portfolio\PublicationWorkflow;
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
use Filament\Notifications\Notification;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Portfolio → Projects (spec §27). Public claims, relationships and the internal verification
 * record live on one form; media, evidence and approval history are relation managers.
 * Publication happens only through the workflow actions on the edit page.
 */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Website Management';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Workflow')->columns(4)->visibleOn('edit')->schema(self::statusEntries()),
            Section::make()->schema([
                Callout::make('Every public claim must be verified before approval')
                    ->description("Describe only what was actually built and verified. Don't add clients, users, revenue, performance figures, certifications, partnerships or dates without evidence. Changing a claim after approval resets the approval and takes the project off the website until it's approved again.")
                    ->warning(),
            ]),
            Tabs::make()->tabs([
                Tab::make('Public claims')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(120),
                    TextInput::make('slug')->required()->maxLength(80)->unique(ignoreRecord: true)
                        ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->helperText('Page address: /our-work/{slug}.'),
                    Select::make('classification')->options(ProjectClassification::options())->required()->native(false)
                        ->helperText('Shown publicly. Use "Technology Adaptation" for work built on purchased or third-party source code.'),
                    Select::make('implementation_status')->options(ImplementationStatus::options())->required()->native(false)
                        ->helperText('Independent of publication: a prototype can be published as a prototype.'),
                    Textarea::make('summary')->label('Approved public summary')->maxLength(400)->rows(3)->columnSpanFull()
                        ->helperText('One or two sentences used in listings and search results.'),
                    RichEditor::make('overview')->label('Project overview')->columnSpanFull()
                        ->toolbarButtons([['bold', 'italic', 'link'], ['h3'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                    Repeater::make('capabilities')->label('Demonstrated capabilities')->simple(TextInput::make('value')->required()->maxLength(120))
                        ->maxItems(10)->reorderable()->defaultItems(0)->columnSpanFull(),
                    Textarea::make('role_summary')->label("Whizzonby's role (public)")->maxLength(400)->rows(2)->columnSpanFull(),
                    Textarea::make('attribution_note')->label('Third-party attribution (public)')->maxLength(600)->rows(2)->columnSpanFull()
                        ->helperText('Required for technology adaptations: which parts came from third parties and what Whizzonby built or changed.'),
                    TextInput::make('duration')->maxLength(80)->helperText('Only if verified, e.g. "2024–2025".'),
                    TextInput::make('client_name')->maxLength(160)
                        ->helperText('Shown only when permission to disclose the client is confirmed.'),
                    Textarea::make('status_note')->label('Implementation status detail (public)')->maxLength(600)->rows(2)->columnSpanFull()
                        ->helperText('What is built, what is operational, what is still in development.'),
                    Toggle::make('is_featured')->label('Featured (homepage and Our Work)'),
                    TextInput::make('display_order')->numeric()->minValue(0)->maxValue(1000)->default(0),
                ]),
                Tab::make('Services, industries & technology')->schema([
                    Select::make('services')->relationship('services', 'title')->multiple()->preload()->maxItems(4)
                        ->helperText('Proposed relationships: confirm each one reflects real work.'),
                    Select::make('industries')->relationship('industries', 'title')->multiple()->preload()->maxItems(4)
                        ->helperText('Intended or verified sectors. Tagging a sector is not a claim of client work in it.'),
                    Select::make('technologies')->relationship('technologies', 'name')->multiple()->preload()->searchable()->maxItems(20)
                        ->helperText('Only technologies that were actually used. Manage the list in Portfolio → Technologies.'),
                ]),
                Tab::make('Verification record (internal)')->columns(2)->schema([
                    Callout::make('Internal only')->description('Never shown on the website or returned by the API.')->info()->columnSpanFull(),
                    Textarea::make('ownership')->label('Project ownership')->rows(2)->maxLength(2000)->columnSpanFull(),
                    Textarea::make('engineering_contribution')->label("Whizzonby's engineering contribution")->rows(3)->maxLength(4000)->columnSpanFull(),
                    Textarea::make('third_party_components')->label('Third-party components and origins')->rows(3)->maxLength(4000)->columnSpanFull(),
                    Textarea::make('deployment_details')->label('Deployment status and how it was confirmed')->rows(2)->maxLength(2000)->columnSpanFull(),
                    Toggle::make('permission_publish')->label('Permission to publish confirmed'),
                    Toggle::make('permission_screenshots')->label('Permission to use screenshots confirmed'),
                    Toggle::make('permission_client_identity')->label('Permission to name the client confirmed'),
                    Textarea::make('internal_notes')->rows(3)->maxLength(4000)->columnSpanFull(),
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

    /**
     * Read-only workflow summary shown at the top of edit forms.
     *
     * @return list<TextEntry>
     */
    public static function statusEntries(): array
    {
        return [
            TextEntry::make('publication_status')->label('Publication')->badge()
                ->formatStateUsing(fn (PublicationStatus $state) => $state->label())->color(fn (PublicationStatus $state) => self::statusColor($state)),
            TextEntry::make('approved_at')->label('Claims approved')->dateTime('j M Y, H:i')->placeholder('Not approved'),
            TextEntry::make('approver.name')->label('Approved by')->placeholder('—'),
            TextEntry::make('approval_reset_at')->label('Approval last reset')->dateTime('j M Y, H:i')->placeholder('Never'),
        ];
    }

    public static function statusColor(PublicationStatus $state): string
    {
        return match ($state) {
            PublicationStatus::Published => 'success',
            PublicationStatus::Approved => 'info',
            PublicationStatus::InReview => 'warning',
            PublicationStatus::Archived => 'gray',
            PublicationStatus::Draft => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->columns([
                TextColumn::make('title')->searchable(['title', 'summary'])->weight('medium')->description(fn (Project $r) => $r->classification->label()),
                TextColumn::make('implementation_status')->label('Implementation')->badge()->color('gray')
                    ->formatStateUsing(fn (ImplementationStatus $state) => $state->label()),
                TextColumn::make('publication_status')->label('Publication')->badge()
                    ->formatStateUsing(fn (PublicationStatus $state) => $state->label())->color(fn (PublicationStatus $state) => self::statusColor($state)),
                IconColumn::make('is_featured')->label('Featured')->boolean(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('classification')->options(ProjectClassification::options()),
                SelectFilter::make('implementation_status')->label('Implementation')->options(ImplementationStatus::options()),
                SelectFilter::make('publication_status')->label('Publication')->options(PublicationStatus::options()),
                TernaryFilter::make('is_featured')->label('Featured'),
            ])
            ->recordActions([
                EditAction::make(),
                self::restoreAction(),
            ])
            ->emptyStateHeading('No projects yet')
            ->emptyStateDescription('Run the portfolio seeder to create the private draft candidates, or create a project.');
    }

    /** Archived records are read-only, so they are restored from the list. */
    public static function restoreAction(): Action
    {
        return Action::make('restoreToDraft')
            ->label('Restore to draft')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
            ->visible(fn ($record) => $record->publication_status === PublicationStatus::Archived && auth()->user()?->can(Permission::PortfolioArchive->value))
            ->requiresConfirmation()
            ->action(function ($record) {
                try {
                    app(PublicationWorkflow::class)->restore($record, auth()->user());
                    Notification::make()->title('Restored to draft')->success()->send();
                } catch (ValidationException $e) {
                    Notification::make()->title('Not possible')->body(implode("\n", array_merge(...array_values($e->errors()))))->danger()->send();
                }
            });
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\MediaRelationManager::class,
            RelationManagers\EvidenceRelationManager::class,
            RelationManagers\ApprovalHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
