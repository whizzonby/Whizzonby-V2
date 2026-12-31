<?php

namespace App\Filament\Pages\Seo;

use App\Filament\Marketing\MarketingUi;
use App\Modules\Audit\AuditLogger;
use App\Modules\Content\Models\Page as CmsPage;
use App\Modules\Content\Models\SeoMetadata;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Permission;
use App\Modules\Insights\Models\Topic;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Seo\SeoAudit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * SEO → Page metadata (spec §40). Every published page with its effective title, description,
 * canonical and indexing. Articles and campaign pages are edited in their own forms, because
 * their metadata goes through review with the content; the rest can be edited here.
 */
class PageMetadata extends Page
{
    /** Models whose metadata may be edited from this screen (an allowlist, never a class from input). */
    private const EDITABLE = ['service' => Service::class, 'page' => CmsPage::class, 'industry' => Industry::class,
        'case_study' => CaseStudy::class, 'product' => Product::class, 'topic' => Topic::class];

    protected string $view = 'filament.pages.seo.page-metadata';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::SEO;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $slug = 'seo/metadata';

    public string $search = '';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::SeoManage);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $keys = array_flip(self::EDITABLE);
        $records = array_map(fn ($r) => $r + ['key' => $keys[$r['model']] ?? null], app(SeoAudit::class)->records());
        if ($this->search !== '') {
            $needle = mb_strtolower($this->search);
            $records = array_values(array_filter($records, fn ($r) => str_contains(mb_strtolower($r['label'].' '.$r['path'].' '.$r['title']), $needle)));
        }

        return ['records' => $records, 'frontend' => rtrim((string) config('whizzonby.frontend_url'), '/')];
    }

    public function editMetadataAction(): Action
    {
        return Action::make('editMetadata')->label('Edit')->link()
            ->authorize(fn () => MarketingUi::can(Permission::SeoManage))
            ->modalHeading('Edit search and sharing metadata')
            ->fillForm(function (array $arguments) {
                $seo = $this->resolve($arguments)->getRelationValue('seo');

                return $seo ? $seo->only(['meta_title', 'meta_description', 'canonical_url', 'robots', 'og_title', 'og_description', 'og_image_id', 'review_on', 'sitemap_include'])
                    : ['sitemap_include' => true];
            })
            ->schema([
                TextInput::make('meta_title')->label('Search title')->maxLength(70)->helperText('Up to 70 characters. Empty uses the page title.'),
                Textarea::make('meta_description')->label('Search description')->rows(3)->maxLength(170)->helperText('Up to 170 characters. Empty uses the summary.'),
                TextInput::make('canonical_url')->label('Canonical URL')->url()->maxLength(2048)->rule('starts_with:https://')->helperText('Only when this page duplicates another. Leave empty normally.'),
                Select::make('robots')->label('Indexing')->options(['' => 'Index (default)', 'noindex' => 'Do not index', 'noindex, nofollow' => 'Do not index or follow links'])->native(false),
                Toggle::make('sitemap_include')->label('Include in sitemap')->default(true),
                TextInput::make('og_title')->label('Sharing title')->maxLength(90),
                Textarea::make('og_description')->label('Sharing description')->rows(2)->maxLength(200),
                MarketingUi::mediaSelect('og_image_id', 'Sharing image (1200 × 630)'),
                DatePicker::make('review_on')->label('Review content on')->native(false)->displayFormat('j M Y'),
            ])
            ->action(function (array $data, array $arguments) {
                $model = $this->resolve($arguments);
                $data['robots'] = ($data['robots'] ?? '') === '' ? null : $data['robots'];
                $owner = ['seoable_type' => $model->getMorphClass(), 'seoable_id' => $model->getKey()];
                $seo = SeoMetadata::query()->where($owner)->first() ?? (new SeoMetadata)->forceFill($owner);
                $seo->fill($data)->save();
                app(AuditLogger::class)->record('seo.metadata_updated', $model, 'Search metadata updated for '.$model->getAttribute('slug'));
                Notification::make()->title('Metadata saved')->success()->send();
            });
    }

    /** @param array<string,mixed> $arguments */
    private function resolve(array $arguments): Model
    {
        $class = self::EDITABLE[$arguments['key'] ?? ''] ?? abort(404);

        /** @var Model */
        return $class::query()->findOrFail((int) ($arguments['id'] ?? 0));
    }
}
