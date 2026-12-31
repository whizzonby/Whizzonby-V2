<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Middleware\ResolveClientIp;
use App\Http\Requests\StoreEnquiryRequest;
use App\Http\Responses\ApiResponse;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Marketing\Attribution;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class EnquiryController
{
    public function store(StoreEnquiryRequest $request, EnquiryService $service): JsonResponse
    {
        $data = $request->safe()->except(['website', 'form_elapsed_ms', 'privacy_acknowledged']);

        $spamReason = null;
        if (filled($request->validated('website'))) {
            $spamReason = 'honeypot';
        } elseif (($elapsed = $request->validated('form_elapsed_ms')) !== null
            && $elapsed < config('whizzonby.enquiries.min_fill_seconds') * 1000) {
            $spamReason = 'too_fast';
        }

        $ip = (string) $request->attributes->get(ResolveClientIp::ATTRIBUTE, $request->ip());

        try {
            // Sprint 6: attribution is stored in the same transaction (Marketing owns the rules).
            $result = $service->submit($data, ResolveClientIp::hash($ip), $spamReason,
                fn (Enquiry $e) => app(Attribution::class)->apply($e, $request->validated()));
        } catch (Throwable $e) {
            Log::error('Enquiry could not be stored', ['exception' => $e::class]);

            return ApiResponse::error('server_error', 'Your enquiry could not be sent. Please try again later.', 500);
        }

        // The same response shape for new, duplicate and spam submissions: nothing internal
        // (database id, status, spam classification) is revealed.
        return ApiResponse::ok(['reference' => $result['reference']], status: $result['duplicate'] ? 200 : 201)
            ->header('Cache-Control', 'no-store');
    }
}
