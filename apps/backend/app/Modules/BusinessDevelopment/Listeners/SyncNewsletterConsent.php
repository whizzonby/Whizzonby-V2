<?php

namespace App\Modules\BusinessDevelopment\Listeners;

use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Marketing\Events\NewsletterConsentChanged;

/**
 * Keeps CRM contacts consistent with newsletter consent (spec §24, ADR-049). A confirmed double
 * opt-in marks a matching contact as opted in only if nothing restricts them (no opt-out, no
 * do-not-contact, no suppression). An unsubscribe always marks them opted out. Restrictions win.
 */
class SyncNewsletterConsent
{
    public function handle(NewsletterConsentChanged $e): void
    {
        $contacts = Contact::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($e->email))])->get();
        foreach ($contacts as $c) {
            if (! $e->consented) {
                if ($c->marketing_status !== MarketingStatus::OptedOut) {
                    $c->forceFill(['marketing_status' => MarketingStatus::OptedOut, 'marketing_status_at' => now()])->save();
                }

                continue;
            }
            $restricted = $c->marketing_status === MarketingStatus::OptedOut || $c->do_not_contact || Suppression::blocks($c->email, 'marketing');
            if (! $restricted && $c->marketing_status !== MarketingStatus::OptedIn) {
                $c->forceFill(['marketing_status' => MarketingStatus::OptedIn, 'marketing_status_at' => now()])->save();
            }
        }
    }
}
