<?php

namespace App\Modules\Marketing\Listeners;

use App\Modules\Analytics\Analytics;
use App\Modules\BusinessDevelopment\Events\MarketingSuppressed;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\Events\EnquiryReceived;
use App\Modules\Marketing\Newsletter;

/** Reactions of the marketing module to events elsewhere. */
class MarketingListeners
{
    /** A CRM opt-out or do-not-contact stops the newsletter for that address too. */
    public function suppressed(MarketingSuppressed $e): void
    {
        app(Newsletter::class)->reflectSuppression($e->email);
    }

    /** Server-confirmed conversion: counted once per enquiry, with its attribution (no personal data). */
    public function enquiryReceived(EnquiryReceived $e): void
    {
        $enquiry = $e->enquiry;
        $touch = $enquiry->attribution['last_touch'] ?? $enquiry->attribution['first_touch'] ?? [];
        app(Analytics::class)->conversion(
            $enquiry->category === EnquiryCategory::Procurement ? 'procurement_enquiry_submitted' : 'enquiry_submitted',
            'enquiry:'.$enquiry->id,
            ['path' => $touch['landing_path'] ?? null] + $touch,
            $enquiry->marketing_campaign_id,
        );
    }
}
