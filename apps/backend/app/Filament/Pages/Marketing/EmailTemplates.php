<?php

namespace App\Filament\Pages\Marketing;

use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\EmailContent;
use App\Modules\Marketing\Mail\CampaignMail;
use App\Modules\Marketing\Mail\NewsletterConfirmationMail;
use App\Modules\Marketing\Mail\SubscriptionConfirmedMail;
use App\Modules\Marketing\Models\EmailCampaign;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Marketing → Email templates (spec §27). The six designs, previewed with sample text. Templates
 * live in code (reviewed like any other change); campaigns choose one and supply the words.
 */
class EmailTemplates extends Page
{
    protected string $view = 'filament.pages.marketing.email-templates';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 45;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $slug = 'marketing/email-templates';

    public string $selected = 'newsletter_confirmation';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::CampaignsView);
    }

    /** @return array<string,string> */
    public static function templates(): array
    {
        return ['newsletter_confirmation' => 'Newsletter confirmation (double opt-in)', 'subscription_confirmed' => 'Subscription confirmation']
            + EmailContent::TEMPLATES;
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $key = array_key_exists($this->selected, self::templates()) ? $this->selected : 'newsletter_confirmation';

        return ['templates' => self::templates(), 'html' => $this->renderTemplate($key), 'key' => $key];
    }

    private function renderTemplate(string $key): string
    {
        $sample = str_repeat('x', 48);
        if ($key === 'newsletter_confirmation') {
            return (new NewsletterConfirmationMail($sample, 'Sam'))->render();
        }
        if ($key === 'subscription_confirmed') {
            return (new SubscriptionConfirmedMail($sample, 'Sam'))->render();
        }
        $c = new EmailCampaign;
        $c->forceFill(['name' => 'Sample', 'kind' => 'newsletter', 'template' => $key, 'subject' => 'Sample: '.EmailContent::TEMPLATES[$key],
            'preview_text' => 'Sample preview text', 'sender_name' => 'Whizzonby', 'content' => [
                'intro' => 'Sample introduction. <strong>Campaign text goes here</strong>, written for the audience and reviewed before sending.',
                'sections' => [['heading' => 'Sample section heading', 'html' => 'Sections are short and specific. Every link points to this website.']],
                'cta' => ['label' => 'Discuss your project', 'path' => '/contact'], 'closing' => 'Sample closing line.',
            ]]);
        $articles = [['title' => 'Sample article title', 'summary' => 'Article cards come only from published Insights articles.',
            'topic' => 'Cloud and DevOps', 'reading_minutes' => 6, 'url' => rtrim((string) config('whizzonby.frontend_url'), '/').'/insights']];

        return (new CampaignMail($c, $articles, $sample, 'Sam'))->render();
    }
}
