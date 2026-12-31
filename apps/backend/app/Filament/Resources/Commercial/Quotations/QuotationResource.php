<?php

namespace App\Filament\Resources\Commercial\Quotations;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\Commercial\Enums\PricingModel;
use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\Enums\QuotationUnit;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\Models\QuotationVersion;
use App\Modules\Commercial\Models\TaxRate;
use App\Modules\Commercial\Money;
use App\Modules\Commercial\QuotationCalculator;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Commercial Management → Quotations (spec §26–§27). Lines are priced with decimal arithmetic by
 * QuotationWorkflow (never floats, never typed-in totals). Tax applies only from approved rates;
 * nothing assumes UK VAT. No invoicing or payment processing.
 */
class QuotationResource extends Resource
{
    protected static ?string $model = Quotation::class;

    protected static ?string $slug = 'commercial/quotations';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::COMMERCIAL;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?string $recordTitleAttribute = 'title';

    public static function canViewAny(): bool
    {
        return parent::canViewAny() && CrmUi::canSeeMoney();
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Quotation $record) => $record !== null && ! $record->isEditable();

        return $schema->columns(3)->components([
            Callout::make('This quotation is locked')->description('Approved and issued versions are kept as they were. Start a revision to change prices.')
                ->warning()->visible($locked)->columnSpanFull(),
            Section::make('Quotation')->columnSpan(2)->columns(2)->disabled($locked)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                CrmUi::organisationSelect()->required(),
                CrmUi::contactSelect(),
                Select::make('commercial_opportunity_id')->label('Opportunity')->native(false)->searchable()->nullable()
                    ->options(fn () => CommercialOpportunity::query()->latest()->limit(200)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
                Select::make('proposal_id')->label('Proposal')->native(false)->searchable()->nullable()
                    ->options(fn () => Proposal::query()->latest()->limit(200)->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->reference} {$p->title}"])),
            ]),
            Section::make('Terms')->columnSpan(1)->disabled($locked)->schema([
                Select::make('currency')->options(CrmUi::currencies())->required()->native(false)->live()->default('GBP'),
                Select::make('pricing_model')->options(PricingModel::options())->required()->native(false),
                DatePicker::make('issue_on')->label('Issue date'),
                DatePicker::make('validity_on')->label('Valid until')->required(),
            ]),
            Section::make('Lines')->columnSpanFull()->disabled($locked)->schema([
                Repeater::make('lines')->hiddenLabel()->dehydrated(false)->live(debounce: 600)->reorderable()->addActionLabel('Add line')->columns(12)
                    ->afterStateHydrated(fn (Repeater $c, ?Quotation $record) => $c->state($record ? $record->items()->get()->map(fn ($i) => [
                        'description' => $i->description, 'unit' => $i->unit->value, 'quantity' => (string) $i->quantity, 'unit_price' => (string) $i->unit_price,
                        'discount_percent' => (string) $i->discount_percent, 'commercial_tax_rate_id' => $i->commercial_tax_rate_id,
                    ])->all() : []))
                    ->schema([
                        TextInput::make('description')->required()->maxLength(500)->columnSpan(4),
                        Select::make('unit')->options(QuotationUnit::options())->required()->native(false)->default(QuotationUnit::Day->value)->columnSpan(2),
                        TextInput::make('quantity')->required()->numeric()->minValue(0.01)->default('1')->columnSpan(1),
                        TextInput::make('unit_price')->label('Unit price')->required()->numeric()->minValue(0)->columnSpan(2),
                        TextInput::make('discount_percent')->label('Discount %')->numeric()->minValue(0)->maxValue(100)->default('0')->columnSpan(1),
                        Select::make('commercial_tax_rate_id')->label('Tax')->native(false)->nullable()->columnSpan(2)->placeholder('No tax')
                            ->options(fn () => TaxRate::query()->usable()->get()->mapWithKeys(fn (TaxRate $t) => [$t->id => $t->label()])),
                    ]),
                TextEntry::make('totals_preview')->label('Totals (calculated)')->state(fn (Get $get) => new HtmlString(self::totalsPreview((array) $get('lines'), (string) $get('currency')))),
            ]),
            Section::make('Payment terms and notes')->columnSpanFull()->columns(2)->disabled($locked)->schema([
                Textarea::make('payment_terms')->rows(3)->maxLength(5000),
                Textarea::make('notes')->rows(3)->maxLength(5000),
            ]),
        ]);
    }

    /** @param list<array<string,mixed>> $lines */
    private static function totalsPreview(array $lines, string $currency): string
    {
        if ($lines === [] || ! array_key_exists($currency, Money::CURRENCIES)) {
            return '<span class="text-gray-500">Add lines to see the totals.</span>';
        }
        $rates = TaxRate::query()->usable()->pluck('rate', 'id');
        $rows = array_map(fn ($l) => ['quantity' => (string) ($l['quantity'] ?? '0') ?: '0', 'unit_price' => (string) ($l['unit_price'] ?? '0') ?: '0',
            'discount_percent' => (string) ($l['discount_percent'] ?? '0') ?: '0', 'tax_percent' => isset($l['commercial_tax_rate_id']) ? (string) ($rates[$l['commercial_tax_rate_id']] ?? '0') : '0'], $lines);
        try {
            $t = app(QuotationCalculator::class)->totals($rows, $currency);
        } catch (ValidationException $e) {
            return '<span class="text-danger-600">'.e(implode(' ', array_merge(...array_values($e->errors())))).'</span>';
        }

        return sprintf('Subtotal %s · Discounts %s · Tax %s · <strong>Total %s</strong><br><span class="text-gray-500">Rounded half-up per line; totals are the sum of the lines. Saved values are recalculated on the server.</span>',
            e(Money::format($t['subtotal'], $currency)), e(Money::format($t['discount_total'], $currency)), e(Money::format($t['tax_total'], $currency)), e(Money::format($t['total'], $currency)));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'currentVersion']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->weight('medium'),
                TextColumn::make('title')->searchable()->wrap()->description(fn (Quotation $r) => $r->organisation?->name),
                TextColumn::make('status')->badge()->formatStateUsing(fn (QuotationStatus $state) => $state->label())->color(fn (QuotationStatus $state) => $state->color()),
                CrmUi::moneyColumn('total', 'Total'),
                TextColumn::make('pricing_model')->label('Pricing')->formatStateUsing(fn (PricingModel $state) => $state->label())->toggleable(),
                TextColumn::make('validity_on')->label('Valid until')->date('j M Y')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(QuotationStatus::options())->multiple(), SelectFilter::make('currency')->options(CrmUi::currencies())])
            ->recordActions([EditAction::make()->label(fn (Quotation $r) => $r->isEditable() ? 'Edit' : 'Open')])
            ->emptyStateHeading('No quotations')
            ->emptyStateDescription('Price work line by line. Totals are calculated, never typed in.');
    }

    /** @return list<Action|ActionGroup> */
    public static function workflowActions(): array
    {
        $wf = fn () => app(QuotationWorkflow::class);

        return [
            Action::make('preview')->label('Preview PDF')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn (Quotation $r) => route('filament.admin.commercial-files.quotation-preview', ['quotation' => $r]))->openUrlInNewTab(),
            Action::make('submit')->label('Submit for review')->icon(Heroicon::OutlinedPaperAirplane)
                ->authorize(fn () => CrmUi::can(Permission::QuotationsManage))->visible(fn (Quotation $r) => $r->isEditable())->requiresConfirmation()
                ->action(fn (Quotation $record, $livewire) => CrmUi::run(fn () => $wf()->submitForReview($record, CrmUi::user()), 'Submitted for review', $livewire)),
            Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => CrmUi::can(Permission::QuotationsApprove))->visible(fn (Quotation $r) => $r->status === QuotationStatus::InReview)
                ->schema([Textarea::make('note')->maxLength(500)])
                ->action(fn (Quotation $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->approve($record, CrmUi::user(), $data['note'] ?? null), 'Approved', $livewire)),
            Action::make('return')->label('Return for revision')->color('danger')->icon(Heroicon::OutlinedArrowUturnLeft)
                ->authorize(fn () => CrmUi::can(Permission::QuotationsApprove))->visible(fn (Quotation $r) => $r->status === QuotationStatus::InReview)
                ->schema([Textarea::make('note')->required()->maxLength(1000)])
                ->action(fn (Quotation $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->returnForRevision($record, CrmUi::user(), $data['note']), 'Returned', $livewire)),
            Action::make('issue')->label('Record as issued')->icon(Heroicon::OutlinedInboxArrowDown)
                ->authorize(fn () => CrmUi::can(Permission::QuotationsManage))->visible(fn (Quotation $r) => $r->status === QuotationStatus::Approved)
                ->modalDescription('Records that the approved quotation was sent to the client outside the platform.')->requiresConfirmation()
                ->action(fn (Quotation $record, $livewire) => CrmUi::run(fn () => $wf()->issue($record, CrmUi::user()), 'Recorded as issued', $livewire)),
            ActionGroup::make([
                Action::make('accepted')->label('Record acceptance')->authorize(fn () => CrmUi::can(Permission::QuotationsManage))
                    ->visible(fn (Quotation $r) => $r->status === QuotationStatus::Issued)->schema([Textarea::make('note')->label('Written acceptance (who, when)')->required()->maxLength(1000)])
                    ->action(fn (Quotation $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->recordOutcome($record, CrmUi::user(), true, $data['note']), 'Acceptance recorded', $livewire)),
                Action::make('rejected')->label('Record rejection')->authorize(fn () => CrmUi::can(Permission::QuotationsManage))
                    ->visible(fn (Quotation $r) => $r->status === QuotationStatus::Issued)->schema([Textarea::make('note')->label('Reason')->required()->maxLength(1000)])
                    ->action(fn (Quotation $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->recordOutcome($record, CrmUi::user(), false, $data['note']), 'Rejection recorded', $livewire)),
                Action::make('revise')->label('Start a revision')->authorize(fn () => CrmUi::can(Permission::QuotationsManage))
                    ->visible(fn (Quotation $r) => in_array($r->status, [QuotationStatus::Approved, QuotationStatus::Issued], true))->requiresConfirmation()
                    ->action(fn (Quotation $record, $livewire) => CrmUi::run(fn () => $wf()->revise($record, CrmUi::user()), 'Revision started', $livewire)),
                Action::make('withdraw')->label('Withdraw')->color('danger')->authorize(fn () => CrmUi::can(Permission::QuotationsManage))
                    ->visible(fn (Quotation $r) => ! in_array($r->status, [QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Withdrawn, QuotationStatus::Expired], true))
                    ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                    ->action(fn (Quotation $record, array $data, $livewire) => CrmUi::run(fn () => $wf()->withdraw($record, CrmUi::user(), $data['reason']), 'Withdrawn', $livewire)),
                Action::make('versions')->label('Approved versions')->icon(Heroicon::OutlinedClock)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->schema(fn (Quotation $r) => [TextEntry::make('list')->hiddenLabel()->state(new HtmlString(
                        $r->versions()->with(['approver', 'documentVersion'])->get()->map(fn (QuotationVersion $v) => 'v'.$v->version_number.' · approved '.e($v->approved_at->format('j M Y'))
                            .' by '.e($v->approver->name ?? '—').' · '.e($v->snapshot['total'] ?? '').($v->documentVersion ? ' · <a class="underline" target="_blank" href="'
                            .e(route('filament.admin.commercial-files.version', ['uuid' => $v->documentVersion->uuid])).'">PDF</a>' : ''))->implode('<br>') ?: 'None yet'))]),
            ])->label('More')->button()->color('gray'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotations::route('/'),
            'create' => Pages\CreateQuotation::route('/create'),
            'edit' => Pages\EditQuotation::route('/{record}/edit'),
        ];
    }
}
