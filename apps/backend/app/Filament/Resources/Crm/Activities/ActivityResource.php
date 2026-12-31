<?php

namespace App\Filament\Resources\Crm\Activities;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Enums\ActivityType;
use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Opportunity as Tender;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Business Development → Activities (spec §17). One timeline across organisations, contacts,
 * leads, opportunities and tenders. Confidential activities are hidden from users without the
 * confidential permission (author excepted). Not globally searchable, so notes never leak there.
 */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'business-development/activities';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 60;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Activity')->columnSpan(2)->columns(2)->schema([
                TextInput::make('subject')->required()->maxLength(200)->columnSpanFull(),
                Select::make('type')->options(ActivityType::options())->required()->native(false)->default(ActivityType::Call->value),
                DateTimePicker::make('occurred_at')->label('When')->required()->default(now())->seconds(false),
                TextInput::make('outcome')->maxLength(500)->columnSpanFull(),
                Textarea::make('notes')->rows(5)->maxLength(10000)->columnSpanFull(),
                TextInput::make('next_action')->maxLength(255),
                Toggle::make('is_confidential')->label('Confidential'),
            ]),
            Section::make('Related to')->columnSpan(1)->schema([
                CrmUi::organisationSelect(),
                CrmUi::contactSelect(),
                Select::make('lead_id')->label('Lead')->native(false)->searchable()->nullable()
                    ->options(fn () => Lead::query()->latest()->limit(100)->get()->mapWithKeys(fn (Lead $l) => [$l->id => "{$l->reference} {$l->title}"])),
                Select::make('commercial_opportunity_id')->label('Opportunity')->native(false)->searchable()->nullable()
                    ->options(fn () => CommercialOpportunity::query()->latest()->limit(100)->get()->mapWithKeys(fn ($o) => [$o->id => "{$o->reference} {$o->title}"])),
                Select::make('procurement_opportunity_id')->label('Tender')->native(false)->searchable()->nullable()
                    ->visible(fn () => CrmUi::can(Permission::OpportunitiesView))
                    ->options(fn () => Tender::query()->latest()->limit(100)->get()->mapWithKeys(fn ($t) => [$t->id => "{$t->reference} {$t->title}"])),
                CrmUi::userSelect('user_id', 'Responsible', Permission::CrmActivitiesView)->default(fn () => auth()->id()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->scopes(['visibleTo' => [auth()->user()]])->with(['user', 'organisation', 'contact', 'opportunity']))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('When')->dateTime('j M Y, H:i')->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (ActivityType $state) => $state->label())->color('gray'),
                TextColumn::make('subject')->searchable()->wrap()->weight('medium')->description(fn (Activity $r) => $r->outcome),
                TextColumn::make('related')->state(fn (Activity $r) => array_values(array_filter([$r->organisation?->name, $r->contact?->full_name, $r->opportunity?->reference])))
                    ->listWithLineBreaks()->placeholder('—'),
                TextColumn::make('user.name')->label('Responsible')->placeholder('—'),
                IconColumn::make('is_confidential')->label('Confidential')->boolean()->trueIcon('heroicon-o-lock-closed')->falseIcon(''),
            ])
            ->filters([
                SelectFilter::make('type')->options(ActivityType::options()),
                SelectFilter::make('user_id')->label('Responsible')->relationship('user', 'name'),
                Filter::make('mine')->label('My activities')->toggle()->query(fn (Builder $query) => $query->where('user_id', auth()->id())),
                Filter::make('occurred')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($w, $v) => $w->whereDate('occurred_at', '>=', $v))
                        ->when($data['until'] ?? null, fn ($w, $v) => $w->whereDate('occurred_at', '<=', $v))),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No activities yet')
            ->emptyStateDescription('Record calls, meetings, discovery sessions and notes to build the interaction history.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivities::route('/'),
            'create' => Pages\CreateActivity::route('/create'),
            'edit' => Pages\EditActivity::route('/{record}/edit'),
        ];
    }
}
