<?php

namespace App\Filament\Pages\Insights;

use App\Filament\Marketing\MarketingUi;
use App\Filament\Resources\Insights\Articles\ArticleResource;
use App\Filament\Resources\Marketing\EmailCampaigns\EmailCampaignResource;
use App\Filament\Resources\Marketing\LandingPages\LandingPageResource;
use App\Modules\Identity\Permission;
use App\Modules\Insights\ArticleReferences;
use App\Modules\Insights\Enums\ArticleStatus;
use App\Modules\Insights\Models\Article;
use App\Modules\Marketing\Enums\EmailCampaignStatus;
use App\Modules\Marketing\Enums\LandingPageStatus;
use App\Modules\Marketing\Models\EmailCampaign;
use App\Modules\Marketing\Models\LandingPage;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Insights → Content approvals: everything waiting for a reviewer or approver, in one place. */
class ContentApprovals extends Page
{
    protected string $view = 'filament.pages.insights.content-approvals';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::INSIGHTS;

    protected static ?int $navigationSort = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static ?string $slug = 'insights/approvals';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::InsightsReview) || MarketingUi::can(Permission::InsightsApprove)
            || MarketingUi::can(Permission::CampaignsApprove) || MarketingUi::can(Permission::EmailCampaignsApprove);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        return [
            'groups' => [
                ['Articles in review', MarketingUi::can(Permission::InsightsView), Article::query()->with(['author'])->where('status', ArticleStatus::InReview)->oldest('updated_at')->get()
                    ->map(fn (Article $a) => ['title' => $a->title, 'meta' => 'By '.($a->author->display_name ?? '—').' · unverified references: '.ArticleReferences::unverifiedCount($a->references ?? []),
                        'since' => $a->updated_at, 'url' => ArticleResource::getUrl('edit', ['record' => $a])])],
                ['Landing pages awaiting approval', MarketingUi::can(Permission::CampaignsView), LandingPage::query()->where('status', LandingPageStatus::InReview)->get()
                    ->map(fn (LandingPage $p) => ['title' => $p->title, 'meta' => $p->publicPath(), 'since' => $p->updated_at, 'url' => LandingPageResource::getUrl('edit', ['record' => $p])])],
                ['Email campaigns awaiting approval', MarketingUi::can(Permission::CampaignsView), EmailCampaign::query()->where('status', EmailCampaignStatus::InReview)->get()
                    ->map(fn (EmailCampaign $c) => ['title' => $c->name, 'meta' => $c->subject, 'since' => $c->updated_at, 'url' => EmailCampaignResource::getUrl('edit', ['record' => $c])])],
            ],
        ];
    }
}
