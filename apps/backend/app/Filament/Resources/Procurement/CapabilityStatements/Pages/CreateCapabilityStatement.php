<?php

namespace App\Filament\Resources\Procurement\CapabilityStatements\Pages;

use App\Filament\Resources\Procurement\CapabilityStatements\CapabilityStatementResource;
use App\Modules\Content\Models\Service;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Procurement\Models\CapabilityStatement;
use Filament\Resources\Pages\CreateRecord;

/**
 * @property CapabilityStatement $record
 */
class CreateCapabilityStatement extends CreateRecord
{
    protected static string $resource = CapabilityStatementResource::class;

    /** Starts from the template's suggested published services and industries when none were chosen. */
    protected function afterCreate(): void
    {
        $template = $this->record->template;
        if ($this->record->services()->doesntExist()) {
            $ids = Service::query()->published()->whereIn('slug', $template->default_service_slugs ?? [])->pluck('id');
            $this->record->services()->sync($ids->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
        }
        if ($this->record->industries()->doesntExist()) {
            $ids = Industry::query()->published()->whereIn('slug', $template->default_industry_slugs ?? [])->pluck('id');
            $this->record->industries()->sync($ids->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
        }
    }
}
