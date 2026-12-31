<?php

namespace App\Filament\Resources\Crm\Organisations;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Shared\ActivitiesRelationManager;
use App\Modules\BusinessDevelopment\DuplicateDetector;
use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\OrganisationType;
use App\Modules\BusinessDevelopment\Enums\RelationshipStatus;
use App\Modules\BusinessDevelopment\Enums\RelationshipType;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\BusinessDevelopment\RecordMerger;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Procurement\Models\Opportunity as Tender;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Business Development → Organisations (spec §8). The single register for clients, prospects,
 * public bodies, partners and suppliers. Organisations are archived, never deleted; duplicates are
 * merged only through the previewed, permissioned merge action (spec §10).
 */
class OrganisationResource extends Resource
{
    protected static ?string $model = Organisation::class;

    protected static ?string $slug = 'business-development/organisations';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Organisation')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(200)->live(onBlur: true)->columnSpanFull(),
                TextInput::make('legal_name')->maxLength(200),
                TextInput::make('trading_name')->maxLength(200),
                Select::make('organisation_type')->options(OrganisationType::options())->required()->native(false),
                Select::make('industry_id')->label('Industry')->native(false)->nullable()
                    ->options(fn () => Industry::query()->orderBy('title')->pluck('title', 'id')),
                TextInput::make('website')->maxLength(255)->live(onBlur: true)->placeholder('https://')
                    ->rule('regex:~^(https?://)?[a-z0-9.-]+\.[a-z]{2,}(/.*)?$~i'),
                TextInput::make('registration_number')->label('Registration number')->maxLength(64)->live(onBlur: true)
                    ->helperText('Where relevant, e.g. Companies House number.'),
                TextInput::make('email')->label('General business email')->email()->maxLength(254)->live(onBlur: true),
                TextInput::make('phone')->label('Business telephone')->tel()->maxLength(40),
                Select::make('country')->options(fn () => config('countries'))->searchable()->native(false),
                TextInput::make('region')->maxLength(120),
                Textarea::make('address')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
            Section::make('Relationship')->columnSpan(1)->schema([
                CheckboxList::make('relationship_types')->label('Relationship types')->options(RelationshipType::options())
                    ->afterStateHydrated(fn (CheckboxList $component, ?Organisation $record) => $component->state(
                        $record ? array_map(fn ($t) => $t->value, $record->relationshipTypes()) : []))
                    ->dehydrated(false),
                Select::make('relationship_status')->options(RelationshipStatus::options())->required()->native(false)
                    ->default(RelationshipStatus::Prospect->value)->helperText('"Client" only when there is a real engagement.'),
                CrmUi::userSelect('assigned_to', 'Assigned to', Permission::CrmOrganisationsView),
                Select::make('lead_source')->options(LeadSource::options())->native(false)->nullable(),
                TagsInput::make('tags')->separator(','),
            ]),
            Section::make('Possible duplicates')->columnSpanFull()
                ->visible(fn (Get $get, ?Organisation $record) => self::duplicates($get, $record) !== [])
                ->schema([
                    TextEntry::make('duplicate_hint')->hiddenLabel()->state(fn (Get $get, ?Organisation $record) => new HtmlString(self::duplicateHtml($get, $record))),
                ]),
            Section::make('Internal notes')->columnSpanFull()->collapsed()->schema([
                Textarea::make('notes')->hiddenLabel()->rows(4)->maxLength(10000),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Organisation')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('organisation_type')->formatStateUsing(fn (OrganisationType $state) => $state->label()),
                TextEntry::make('relationship_status')->badge()->formatStateUsing(fn (RelationshipStatus $state) => $state->label())
                    ->color(fn (RelationshipStatus $state) => $state->color()),
                TextEntry::make('relationship_types')->label('Relationship types')
                    ->state(fn (Organisation $record) => array_map(fn ($t) => $t->label(), $record->relationshipTypes()) ?: null)->badge()->placeholder('None recorded'),
                TextEntry::make('industry.title')->label('Industry')->placeholder('—'),
                TextEntry::make('website')->url(fn (Organisation $record) => $record->website && str_starts_with($record->website, 'http') ? $record->website : null, true)->placeholder('—'),
                TextEntry::make('registration_number')->placeholder('—'),
                TextEntry::make('email')->placeholder('—'),
                TextEntry::make('phone')->placeholder('—'),
                TextEntry::make('country')->formatStateUsing(fn (?string $state) => $state ? config("countries.$state", $state) : null)->placeholder('—'),
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                TextEntry::make('tags')->badge()->placeholder('—'),
                TextEntry::make('archived_at')->label('Archived')->dateTime('j M Y')->visible(fn (Organisation $record) => $record->archived_at !== null),
            ]),
            Section::make('Related records')->columnSpan(1)->schema([
                TextEntry::make('related')->hiddenLabel()->state(fn (Organisation $record) => new HtmlString(self::relatedHtml($record))),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('assignee')->withCount(['contacts', 'opportunities' => fn ($o) => $o->open()]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(['name', 'legal_name', 'trading_name'])->sortable()->weight('medium')
                    ->description(fn (Organisation $r) => $r->trading_name ?: $r->website_domain),
                TextColumn::make('organisation_type')->label('Type')->formatStateUsing(fn (OrganisationType $state) => $state->label())->toggleable(),
                TextColumn::make('relationship_status')->label('Status')->badge()->formatStateUsing(fn (RelationshipStatus $state) => $state->label())
                    ->color(fn (RelationshipStatus $state) => $state->color()),
                TextColumn::make('country')->toggleable(),
                TextColumn::make('contacts_count')->label('Contacts')->alignEnd(),
                TextColumn::make('opportunities_count')->label('Open opportunities')->alignEnd(),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('organisation_type')->label('Type')->options(OrganisationType::options()),
                SelectFilter::make('relationship_status')->label('Status')->options(RelationshipStatus::options()),
                SelectFilter::make('relationship')->label('Relationship type')->options(RelationshipType::options())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($w, $v) => $w->whereIn('id',
                        fn ($s) => $s->select('organisation_id')->from('organisation_relationships')->where('type', $v)))),
                SelectFilter::make('assigned_to')->label('Assigned to')->relationship('assignee', 'name'),
                Filter::make('include_archived')->label('Include archived and merged')->toggle()
                    ->query(fn (Builder $query, array $data) => empty($data['isActive']) ? $query->scopes('active') : $query)->default(false),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([self::archiveAction(), self::mergeAction()]),
            ])
            ->emptyStateHeading('No organisations yet')
            ->emptyStateDescription('Add organisations as you meet them, or create them when converting an enquiry.');
    }

    public static function archiveAction(): Action
    {
        return Action::make('archive')
            ->label(fn (Organisation $record) => $record->archived_at ? 'Restore' : 'Archive')
            ->icon(Heroicon::OutlinedArchiveBox)->color('gray')
            ->authorize(fn () => CrmUi::can(Permission::CrmOrganisationsArchive))
            ->visible(fn (Organisation $record) => $record->merged_into_id === null)
            ->requiresConfirmation()
            ->modalDescription('Archived organisations are hidden from lists and pickers. Their history is kept.')
            ->action(function (Organisation $record) {
                $record->forceFill(['archived_at' => $record->archived_at ? null : now(), 'archived_by' => $record->archived_at ? null : auth()->id()])->save();
            });
    }

    public static function mergeAction(): Action
    {
        return Action::make('merge')->label('Merge a duplicate into this')->icon(Heroicon::OutlinedArrowsPointingIn)->color('warning')
            ->authorize(fn () => CrmUi::can(Permission::CrmRecordsMerge))
            ->visible(fn (Organisation $record) => $record->merged_into_id === null && $record->archived_at === null)
            ->modalDescription('The duplicate\'s contacts, opportunities, tenders, proposals, contracts and history move to this organisation. The duplicate is archived, not deleted.')
            ->schema(fn (Organisation $record) => [
                Select::make('merge_id')->label('Duplicate to merge into '.$record->name)->required()->native(false)->searchable()->live()
                    ->options(fn () => Organisation::query()->active()->whereKeyNot($record->id)->orderBy('name')->limit(200)->pluck('name', 'id')),
                TextEntry::make('preview')->label('What will change')->visible(fn (Get $get) => filled($get('merge_id')))
                    ->state(function (Get $get) use ($record) {
                        $other = Organisation::query()->find($get('merge_id'));
                        if ($other === null) {
                            return null;
                        }
                        $p = app(RecordMerger::class)->previewOrganisations($record, $other);
                        $lines = array_map(fn ($k, $v) => "Fill {$k}: ".e(is_scalar($v) ? (string) $v : json_encode($v)), array_keys($p['fill']), $p['fill']);
                        foreach ($p['moves'] as $what => $n) {
                            $lines[] = 'Move '.$n.' '.e(str_replace(['_', '.organisation_id'], [' ', ''], $what));
                        }

                        return new HtmlString(implode('<br>', [...array_map('e', $p['notes']), ...$lines]));
                    }),
                Checkbox::make('confirm')->label('I have checked these are the same organisation')->accepted(),
            ])
            ->action(function (Organisation $record, array $data, $livewire) {
                $other = Organisation::query()->findOrFail($data['merge_id']);
                CrmUi::run(fn () => app(RecordMerger::class)->mergeOrganisations($record, $other, CrmUi::user()), "Merged {$other->name} into {$record->name}", $livewire);
            });
    }

    /** @return list<array{organisation:Organisation, reasons:list<string>, strength:string}> */
    private static function duplicates(Get $get, ?Organisation $record): array
    {
        if (blank($get('name')) && blank($get('website')) && blank($get('registration_number')) && blank($get('email'))) {
            return [];
        }

        return app(DuplicateDetector::class)->organisations([
            'name' => $get('name'), 'website' => $get('website'), 'registration_number' => $get('registration_number'), 'email' => $get('email'),
        ], $record?->id);
    }

    private static function duplicateHtml(Get $get, ?Organisation $record): string
    {
        $items = array_map(fn ($d) => '<li><strong>'.e($d['organisation']->name).'</strong> ('.e($d['strength'] === 'likely' ? 'likely duplicate' : 'possible match').'): '
            .e(implode('; ', $d['reasons'])).' · <a class="underline" href="'.e(self::getUrl('view', ['record' => $d['organisation']])).'">open</a></li>', self::duplicates($get, $record));

        return '<p>These existing organisations look similar. Nothing is merged automatically: open them to check, and use "Merge a duplicate" if they are the same.</p><ul class="list-disc ps-5">'.implode('', $items).'</ul>';
    }

    private static function relatedHtml(Organisation $o): string
    {
        $rows = [];
        if (CrmUi::can(Permission::OpportunitiesView)) {
            foreach (Tender::query()->where('organisation_id', $o->id)->latest()->limit(5)->get() as $t) {
                $rows[] = 'Tender '.e($t->reference).': '.e($t->title);
            }
        }
        if (CrmUi::can(Permission::ProposalsView)) {
            foreach (Proposal::query()->where('organisation_id', $o->id)->latest()->limit(5)->get() as $p) {
                $rows[] = 'Proposal '.e($p->reference).': '.e($p->title).' ('.e($p->status->label()).')';
            }
        }
        if (CrmUi::can(Permission::QuotationsView)) {
            foreach (Quotation::query()->where('organisation_id', $o->id)->latest()->limit(5)->get() as $query) {
                $rows[] = 'Quotation '.e($query->reference).' ('.e($query->status->label()).')';
            }
        }
        if (CrmUi::can(Permission::ContractsView)) {
            foreach (Contract::query()->where('organisation_id', $o->id)->latest()->limit(5)->get() as $c) {
                $rows[] = 'Contract '.e($c->reference).': '.e($c->title).' ('.e($c->status->label()).')';
            }
        }

        return $rows === [] ? '<p class="text-gray-500">No tenders, proposals, quotations or contracts yet.</p>' : '<ul class="space-y-1">'.implode('', array_map(fn ($r) => "<li>{$r}</li>", $rows)).'</ul>';
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ContactsRelationManager::class,
            RelationManagers\OpportunitiesRelationManager::class,
            ActivitiesRelationManager::class,
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'legal_name', 'trading_name', 'website_domain'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->scopes('active');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Type' => $record->getAttribute('organisation_type')?->label()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganisations::route('/'),
            'create' => Pages\CreateOrganisation::route('/create'),
            'view' => Pages\ViewOrganisation::route('/{record}'),
            'edit' => Pages\EditOrganisation::route('/{record}/edit'),
        ];
    }
}
