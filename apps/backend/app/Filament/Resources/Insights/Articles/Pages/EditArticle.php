<?php

namespace App\Filament\Resources\Insights\Articles\Pages;

use App\Filament\Resources\Insights\Articles\ArticleResource;
use App\Modules\Insights\ArticleBody;
use Filament\Resources\Pages\EditRecord;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return ArticleResource::workflowActions();
    }

    /** Stored blocks are flat; the block editor works with {type, data}. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['body'] = ArticleBody::toEditor($data['body'] ?? []);

        return $data;
    }
}
