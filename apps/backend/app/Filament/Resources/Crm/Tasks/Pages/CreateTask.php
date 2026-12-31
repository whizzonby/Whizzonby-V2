<?php

namespace App\Filament\Resources\Crm\Tasks\Pages;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Modules\BusinessDevelopment\TaskService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CreateTask extends CreateRecord
{
    protected static string $resource = TaskResource::class;

    /** Through TaskService, so the reminder deadline is created and the assignee notified. */
    protected function handleRecordCreation(array $data): Model
    {
        // The picker shows the chosen timezone and returns the instant in the app timezone (UTC).
        $data['due_at'] = Carbon::parse((string) $data['due_at'], (string) config('app.timezone'));

        return app(TaskService::class)->create(CrmUi::user(), $data);
    }
}
