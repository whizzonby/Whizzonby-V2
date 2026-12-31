<?php

namespace App\Filament\Resources\Crm\Shared;

use App\Modules\BusinessDevelopment\Enums\ActivityType;
use App\Modules\BusinessDevelopment\Models\Activity;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The activity timeline shown on organisations, contacts, leads and opportunities (spec §17).
 * Confidential activities are filtered out for users who may not see them (Activity::visibleTo).
 */
class ActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Activity timeline';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('subject')->required()->maxLength(200)->columnSpanFull(),
            Select::make('type')->options(ActivityType::options())->required()->native(false)->default(ActivityType::Call->value),
            DateTimePicker::make('occurred_at')->label('When')->required()->default(now())->seconds(false),
            TextInput::make('outcome')->maxLength(500)->columnSpanFull(),
            Textarea::make('notes')->rows(4)->maxLength(10000)->columnSpanFull(),
            TextInput::make('next_action')->maxLength(255),
            Toggle::make('is_confidential')->label('Confidential')->helperText('Only you and people allowed to see confidential activities can read it.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->scopes(['visibleTo' => [auth()->user()]])->with('user'))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('When')->dateTime('j M Y, H:i')->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (ActivityType $state) => $state->label())->color('gray'),
                TextColumn::make('subject')->weight('medium')->wrap()->description(fn (Activity $r) => $r->outcome),
                TextColumn::make('user.name')->label('By')->placeholder('—'),
                IconColumn::make('is_confidential')->label('Confidential')->boolean()->trueIcon('heroicon-o-lock-closed')->falseIcon('')->tooltip('Confidential'),
                TextColumn::make('next_action')->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('type')->options(ActivityType::options())])
            ->headerActions([CreateAction::make()->label('Record activity')])
            ->recordActions([EditAction::make()->authorize(fn (Activity $record) => auth()->user()?->can('update', $record))])
            ->emptyStateHeading('No activity recorded')
            ->emptyStateDescription('Calls, meetings, discovery sessions and notes appear here, newest first.');
    }
}
