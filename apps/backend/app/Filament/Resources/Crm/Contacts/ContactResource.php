<?php

namespace App\Filament\Resources\Crm\Contacts;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Shared\ActivitiesRelationManager;
use App\Modules\BusinessDevelopment\CrmPrivacy;
use App\Modules\BusinessDevelopment\DuplicateDetector;
use App\Modules\BusinessDevelopment\Enums\ContactRole;
use App\Modules\BusinessDevelopment\Enums\ContactSource;
use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Enums\PreferredChannel;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\RecordMerger;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Business Development → Contacts (spec §9, §39). Personal data: source and purpose are required,
 * marketing permission is never assumed ("Unknown" is not consent), and restrictions are changed
 * only through the privacy actions, which are audited and recorded in the suppression list.
 */
class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static ?string $slug = 'business-development/contacts';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'last_name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Contact')->columnSpan(2)->columns(2)->schema([
                TextInput::make('first_name')->required()->maxLength(80),
                TextInput::make('last_name')->maxLength(80)->live(onBlur: true),
                TextInput::make('job_title')->maxLength(120),
                TextInput::make('department')->maxLength(120),
                CrmUi::organisationSelect()->default(fn () => request()->integer('organisation') ?: null)
                    ->helperText('Leave empty if the organisation is unknown.'),
                Select::make('relationship_role')->label('Role')->options(ContactRole::options())->required()->native(false)
                    ->default(ContactRole::General->value)->helperText('How they are involved. A role never implies purchasing authority.'),
                TextInput::make('email')->label('Work email')->email()->maxLength(254)->live(onBlur: true),
                TextInput::make('phone')->label('Business telephone')->tel()->maxLength(40),
                Select::make('country')->options(fn () => config('countries'))->searchable()->native(false),
                Select::make('preferred_channel')->options(PreferredChannel::options())->native(false)->nullable(),
            ]),
            Section::make('Data protection')->columnSpan(1)->schema([
                Select::make('source')->label('Where the details came from')->options(ContactSource::options())->required()->native(false),
                TextInput::make('source_detail')->label('Source detail')->maxLength(255)->placeholder('e.g. Enquiry WZ-…, introduced by …'),
                TextInput::make('purpose')->label('Purpose of holding the details')->required()->maxLength(255)
                    ->default('Business discussions about potential work.'),
                TextEntry::make('marketing_status_view')->label('Direct marketing')
                    ->state(fn (?Contact $record) => ($record->marketing_status ?? MarketingStatus::Unknown)->label())
                    ->helperText('Changed only by the opt-out and consent actions. Unknown is never treated as consent.'),
                Toggle::make('do_not_contact')->label('Do not contact')->disabled()->dehydrated(false)
                    ->helperText('Set with the "Do not contact" action, which also records a suppression.'),
            ]),
            Section::make('Possible duplicates')->columnSpanFull()
                ->visible(fn (Get $get, ?Contact $record) => self::duplicates($get, $record) !== [])
                ->schema([TextEntry::make('dups')->hiddenLabel()->state(fn (Get $get, ?Contact $record) => new HtmlString(self::duplicateHtml($get, $record)))]),
            Section::make('Follow-up and notes')->columnSpanFull()->columns(2)->schema([
                CrmUi::userSelect('assigned_to', 'Assigned to', Permission::CrmContactsView),
                DatePicker::make('next_follow_up_on')->label('Next follow-up'),
                Textarea::make('notes')->label('Internal notes')->rows(3)->maxLength(10000)->columnSpanFull()
                    ->helperText('Business notes only. Don\'t record sensitive personal information.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Contact')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('full_name')->label('Name')->state(fn (Contact $r) => $r->full_name)->weight('bold'),
                TextEntry::make('job_title')->placeholder('—'),
                TextEntry::make('organisation.name')->label('Organisation')->placeholder('Unknown'),
                TextEntry::make('relationship_role')->label('Role')->formatStateUsing(fn (ContactRole $state) => $state->label()),
                TextEntry::make('email')->copyable()->placeholder('—'),
                TextEntry::make('phone')->placeholder('—'),
                TextEntry::make('preferred_channel')->formatStateUsing(fn (?PreferredChannel $state) => $state?->label())->placeholder('—'),
                TextEntry::make('last_contacted_at')->label('Last contacted')->dateTime('j M Y')->placeholder('Never'),
                TextEntry::make('next_follow_up_on')->label('Next follow-up')->date('j M Y')->placeholder('—'),
                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
            ]),
            Section::make('Data protection')->columnSpan(1)->schema([
                TextEntry::make('source')->formatStateUsing(fn (ContactSource $state) => $state->label())->helperText(fn (Contact $r) => $r->source_detail),
                TextEntry::make('purpose'),
                TextEntry::make('marketing_status')->label('Direct marketing')->badge()
                    ->formatStateUsing(fn (MarketingStatus $state) => $state->label())->color(fn (MarketingStatus $state) => $state->color()),
                TextEntry::make('do_not_contact')->label('Contact allowed')->formatStateUsing(fn (bool $state) => $state ? 'No: do not contact' : 'Yes')
                    ->color(fn (bool $state) => $state ? 'danger' : null)->helperText(fn (Contact $r) => $r->restriction_note),
                TextEntry::make('legal_hold')->formatStateUsing(fn (bool $state) => $state ? 'Legal hold: erasure blocked' : 'None'),
                TextEntry::make('erased_at')->label('Erased')->dateTime('j M Y')->visible(fn (Contact $r) => $r->erased_at !== null),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'assignee']))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->label('Name')->state(fn (Contact $r) => $r->full_name)->searchable(['first_name', 'last_name', 'email'])
                    ->sortable()->weight('medium')->description(fn (Contact $r) => $r->job_title),
                TextColumn::make('organisation.name')->label('Organisation')->placeholder('—')->searchable(),
                TextColumn::make('relationship_role')->label('Role')->formatStateUsing(fn (ContactRole $state) => $state->label())->toggleable(),
                TextColumn::make('email')->toggleable(),
                TextColumn::make('marketing_status')->label('Marketing')->badge()->formatStateUsing(fn (MarketingStatus $state) => $state->label())
                    ->color(fn (MarketingStatus $state) => $state->color())->toggleable(),
                IconColumn::make('do_not_contact')->label('Do not contact')->boolean()->trueIcon('heroicon-o-no-symbol')->falseIcon('')->trueColor('danger'),
                TextColumn::make('next_follow_up_on')->label('Next follow-up')->date('j M Y')->sortable()->placeholder('—'),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('relationship_role')->label('Role')->options(ContactRole::options()),
                SelectFilter::make('marketing_status')->label('Marketing')->options(MarketingStatus::options()),
                SelectFilter::make('organisation_id')->label('Organisation')->relationship('organisation', 'name')->searchable(),
                TernaryFilter::make('active')->label('Status')->placeholder('Active only')->trueLabel('Active only')->falseLabel('Include archived, merged and erased')
                    ->queries(true: fn (Builder $query) => $query->scopes('active'), false: fn (Builder $query) => $query, blank: fn (Builder $query) => $query->scopes('active')),
            ])
            ->recordActions([ViewAction::make(), EditAction::make(), ActionGroup::make(self::privacyActions())])
            ->emptyStateHeading('No contacts yet')
            ->emptyStateDescription('Record where each contact\'s details came from and why you hold them.');
    }

    /** @return list<Action> */
    public static function privacyActions(): array
    {
        return [
            Action::make('optOut')->label('Record marketing opt-out')->icon(Heroicon::OutlinedEnvelope)
                ->visible(fn (Contact $r) => $r->marketing_status !== MarketingStatus::OptedOut && $r->erased_at === null)
                ->authorize(fn () => CrmUi::can(Permission::CrmContactsManage))->requiresConfirmation()
                ->action(fn (Contact $record, $livewire) => CrmUi::run(fn () => app(CrmPrivacy::class)->optOutOfMarketing($record, CrmUi::user()), 'Opt-out recorded and suppressed', $livewire)),
            Action::make('doNotContact')->label('Do not contact')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn (Contact $r) => ! $r->do_not_contact && $r->erased_at === null)
                ->authorize(fn () => CrmUi::can(Permission::CrmContactsManage))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (Contact $record, array $data, $livewire) => CrmUi::run(fn () => app(CrmPrivacy::class)->doNotContact($record, CrmUi::user(), $data['reason']), 'Do-not-contact recorded', $livewire)),
            Action::make('legalHold')->label(fn (Contact $r) => $r->legal_hold ? 'Lift legal hold' : 'Place legal hold')->icon(Heroicon::OutlinedScale)
                ->authorize(fn () => CrmUi::can(Permission::CrmContactsPrivacy))->visible(fn (Contact $r) => $r->erased_at === null)
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (Contact $record, array $data, $livewire) => CrmUi::run(fn () => app(CrmPrivacy::class)->setLegalHold($record, CrmUi::user(), ! $record->legal_hold, $data['reason']), 'Legal hold updated', $livewire)),
            Action::make('export')->label('Export personal data (access request)')->icon(Heroicon::OutlinedArrowDownTray)
                ->authorize(fn () => CrmUi::can(Permission::CrmContactsPrivacy))
                ->action(fn (Contact $record) => response()->streamDownload(function () use ($record) {
                    echo json_encode(app(CrmPrivacy::class)->export($record, CrmUi::user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                }, "contact-{$record->id}-personal-data.json", ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store'])),
            Action::make('merge')->label('Merge a duplicate into this')->icon(Heroicon::OutlinedArrowsPointingIn)->color('warning')
                ->authorize(fn () => CrmUi::can(Permission::CrmRecordsMerge))->visible(fn (Contact $r) => $r->merged_into_id === null && $r->erased_at === null)
                ->schema(fn (Contact $record) => [
                    Select::make('merge_id')->label('Duplicate contact')->required()->native(false)->searchable()->live()
                        ->options(fn () => Contact::query()->active()->whereKeyNot($record->id)->orderBy('last_name')->limit(200)->get()
                            ->mapWithKeys(fn (Contact $c) => [$c->id => $c->full_name.($c->email ? " <{$c->email}>" : '')])),
                    TextEntry::make('preview')->label('What will change')->visible(fn (Get $get) => filled($get('merge_id')))->state(function (Get $get) use ($record) {
                        $other = Contact::query()->find($get('merge_id'));
                        if ($other === null) {
                            return null;
                        }
                        $p = app(RecordMerger::class)->previewContacts($record, $other);
                        $moves = array_map(fn ($k, $n) => 'Move '.$n.' '.str_replace(['_', '.contact_id'], [' ', ''], $k), array_keys($p['moves']), $p['moves']);

                        return new HtmlString(implode('<br>', array_map('e', [...$p['notes'], ...$moves])));
                    }),
                    Checkbox::make('confirm')->label('I have checked these are the same person')->accepted(),
                ])
                ->action(function (Contact $record, array $data, $livewire) {
                    $other = Contact::query()->findOrFail($data['merge_id']);
                    CrmUi::run(fn () => app(RecordMerger::class)->mergeContacts($record, $other, CrmUi::user()), 'Contacts merged', $livewire);
                }),
            Action::make('erase')->label('Erase personal data')->icon(Heroicon::OutlinedTrash)->color('danger')
                ->authorize(fn () => CrmUi::can(Permission::CrmContactsPrivacy))->visible(fn (Contact $r) => $r->erased_at === null)
                ->modalDescription('Name, email, phone and notes are removed; commercial records stay. A suppression entry (a one-way hash, never the address) is kept if they opted out, so they are not contacted again.')
                ->schema([
                    Textarea::make('reason')->required()->maxLength(500),
                    Checkbox::make('suppress')->label('Keep a suppression entry so they are never contacted again')->default(true),
                    Checkbox::make('confirm')->label('I understand this cannot be undone')->accepted(),
                ])
                ->action(fn (Contact $record, array $data, $livewire) => CrmUi::run(fn () => app(CrmPrivacy::class)->erase($record, CrmUi::user(), $data['reason'], (bool) $data['suppress']), 'Personal data erased', $livewire)),
        ];
    }

    /** @return list<array{contact:Contact, reasons:list<string>, strength:string}> */
    private static function duplicates(Get $get, ?Contact $record): array
    {
        if (blank($get('email')) && blank($get('last_name'))) {
            return [];
        }

        return app(DuplicateDetector::class)->contacts([
            'first_name' => $get('first_name'), 'last_name' => $get('last_name'), 'email' => $get('email'), 'organisation_id' => $get('organisation_id'),
        ], $record?->id);
    }

    private static function duplicateHtml(Get $get, ?Contact $record): string
    {
        return '<ul class="list-disc ps-5">'.implode('', array_map(fn ($d) => '<li><strong>'.e($d['contact']->full_name).'</strong>: '.e(implode('; ', $d['reasons']))
            .' · <a class="underline" href="'.e(self::getUrl('view', ['record' => $d['contact']])).'">open</a></li>', self::duplicates($get, $record))).'</ul>';
    }

    public static function getRelations(): array
    {
        return [ActivitiesRelationManager::class];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'email'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->scopes('active')->with('organisation');
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof Contact ? $record->full_name : '';
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Contact ? array_filter(['Organisation' => $record->organisation?->name]) : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContacts::route('/'),
            'create' => Pages\CreateContact::route('/create'),
            'view' => Pages\ViewContact::route('/{record}'),
            'edit' => Pages\EditContact::route('/{record}/edit'),
        ];
    }
}
