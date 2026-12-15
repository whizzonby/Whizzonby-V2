<?php

namespace App\Filament\Resources\MediaAssets\Pages;

use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Modules\Content\MediaUploader;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class CreateMediaAsset extends CreateRecord
{
    protected static string $resource = MediaAssetResource::class;

    /** @param array<string,mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $file = $data['file'] ?? null;
        if (is_array($file)) {
            $file = reset($file);
        }
        abort_unless($file instanceof TemporaryUploadedFile, 422);

        return app(MediaUploader::class)->store($file, $data);
    }
}
