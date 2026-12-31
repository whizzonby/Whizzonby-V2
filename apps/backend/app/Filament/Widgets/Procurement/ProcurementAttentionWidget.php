<?php

namespace App\Filament\Widgets\Procurement;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Procurement\Readiness\ReadinessRequirementResource;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\Applicability;
use App\Modules\Procurement\Enums\ReadinessStatus;
use App\Modules\Procurement\Models\ReadinessRequirement;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Outstanding procurement requirements: applicable readiness items that aren't verified. */
class ProcurementAttentionWidget extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Outstanding procurement requirements';

    public static function canView(): bool
    {
        return ProcurementUi::can(Permission::ProcurementView);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ReadinessRequirement::query()->where('applicability', Applicability::Applicable)
                ->whereNotIn('status', [ReadinessStatus::Verified, ReadinessStatus::NotApplicable])->orderBy('display_order'))
            ->paginated([5])
            ->columns([
                TextColumn::make('title')->wrap()->weight('medium')->description(fn (ReadinessRequirement $r) => $r->category->label()),
                TextColumn::make('status')->badge()->state(fn (ReadinessRequirement $r) => $r->effectiveStatus())
                    ->formatStateUsing(fn (ReadinessStatus $state) => $state->label())
                    ->color(fn (ReadinessStatus $state) => ReadinessRequirementResource::statusColor($state)),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('Unassigned'),
            ])
            ->recordUrl(fn (ReadinessRequirement $r) => ReadinessRequirementResource::getUrl('edit', ['record' => $r]))
            ->emptyStateHeading('Nothing outstanding')
            ->emptyStateDescription('Every applicable readiness item is verified.');
    }
}
