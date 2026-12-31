<?php

namespace App\Filament\Resources\Commercial\TaxRates;

use App\Filament\Crm\CrmUi;
use App\Modules\Audit\AuditLogger;
use App\Modules\Commercial\Models\TaxRate;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Commercial Management → Tax Rates (spec §26). No rate exists by default and UK VAT is never
 * assumed. A rate must be approved by someone with commercial.tax_rates.approve before any
 * quotation can use it; changing the rate removes the approval.
 */
class TaxRateResource extends Resource
{
    protected static ?string $model = TaxRate::class;

    protected static ?string $slug = 'commercial/tax-rates';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::COMMERCIAL;

    protected static ?int $navigationSort = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Callout::make('Only configure taxes the company is actually registered for')
                    ->description('For example, VAT applies only if the company is VAT-registered. Check with the accountant before approving a rate.')->warning(),
                TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. UK VAT standard rate'),
                TextInput::make('rate')->label('Rate (%)')->required()->numeric()->minValue(0)->maxValue(100),
                TextInput::make('jurisdiction')->required()->maxLength(120),
                Textarea::make('description')->rows(2)->maxLength(500),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('medium'),
            TextColumn::make('rate')->suffix('%'),
            TextColumn::make('jurisdiction'),
            TextColumn::make('approved_at')->label('Approved')->dateTime('j M Y')->placeholder('Not approved: cannot be used')
                ->description(fn (TaxRate $r) => $r->approver?->name),
            IconColumn::make('is_active')->label('Active')->boolean(),
        ])->recordActions([
            Action::make('approve')->label('Approve for use')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->authorize(fn () => CrmUi::can(Permission::TaxRatesApprove))->visible(fn (TaxRate $r) => $r->approved_at === null)
                ->schema([Checkbox::make('confirm')->label('I confirm the company is registered for this tax and the rate is correct')->accepted()])
                ->action(function (TaxRate $record) {
                    $record->forceFill(['approved_by' => auth()->id(), 'approved_at' => now()])->save();
                    app(AuditLogger::class)->record('tax_rate.approved', $record, $record->label());
                }),
            EditAction::make(),
        ])->emptyStateHeading('No tax rates configured')
            ->emptyStateDescription('Quotations apply no tax until an approved rate exists. Nothing assumes UK VAT.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTaxRates::route('/'),
            'create' => Pages\CreateTaxRate::route('/create'),
            'edit' => Pages\EditTaxRate::route('/{record}/edit'),
        ];
    }
}
