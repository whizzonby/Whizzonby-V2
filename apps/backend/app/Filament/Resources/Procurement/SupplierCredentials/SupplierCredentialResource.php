<?php

namespace App\Filament\Resources\Procurement\SupplierCredentials;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\CredentialStatus;
use App\Modules\Procurement\Enums\CredentialType;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Models\SupplierCredential;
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
 * Procurement → Certifications & Credentials (spec §19). Company certifications and
 * individual qualifications are distinguished: an individual qualification can never be made
 * public as company accreditation (enforced in the model).
 */
class SupplierCredentialResource extends Resource
{
    protected static ?string $model = SupplierCredential::class;

    protected static ?string $slug = 'procurement/credentials';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $navigationLabel = 'Certifications & Credentials';

    protected static ?string $modelLabel = 'credential';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Only record credentials that have actually been issued')
                    ->description('A certification appears publicly only when verified, current, held by the company and approved for display. An expired, revoked or withdrawn credential is removed from public pages and capability statements automatically.')
                    ->info(),
            ]),
            Section::make('Credential')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(160)->placeholder('e.g. Cyber Essentials'),
                TextInput::make('issuer')->label('Issuing organisation')->required()->maxLength(160),
                Select::make('credential_type')->options(CredentialType::options())->required()->native(false)->live(),
                Select::make('holder_type')->label('Held by')->options(['company' => 'The company', 'individual' => 'An individual'])
                    ->required()->native(false)->default('company')->live(),
                TextInput::make('holder_name')->label('Individual\'s name')->maxLength(120)
                    ->visible(fn (Get $get) => $get('holder_type') === 'individual')
                    ->helperText('Internal record only. Individual qualifications are never shown as company accreditation.'),
                Textarea::make('scope')->maxLength(600)->rows(2)->columnSpanFull(),
                TextInput::make('reference_number')->maxLength(120),
                TextInput::make('verification_url')->label('Issuer verification link')->url()->rule('starts_with:https://')->maxLength(2048),
                DatePicker::make('issue_date'),
                DatePicker::make('expiry_date')->helperText('Renewal reminders are sent before this date.'),
                Select::make('status')->label('Issuer status')->options(CredentialStatus::options())->required()->native(false)->default(CredentialStatus::Active->value),
                ProcurementUi::responsibleSelect(),
            ]),
            Section::make('Evidence and notes (internal)')->columnSpanFull()->schema([
                ProcurementUi::evidenceUpload('credentials'),
                Textarea::make('internal_notes')->rows(3)->maxLength(4000),
            ]),
            Section::make('Publication')->columnSpanFull()->schema([
                Toggle::make('is_public')->label('Show publicly once verified')
                    ->disabled(fn (Get $get) => ! ProcurementUi::can(Permission::ProcurementVerify) || $get('holder_type') === 'individual'
                        || $get('credential_type') === CredentialType::IndividualQualification->value),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('expiry_date')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (SupplierCredential $c) => $c->issuer),
                TextColumn::make('credential_type')->label('Type')->badge()->color('gray')->formatStateUsing(fn (CredentialType $state) => $state->label()),
                TextColumn::make('holder_type')->label('Held by')->formatStateUsing(fn (string $state, SupplierCredential $c) => $state === 'company' ? 'Company' : 'Individual'.($c->holder_name ? ": {$c->holder_name}" : '')),
                ProcurementUi::verificationColumn(),
                TextColumn::make('expiry_date')->label('Expires')->date('j M Y')->placeholder('No expiry')->sortable()
                    ->color(fn (SupplierCredential $c) => $c->expiry_date?->lt(today()) ? 'danger' : ($c->expiry_date?->lte(today()->addDays(30)) ? 'warning' : null))
                    ->description(fn (SupplierCredential $c) => $c->expiry_date?->lt(today()) ? 'Expired: not shown publicly' : null),
                IconColumn::make('is_public')->label('Public')->boolean(),
            ])
            ->filters([
                SelectFilter::make('credential_type')->label('Type')->options(CredentialType::options()),
                SelectFilter::make('verification_status')->label('Verification')->options(VerificationStatus::options()),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    ProcurementUi::verifyAction(),
                    ProcurementUi::unverifyAction(),
                    ProcurementUi::evidenceDownloadAction('credential'),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No credentials recorded')
            ->emptyStateDescription('Add certifications, accreditations or memberships once they are issued. Nothing is shown publicly until verified.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupplierCredentials::route('/'),
            'create' => Pages\CreateSupplierCredential::route('/create'),
            'edit' => Pages\EditSupplierCredential::route('/{record}/edit'),
        ];
    }
}
