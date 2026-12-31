<?php

namespace App\Modules\Enquiries\Events;

use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A genuine (non-spam) enquiry was stored. Other modules react without the Enquiries module
 * depending on them (Sprint 5: the CRM notification centre listens).
 */
class EnquiryReceived
{
    use Dispatchable;

    public function __construct(public readonly Enquiry $enquiry) {}
}
