<?php

namespace App\Filament\Resources\Insights\Articles\Pages;

use App\Filament\Resources\Insights\Articles\ArticleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;
}
