<?php

namespace App\Filament\Resources\Crm\Partnerships;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\Enums\PartnershipStatus;
use App\Modules\BusinessDevelopment\Enums\PartnershipType;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\BusinessDevelopment\PartnershipWorkflow;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Partnerships → Partner Organisations (spec §21). Partnerships hang off the organisation register.
 * "Active" needs the approval permission and written evidence; partner logos or claims are never
 * published from here.
 */
class PartnershipResource extends Resource
{
    protected static ?string $model = Partnership::class;

    protected static ?string $slug = 'partnerships/partners';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::PARTNERSHIPS;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Partner Organisations';

    protected static ?string $modelLabel = 'partnership';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Partnership')->columnSpan(2)->columns(2)->schema([
                CrmUi::organisationSelect()->required(),
                Select::make('partnership_type')->options(PartnershipType::options())->required()->native(false),
                Select::make('services')->relationship('services', 'title', fn ($query) => $query->published()->orderBy('display_order'))->multiple()->preload()->columnSpanFull(),
                TextInput::make('geographic_markets')->maxLength(500)->columnSpanFull(),
                Textarea::make('collaboration_areas')->label('Potential collaboration areas')->rows(3)->maxLength(5000)->columnSpanFull(),
            ]),
            Section::make('Management')->columnSpan(1)->schema([
                CrmUi::userSelect('owner_id', 'Relationship owner', Permission::PartnershipsView),
                DatePicker::make('review_on')->label('Next review')->helperText('A reminder is sent before this date.'),
                Textarea::make('notes')->label('Internal notes')->rows(4)->maxLength(10000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation', 'owner'])->withCount('opportunities'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('organisation.name')->label('Partner')->searchable()->weight('medium'),
                TextColumn::make('partnership_type')->label('Type')->formatStateUsing(fn (PartnershipType $state) => $state->label()),
                TextColumn::make('status')->badge()->formatStateUsing(fn (PartnershipStatus $state) => $state->label())->color(fn (PartnershipStatus $state) => $state->color()),
                TextColumn::make('opportunities_count')->label('Collaboration opportunities')->alignEnd(),
                TextColumn::make('review_on')->label('Next review')->date('j M Y')->placeholder('—'),
                TextColumn::make('owner.name')->label('Owner')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(PartnershipStatus::options()), SelectFilter::make('partnership_type')->options(PartnershipType::options())])
            ->recordActions([self::moveAction(), self::activateAction(), EditAction::make()])
            ->emptyStateHeading('No partnerships recorded')
            ->emptyStateDescription('Record potential and active partners. Nothing here is published.');
    }

    public static function moveAction(): Action
    {
        return Action::make('move')->label('Change status')->icon(Heroicon::OutlinedArrowPath)->color('gray')
            ->authorize(fn () => CrmUi::can(Permission::PartnershipsManage))
            ->schema([
                Select::make('status')->required()->native(false)->options(collect(PartnershipStatus::cases())->reject(fn ($s) => $s === PartnershipStatus::Active)
                    ->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
                Textarea::make('note')->maxLength(500),
            ])
            ->action(fn (Partnership $record, array $data, $livewire) => CrmUi::run(fn () => app(PartnershipWorkflow::class)
                ->move($record, CrmUi::user(), PartnershipStatus::from($data['status']), $data['note'] ?? null), 'Status updated', $livewire));
    }

    public static function activateAction(): Action
    {
        return Action::make('activate')->label('Approve as active')->icon(Heroicon::OutlinedCheckBadge)->color('success')
            ->authorize(fn () => CrmUi::can(Permission::PartnershipsApprove))
            ->visible(fn (Partnership $r) => $r->status !== PartnershipStatus::Active)
            ->modalDescription('An active partnership needs evidence: a signed agreement, or documented mutual agreement with date and signatories.')
            ->schema([Textarea::make('evidence')->required()->minLength(10)->maxLength(2000)])
            ->action(fn (Partnership $record, array $data, $livewire) => CrmUi::run(fn () => app(PartnershipWorkflow::class)->activate($record, CrmUi::user(), $data['evidence']), 'Partnership approved as active', $livewire));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPartnerships::route('/'),
            'create' => Pages\CreatePartnership::route('/create'),
            'edit' => Pages\EditPartnership::route('/{record}/edit'),
        ];
    }

    public static function opportunitiesUrl(): string
    {
        return OpportunityResource::getUrl('index');
    }
}
