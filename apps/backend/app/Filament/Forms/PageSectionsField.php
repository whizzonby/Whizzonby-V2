<?php

namespace App\Filament\Forms;

use App\Filament\Resources\Services\ServiceResource;
use App\Modules\Content\ContentSections;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\Service;
use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Typed content sections for CMS pages. Each block mirrors a schema in
 * App\Modules\Content\ContentSections, which validates and sanitises everything again on save,
 * so this form is a convenience, not the security boundary.
 */
class PageSectionsField
{
    public static function make(): Builder
    {
        $rich = fn (string $name) => RichEditor::make($name)->required()
            ->toolbarButtons([['bold', 'italic', 'link'], ['h3'], ['bulletList', 'orderedList', 'blockquote'], ['undo', 'redo']]);
        $image = fn (string $name, bool $required) => Select::make($name)->label('Image')
            ->options(fn () => ServiceResource::imageOptions())->searchable()->required($required)
            ->helperText('Public images from the Media library.');
        $safeUrl = fn () => function (string $attribute, mixed $value, Closure $fail) {
            if (filled($value) && ! NavigationItem::isSafeUrl((string) $value)) {
                $fail('Use a site path starting with "/" or a full https:// address.');
            }
        };

        return Builder::make('sections')->label('Content sections')
            ->blocks([
                Block::make('hero')->label(ContentSections::TYPES['hero'])->icon('heroicon-o-rectangle-group')->schema([
                    TextInput::make('heading')->required()->maxLength(160),
                    Textarea::make('text')->maxLength(600)->rows(2),
                    $image('image_id', false),
                ]),
                Block::make('rich_text')->label(ContentSections::TYPES['rich_text'])->icon('heroicon-o-document-text')->schema([
                    TextInput::make('heading')->maxLength(160),
                    $rich('html'),
                ]),
                Block::make('image_text')->label(ContentSections::TYPES['image_text'])->icon('heroicon-o-photo')->schema([
                    TextInput::make('heading')->maxLength(160),
                    $rich('html'),
                    $image('image_id', true),
                    Select::make('image_position')->options(['start' => 'Image on the left', 'end' => 'Image on the right'])->default('start')->required()->native(false),
                ]),
                Block::make('feature_list')->label(ContentSections::TYPES['feature_list'])->icon('heroicon-o-list-bullet')->schema([
                    TextInput::make('heading')->maxLength(160),
                    Textarea::make('intro')->maxLength(600)->rows(2),
                    Repeater::make('items')->schema([
                        TextInput::make('title')->required()->maxLength(120),
                        Textarea::make('text')->maxLength(600)->rows(2),
                    ])->minItems(1)->maxItems(12)->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null),
                ]),
                Block::make('service_overview')->label(ContentSections::TYPES['service_overview'])->icon('heroicon-o-squares-2x2')->schema([
                    TextInput::make('heading')->maxLength(160),
                    Textarea::make('intro')->maxLength(600)->rows(2),
                    Select::make('service_slugs')->label('Services')->multiple()
                        ->options(fn () => Service::query()->orderBy('display_order')->pluck('title', 'slug'))
                        ->helperText('Leave empty to show all published services. Unpublished services are never shown.'),
                ]),
                Block::make('process_steps')->label(ContentSections::TYPES['process_steps'])->icon('heroicon-o-arrow-long-right')->schema([
                    TextInput::make('heading')->maxLength(160),
                    Repeater::make('steps')->schema([
                        TextInput::make('title')->required()->maxLength(120),
                        Textarea::make('text')->maxLength(600)->rows(2),
                    ])->minItems(1)->maxItems(10)->collapsible()->itemLabel(fn (array $state) => $state['title'] ?? null),
                ]),
                Block::make('faq')->label(ContentSections::TYPES['faq'])->icon('heroicon-o-question-mark-circle')->schema([
                    TextInput::make('heading')->maxLength(160),
                    Repeater::make('items')->schema([
                        TextInput::make('question')->required()->maxLength(200),
                        Textarea::make('answer')->required()->maxLength(2000)->rows(3),
                    ])->minItems(1)->maxItems(20)->collapsible()->itemLabel(fn (array $state) => $state['question'] ?? null),
                ]),
                Block::make('cta')->label(ContentSections::TYPES['cta'])->icon('heroicon-o-megaphone')->schema([
                    TextInput::make('heading')->required()->maxLength(160),
                    Textarea::make('text')->maxLength(400)->rows(2),
                    TextInput::make('primary_label')->required()->maxLength(40),
                    TextInput::make('primary_href')->required()->maxLength(2048)->rule($safeUrl())->placeholder('/contact'),
                    TextInput::make('secondary_label')->maxLength(40),
                    TextInput::make('secondary_href')->maxLength(2048)->rule($safeUrl())->requiredWith('secondary_label'),
                ]),
            ])
            ->maxItems(ContentSections::MAX_SECTIONS)
            ->collapsible()->blockNumbers(false)
            ->columnSpanFull();
    }
}
