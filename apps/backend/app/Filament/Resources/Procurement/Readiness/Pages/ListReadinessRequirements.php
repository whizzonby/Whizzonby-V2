<?php

namespace App\Filament\Resources\Procurement\Readiness\Pages;

use App\Filament\Resources\Procurement\Readiness\ReadinessRequirementResource;
use App\Modules\Procurement\Readiness;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReadinessRequirements extends ListRecords
{
    protected static string $resource = ReadinessRequirementResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /** Internal preparation progress, counted against applicable items only (spec §21). */
    public function getSubheading(): ?string
    {
        $s = app(Readiness::class)->summary();

        return $s['percentage'] === null
            ? 'No items are marked applicable yet.'
            : "Internal preparation progress: {$s['percentage']}% ({$s['verified']} of {$s['applicable']} applicable items verified; {$s['under_assessment']} under assessment). This is not a compliance score or a measure of eligibility for any tender.";
    }
}
