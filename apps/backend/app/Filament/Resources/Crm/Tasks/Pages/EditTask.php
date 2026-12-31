<?php

namespace App\Filament\Resources\Crm\Tasks\Pages;

use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\TaskService;
use Filament\Resources\Pages\EditRecord;

class EditTask extends EditRecord
{
    protected static string $resource = TaskResource::class;

    /** Keeps the reminder deadline in step with a changed due time, timezone or assignee. */
    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if ($record instanceof CrmTask) {
            app(TaskService::class)->sync($record);
        }
    }
}
