<?php

namespace App\Filament\Resources\Procurement\InsurancePolicies;

use App\Filament\Procurement\ProcurementUi;
use App\Http\Requests\StoreProcurementEnquiryRequest;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\InsuranceType;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Models\InsurancePolicy;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Procurement → Insurance (spec §20). Private by default: the policy reference and documents
 * are never published, and public disclosure (and separately the coverage amount) needs an
 * explicit, verified approval. No insurance type is assumed to be mandatory.
 */
class InsurancePolicyResource extends Resource
{
    protected static ?string $model = InsurancePolicy::class;

    protected static ?string $slug = 'procurement/insurance';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 9;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'Insurance';

    protected static ?string $modelLabel = 'insurance policy';

    protected static ?string $pluralModelLabel = 'insurance policies';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Record only cover that is actually in place')
                    ->description('Enter amounts exactly as shown on the policy schedule. Never estimate cover. Policy numbers and documents stay private.')
                    ->warning(),
            ]),
            Section::make('Policy')->columns(2)->columnSpanFull()->schema([
                Select::make('insurance_type')->options(InsuranceType::options())->required()->native(false),
                TextInput::make('provider')->label('Insurer')->maxLength(160),
                TextInput::make('policy_reference')->label('Policy reference (private)')->maxLength(120),
                ProcurementUi::responsibleSelect(),
                TextInput::make('coverage_amount')->label('Limit of indemnity')->numeric()->minValue(0)->maxValue(9999999999999)
                    ->helperText('As stated on the schedule. Leave empty if unknown.'),
                Select::make('currency')->options(array_combine(StoreProcurementEnquiryRequest::CURRENCIES, StoreProcurementEnquiryRequest::CURRENCIES))
                    ->native(false)->requiredWith('coverage_amount'),
                Textarea::make('territorial_scope')->maxLength(300)->rows(2)->columnSpanFull(),
                DatePicker::make('start_date'),
                DatePicker::make('expiry_date')->helperText('Renewal reminders are sent before this date. Required for public display.'),
            ]),
            Section::make('Evidence and notes (internal)')->columnSpanFull()->schema([
                ProcurementUi::evidenceUpload('insurance'),
                Textarea::make('internal_notes')->rows(3)->maxLength(4000),
            ]),
            Section::make('Public disclosure')->columns(2)->columnSpanFull()
                ->description('Needs the procurement verification permission. Only the insurance type, insurer, scope, expiry and (if approved) the limit are ever shown.')
                ->schema([
                    Toggle::make('disclosure_approved')->label('Approve public disclosure')->live()
                        ->disabled(fn () => ! ProcurementUi::can(Permission::ProcurementVerify)),
                    Toggle::make('disclose_amount')->label('Also show the limit of indemnity')
                        ->disabled(fn (Get $get) => ! ProcurementUi::can(Permission::ProcurementVerify) || ! $get('disclosure_approved')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('expiry_date')
            ->columns([
                TextColumn::make('insurance_type')->label('Type')->formatStateUsing(fn (InsuranceType $state) => $state->label())->weight('medium')
                    ->description(fn (InsurancePolicy $p) => $p->provider),
                TextColumn::make('coverage_amount')->label('Limit')->placeholder('—')
                    ->formatStateUsing(fn ($state, InsurancePolicy $p) => trim(($p->currency ?? '').' '.number_format((float) $state, 0))),
                ProcurementUi::verificationColumn(),
                TextColumn::make('expiry_date')->label('Expires')->date('j M Y')->placeholder('—')->sortable()
                    ->color(fn (InsurancePolicy $p) => $p->expiry_date?->lt(today()) ? 'danger' : ($p->expiry_date?->lte(today()->addDays(30)) ? 'warning' : null)),
                IconColumn::make('disclosure_approved')->label('Public')->boolean(),
            ])
            ->filters([
                SelectFilter::make('insurance_type')->label('Type')->options(InsuranceType::options()),
                SelectFilter::make('verification_status')->label('Verification')->options(VerificationStatus::options()),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    ProcurementUi::verifyAction(),
                    ProcurementUi::unverifyAction(),
                    ProcurementUi::evidenceDownloadAction('insurance'),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No insurance recorded')
            ->emptyStateDescription('Add policies once cover is in place. Insurance needs are reviewed per tender; none is assumed to be mandatory.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInsurancePolicies::route('/'),
            'create' => Pages\CreateInsurancePolicy::route('/create'),
            'edit' => Pages\EditInsurancePolicy::route('/{record}/edit'),
        ];
    }
}
