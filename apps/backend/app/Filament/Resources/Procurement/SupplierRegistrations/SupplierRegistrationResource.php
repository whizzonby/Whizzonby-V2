<?php

namespace App\Filament\Resources\Procurement\SupplierRegistrations;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\RegistrationStatus;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Models\SupplierRegistration;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Procurement → Supplier Registrations (spec §18). Records the state of registrations on
 * procurement platforms; it never stores portal passwords and never creates external accounts.
 * A registration is shown publicly only when Registered, verified, current and marked public.
 */
class SupplierRegistrationResource extends Resource
{
    protected static ?string $model = SupplierRegistration::class;

    protected static ?string $slug = 'procurement/supplier-registrations';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'Supplier Registrations';

    protected static ?string $modelLabel = 'supplier registration';

    protected static ?string $recordTitleAttribute = 'platform_name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Never store passwords or login details here')
                    ->description('Record the registration\'s status and identifiers only. Portal credentials belong in the company password manager. Registering on a platform does not by itself make the company eligible for any procurement.')
                    ->warning(),
            ]),
            Section::make('Platform')->columns(2)->columnSpanFull()->schema([
                TextInput::make('platform_name')->required()->maxLength(160)->placeholder('e.g. Central Digital Platform (Find a Tender)'),
                TextInput::make('official_url')->label('Official website')->url()->maxLength(2048)->rule('starts_with:https://'),
                TextInput::make('jurisdiction')->maxLength(120)->placeholder('e.g. England, Wales and Northern Ireland'),
                TextInput::make('registration_type')->maxLength(120)->placeholder('e.g. Supplier registration, Basic level'),
            ]),
            Section::make('Status')->columns(3)->columnSpanFull()->schema([
                Select::make('status')->options(RegistrationStatus::options())->required()->native(false)->default(RegistrationStatus::NotStarted->value),
                TextInput::make('supplier_identifier')->label('Supplier identifier')->maxLength(120)
                    ->helperText('Private unless "Show identifier publicly" is approved.'),
                ProcurementUi::responsibleSelect(),
                DatePicker::make('registration_date'),
                DatePicker::make('renewal_date')->helperText('Reminders are sent before this date.'),
                DatePicker::make('expiry_date'),
            ]),
            Section::make('Evidence and notes (internal)')->columnSpanFull()->schema([
                ProcurementUi::evidenceUpload('registrations'),
                Textarea::make('internal_notes')->rows(3)->maxLength(4000),
            ]),
            Section::make('Publication')->columns(2)->columnSpanFull()
                ->description('Needs the procurement verification permission. Shown on the supplier profile only when Registered and verified.')
                ->schema([
                    Toggle::make('is_public')->label('Show this registration publicly')
                        ->disabled(fn () => ! ProcurementUi::can(Permission::ProcurementVerify)),
                    Toggle::make('show_identifier')->label('Show identifier publicly')
                        ->disabled(fn () => ! ProcurementUi::can(Permission::ProcurementVerify)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('platform_name')
            ->columns([
                TextColumn::make('platform_name')->label('Platform')->searchable()->weight('medium')->description(fn (SupplierRegistration $r) => $r->jurisdiction),
                TextColumn::make('status')->badge()->formatStateUsing(fn (RegistrationStatus $state) => $state->label())
                    ->color(fn (RegistrationStatus $state) => match ($state) {
                        RegistrationStatus::Registered => 'success',
                        RegistrationStatus::Expired, RegistrationStatus::Rejected => 'danger',
                        RegistrationStatus::Submitted, RegistrationStatus::UnderReview, RegistrationStatus::InPreparation => 'warning',
                        default => 'gray',
                    }),
                ProcurementUi::verificationColumn(),
                IconColumn::make('is_public')->label('Public')->boolean(),
                TextColumn::make('renewal_date')->label('Renewal')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(RegistrationStatus::options()),
                SelectFilter::make('verification_status')->label('Verification')->options(VerificationStatus::options()),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    ProcurementUi::verifyAction(),
                    ProcurementUi::unverifyAction(),
                    ProcurementUi::evidenceDownloadAction('registration'),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No registrations recorded')
            ->emptyStateDescription('Record each procurement platform you are registering on, or have decided is not applicable. Nothing here is public until it is registered, verified and approved for display.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupplierRegistrations::route('/'),
            'create' => Pages\CreateSupplierRegistration::route('/create'),
            'edit' => Pages\EditSupplierRegistration::route('/{record}/edit'),
        ];
    }
}
