<?php

namespace App\Filament\Resources\Marketing\Campaigns;

use App\Filament\Crm\CrmUi;
use App\Filament\Marketing\GatedByPermission;
use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\Enums\CampaignStatus;
use App\Modules\Marketing\Enums\Channel;
use App\Modules\Marketing\MarketingWorkflow;
use App\Modules\Marketing\Models\Campaign;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Marketing → Campaigns (spec §25). Internal planning and attribution records. Nothing here runs
 * adverts, posts on social media or spends money.
 */
class CampaignResource extends Resource
{
    use GatedByPermission;

    protected static ?string $model = Campaign::class;

    protected static ?string $slug = 'marketing/campaigns';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $recordTitleAttribute = 'name';

    protected static function viewPermission(): Permission
    {
        return Permission::CampaignsView;
    }

    protected static function managePermission(): Permission
    {
        return Permission::CampaignsManage;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpanFull()->schema([
                Callout::make('Tracking only')->info()->description('A campaign record groups landing pages, emails and attribution. It never posts, advertises or spends money on its own.'),
            ]),
            Section::make('Campaign')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(160)->columnSpanFull(),
                TextInput::make('slug')->label('Tracking identifier')->maxLength(120)->helperText('Used as utm_campaign. Lower case, hyphens.'),
                Select::make('channel')->options(Channel::options())->required()->native(false),
                Textarea::make('objective')->rows(2)->maxLength(1000)->columnSpanFull(),
                TextInput::make('audience')->maxLength(300)->columnSpanFull(),
                Select::make('services')->relationship('services', 'title')->multiple()->preload(),
                Select::make('industries')->relationship('industries', 'title')->multiple()->preload(),
                Textarea::make('notes')->rows(3)->columnSpanFull()->helperText('Internal only.'),
            ]),
            Section::make('Plan')->columnSpan(1)->schema([
                DatePicker::make('starts_on'),
                DatePicker::make('ends_on')->afterOrEqual('starts_on'),
                TextInput::make('budget')->numeric()->minValue(0)->helperText('Optional. Used for cost per enquiry only when real spend and outcomes exist.'),
                Select::make('budget_currency')->options(array_combine(CrmUi::currencies(), CrmUi::currencies()))->native(false),
                CrmUi::userSelect('owner_id', 'Responsible', Permission::CampaignsView)->default(fn () => auth()->id()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')->columns([
            TextColumn::make('name')->weight('medium')->searchable()->description(fn (Campaign $r) => $r->slug),
            TextColumn::make('channel')->formatStateUsing(fn (Channel $state) => $state->label()),
            TextColumn::make('status')->badge()->formatStateUsing(fn (CampaignStatus $state) => $state->label())->color(fn (CampaignStatus $state) => $state->color()),
            TextColumn::make('starts_on')->label('Runs')->state(fn (Campaign $r) => trim(($r->starts_on?->format('j M Y') ?? '').' – '.($r->ends_on?->format('j M Y') ?? ''), ' –') ?: null)->placeholder('Not set'),
            TextColumn::make('owner.name')->label('Responsible')->placeholder('—'),
        ])->filters([SelectFilter::make('status')->options(CampaignStatus::options()), SelectFilter::make('channel')->options(Channel::options())])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No campaigns')->emptyStateDescription('Create a campaign to group a landing page, emails and attribution.');
    }

    /** @return list<Action> */
    public static function statusActions(): array
    {
        $actions = [];
        foreach (CampaignStatus::cases() as $to) {
            $actions[] = Action::make('to_'.$to->value)->label($to->label())->color($to->color())
                ->visible(fn (Campaign $record) => in_array($to, $record->status->next(), true)
                    && MarketingUi::can(in_array($to, [CampaignStatus::Approved, CampaignStatus::Active], true) ? Permission::CampaignsApprove : Permission::CampaignsManage))
                ->requiresConfirmation()
                ->action(fn (Campaign $record, $livewire) => MarketingUi::run(fn () => app(MarketingWorkflow::class)->moveCampaign($record, MarketingUi::user(), $to), "Campaign {$to->label()}", $livewire));
        }

        return $actions;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCampaigns::route('/'),
            'create' => Pages\CreateCampaign::route('/create'),
            'edit' => Pages\EditCampaign::route('/{record}/edit'),
        ];
    }
}
