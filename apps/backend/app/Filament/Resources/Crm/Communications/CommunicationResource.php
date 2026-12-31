<?php

namespace App\Filament\Resources\Crm\Communications;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\CommunicationService;
use App\Modules\BusinessDevelopment\Enums\CommunicationChannel;
use App\Modules\BusinessDevelopment\Enums\CommunicationDirection;
use App\Modules\BusinessDevelopment\Enums\CommunicationStatus;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Communication;
use App\Modules\BusinessDevelopment\Models\CommunicationTemplate;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\Commercial\Models\CommercialDocumentVersion;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Business Development → Communication History (spec §19–§20). Record what already happened, or
 * draft from a template for human review. One reviewed email to one contact can be queued; there
 * is no bulk sending and no mailbox synchronisation. A locally logged email is shown as
 * "Queued (logged locally, not delivered)", never as sent.
 */
class CommunicationResource extends Resource
{
    protected static ?string $model = Communication::class;

    protected static ?string $slug = 'business-development/communications';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 80;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static ?string $navigationLabel = 'Communication History';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Communication')->columnSpan(2)->columns(2)->schema([
                Select::make('direction')->options(CommunicationDirection::options())->required()->native(false)->default(CommunicationDirection::Inbound->value),
                Select::make('channel')->options(CommunicationChannel::options())->required()->native(false)->default(CommunicationChannel::Email->value),
                TextInput::make('subject')->required()->maxLength(200)->columnSpanFull(),
                Textarea::make('body')->label('Content or summary')->rows(10)->maxLength(50000)->columnSpanFull(),
                DateTimePicker::make('occurred_at')->label('When')->default(now())->seconds(false),
                Toggle::make('is_confidential')->label('Confidential'),
            ]),
            Section::make('Linked to')->columnSpan(1)->schema([
                CrmUi::organisationSelect(),
                CrmUi::contactSelect(),
                Select::make('commercial_opportunity_id')->label('Opportunity')->native(false)->searchable()->nullable()
                    ->options(fn () => CommercialOpportunity::query()->latest()->limit(100)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
                Select::make('attachment_ids')->label('Attached commercial documents')->multiple()->native(false)->dehydrated(false)
                    ->visible(fn () => CrmUi::can(Permission::CommercialDocumentsView))
                    ->helperText('Approved (cleared) documents only. Attaching records which document was shared; nothing is sent from here.')
                    ->options(fn () => CommercialDocumentVersion::query()->where('scan_status', 'cleared')->with('document')->latest('id')->limit(100)->get()
                        ->filter(fn ($v) => ! $v->document->is_confidential || CrmUi::can(Permission::CommercialDocumentsConfidential))
                        ->mapWithKeys(fn ($v) => [$v->id => $v->document->title.' v'.$v->version_number]))
                    ->afterStateHydrated(fn (Select $c, ?Communication $record) => $c->state($record ? DB::table('communication_attachments')
                        ->where('communication_id', $record->id)->pluck('commercial_document_version_id')->all() : [])),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['contact', 'organisation', 'user'])
                ->when(! CrmUi::can(Permission::CrmActivitiesConfidential), fn ($w) => $w->where(fn ($x) => $x->where('is_confidential', false)->orWhere('user_id', auth()->id()))))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('When')->dateTime('j M Y, H:i')->sortable()->placeholder('—'),
                TextColumn::make('direction')->formatStateUsing(fn (CommunicationDirection $state, Communication $r) => $state->label().' '.mb_strtolower($r->channel->label())),
                TextColumn::make('subject')->searchable()->wrap()->weight('medium'),
                TextColumn::make('contact.full_name')->label('Contact')->placeholder('—')->description(fn (Communication $r) => $r->organisation?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (CommunicationStatus $state, Communication $r) => self::statusLabel($r))
                    ->color(fn (CommunicationStatus $state) => $state->color()),
                TextColumn::make('user.name')->label('Recorded by')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(CommunicationStatus::options()),
                SelectFilter::make('channel')->options(CommunicationChannel::options()),
                SelectFilter::make('contact_id')->label('Contact')->relationship('contact', 'last_name')->searchable(),
            ])
            ->headerActions([self::draftAction()])
            ->recordActions([self::queueAction(), EditAction::make()->visible(fn (Communication $r) => in_array($r->status, [CommunicationStatus::Draft, CommunicationStatus::Recorded], true))])
            ->emptyStateHeading('No communications recorded')
            ->emptyStateDescription('Record emails, calls and meeting summaries, or draft an email from a template for review.');
    }

    public static function statusLabel(Communication $r): string
    {
        return match (true) {
            $r->status === CommunicationStatus::Queued && $r->mail_transport === 'log' => 'Queued (logged locally, not delivered)',
            $r->status === CommunicationStatus::Sent => 'Sent (accepted by '.($r->mail_transport ?? 'mail service').')',
            default => $r->status->label(),
        };
    }

    public static function draftAction(): Action
    {
        return Action::make('draftFromTemplate')->label('Draft from template')->icon(Heroicon::OutlinedDocumentDuplicate)
            ->authorize(fn () => CrmUi::can(Permission::CrmCommunicationsManage))
            ->schema([
                Select::make('template_id')->label('Template')->required()->native(false)
                    ->options(fn () => CommunicationTemplate::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                Select::make('contact_id')->label('Contact')->required()->native(false)->searchable()
                    ->options(fn () => Contact::query()->active()->where('do_not_contact', false)->orderBy('last_name')->limit(200)->get()
                        ->mapWithKeys(fn (Contact $c) => [$c->id => $c->full_name])),
                Select::make('opportunity_id')->label('Opportunity (optional)')->native(false)->searchable()->nullable()
                    ->options(fn () => CommercialOpportunity::query()->open()->latest()->limit(100)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
            ])
            ->action(function (array $data, $livewire) {
                $contact = Contact::query()->findOrFail($data['contact_id']);
                $opportunity = $data['opportunity_id'] ? CommercialOpportunity::query()->find($data['opportunity_id']) : null;
                $template = CommunicationTemplate::query()->findOrFail($data['template_id']);
                $draft = null;
                CrmUi::run(function () use ($template, $contact, $opportunity, &$draft) {
                    $draft = app(CommunicationService::class)->draftFromTemplate(CrmUi::user(), $template, $contact, $contact->organisation, $opportunity);
                }, 'Draft created: review and edit it before queuing', $livewire);
                if ($draft !== null) {
                    $livewire->redirect(self::getUrl('edit', ['record' => $draft]));
                }
            });
    }

    public static function queueAction(): Action
    {
        return Action::make('queue')->label('Review and queue')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
            ->authorize(fn () => CrmUi::can(Permission::CrmCommunicationsSend))
            ->visible(fn (Communication $r) => $r->status === CommunicationStatus::Draft && $r->channel === CommunicationChannel::Email)
            ->modalHeading('Review before queuing')
            ->modalDescription('One email to one contact. Check every word: it is sent exactly as shown.')
            ->schema(fn (Communication $r) => [
                TextEntry::make('to')->state($r->contact->email ?? 'No address'),
                TextEntry::make('subject_preview')->label('Subject')->state($r->subject),
                TextEntry::make('body_preview')->label('Body')->state(new HtmlString('<div class="whitespace-pre-line">'.e((string) $r->body).'</div>')),
                TextEntry::make('blockers')->label('Before it can be queued')->visible(fn () => app(CommunicationService::class)->sendBlockers($r) !== [])
                    ->state(app(CommunicationService::class)->sendBlockers($r))->listWithLineBreaks()->color('danger'),
            ])
            ->action(fn (Communication $record, $livewire) => CrmUi::run(fn () => app(CommunicationService::class)->queue($record, CrmUi::user()), 'Queued for delivery', $livewire));
    }

    /** Saves the attachment selection (Filament layer; the BD module has no dependency on documents). */
    public static function syncAttachments(Communication $c, array $ids): void
    {
        DB::table('communication_attachments')->where('communication_id', $c->id)->delete();
        $rows = array_map(fn ($id) => ['communication_id' => $c->id, 'commercial_document_version_id' => (int) $id], array_unique($ids));
        if ($rows !== []) {
            DB::table('communication_attachments')->insert($rows);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCommunications::route('/'),
            'create' => Pages\CreateCommunication::route('/create'),
            'edit' => Pages\EditCommunication::route('/{record}/edit'),
        ];
    }
}
