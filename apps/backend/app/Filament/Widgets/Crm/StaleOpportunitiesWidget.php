<?php

namespace App\Filament\Widgets\Crm;

use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\Identity\Permission;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Open opportunities whose next action is missing or overdue: the ones that need attention. */
class StaleOpportunitiesWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Opportunities needing a next step';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::CrmOpportunitiesView->value);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CommercialOpportunity::query()->open()->with('organisation')
                ->where(fn ($q) => $q->whereNull('next_action_on')->orWhereDate('next_action_on', '<', today()))->orderBy('updated_at'))
            ->paginated([5])
            ->columns([
                TextColumn::make('reference')->weight('medium'),
                TextColumn::make('title')->wrap()->description(fn (CommercialOpportunity $o) => $o->organisation?->name),
                TextColumn::make('stage')->badge()->formatStateUsing(fn (PipelineStage $state) => $state->label())->color(fn (PipelineStage $state) => $state->color()),
                TextColumn::make('next_action_on')->label('Next action by')->date('j M Y')->placeholder('Not set')->color('danger'),
            ])
            ->recordUrl(fn (CommercialOpportunity $o) => OpportunityResource::getUrl('view', ['record' => $o]))
            ->emptyStateHeading('Every open opportunity has a current next step');
    }
}
