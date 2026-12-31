<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Middleware\ResolveClientIp;
use App\Http\Requests\StoreDocumentRequestRequest;
use App\Http\Requests\StoreProcurementEnquiryRequest;
use App\Http\Responses\ApiResponse;
use App\Modules\Analytics\Analytics;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryService;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Marketing\Attribution;
use App\Modules\Procurement\AccessService;
use App\Modules\Procurement\DocumentRequestService;
use App\Modules\Procurement\Models\AccessGrant;
use App\Modules\Procurement\Models\DocumentDownload;
use App\Modules\Procurement\Models\EnquiryProcurementDetail;
use App\Modules\Procurement\PublicProcurement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Public procurement API (spec §37). Read endpoints return allowlisted, approved data only
 * (see PublicProcurement). Restricted-document access endpoints require the internal token, so
 * only the Next.js server can redeem access links; every failure is a uniform 404.
 */
class ProcurementController
{
    private const CACHE = 'public, max-age=60, s-maxage=300';

    private const NO_STORE = 'private, no-store, max-age=0';

    public function overview(PublicProcurement $p): JsonResponse
    {
        return ApiResponse::ok($p->overview())->header('Cache-Control', self::CACHE);
    }

    public function profile(PublicProcurement $p): JsonResponse
    {
        $profile = $p->profile();
        if (! $profile['available']) {
            return $this->notFound();
        }

        return ApiResponse::ok($profile)->header('Cache-Control', self::CACHE);
    }

    public function capabilities(PublicProcurement $p): JsonResponse
    {
        return ApiResponse::ok($p->capabilities())->header('Cache-Control', self::CACHE);
    }

    public function documents(PublicProcurement $p): JsonResponse
    {
        return ApiResponse::ok($p->documents())->header('Cache-Control', self::CACHE);
    }

    public function document(PublicProcurement $p, string $slug): JsonResponse
    {
        $doc = $this->validSlug($slug) ? $p->document($slug) : null;

        return $doc === null ? $this->notFound() : ApiResponse::ok($doc)->header('Cache-Control', self::CACHE);
    }

    /** Public download of a Public-visibility document. Checked against the database on every request. */
    public function file(PublicProcurement $p, string $slug): Response
    {
        $version = $this->validSlug($slug) ? $p->downloadableVersion($slug) : null;
        if ($version === null) {
            return $this->notFound();
        }
        DocumentDownload::query()->create(['procurement_document_version_id' => $version->id, 'channel' => 'public', 'downloaded_at' => now()]);
        app(Analytics::class)->conversion('public_document_download', '', ['path' => '/procurement/documents', 'subject' => $slug]);

        $response = AccessService::stream($version);
        // Public documents may be cached briefly by the browser, never by shared caches, so a
        // withdrawal takes effect immediately for new requests.
        $response->headers->set('Cache-Control', 'private, max-age=300');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function compliance(PublicProcurement $p): JsonResponse
    {
        $data = $p->compliance();

        return $data['available'] ? ApiResponse::ok($data)->header('Cache-Control', self::CACHE) : $this->notFound();
    }

    public function storeEnquiry(StoreProcurementEnquiryRequest $request, EnquiryService $enquiries): JsonResponse
    {
        $v = $request->validated();
        $spamReason = $this->spamReason($request);
        $data = [
            'full_name' => $v['full_name'],
            'email' => $v['email'],
            'organisation' => $v['organisation'],
            'country' => $v['country'],
            'category' => EnquiryCategory::Procurement->value,
            'description' => $v['description'],
            'source' => 'procurement_enquiry',
        ];

        try {
            $result = $enquiries->submit($data, $this->ipHash($request), $spamReason, function (Enquiry $e) use ($v) {
                app(Attribution::class)->apply($e, $v);
                $detail = new EnquiryProcurementDetail;
                $detail->forceFill([
                    'enquiry_id' => $e->id,
                    'organisation_type' => $v['organisation_type'],
                    'job_title' => $v['job_title'] ?? null,
                    'requirement_type' => $v['requirement_type'],
                    'service_slugs' => array_values(array_unique($v['services'] ?? [])) ?: null,
                    'opportunity_title' => $v['opportunity_title'] ?? null,
                    'tender_reference' => $v['tender_reference'] ?? null,
                    'estimated_value' => $v['estimated_value'] ?? null,
                    'currency' => isset($v['estimated_value']) ? ($v['currency'] ?? null) : null,
                    'submission_deadline' => $v['submission_deadline'] ?? null,
                    'procurement_stage' => $v['procurement_stage'] ?? null,
                    'engagement_model' => $v['engagement_model'] ?? null,
                ])->save();
            });
        } catch (Throwable $e) {
            Log::error('Procurement enquiry could not be stored', ['exception' => $e::class]);

            return ApiResponse::error('server_error', 'Your enquiry could not be sent. Please try again later.', 500);
        }

        return ApiResponse::ok(['reference' => $result['reference']], status: $result['duplicate'] ? 200 : 201)->header('Cache-Control', 'no-store');
    }

    public function storeDocumentRequest(StoreDocumentRequestRequest $request, PublicProcurement $p, DocumentRequestService $service): JsonResponse
    {
        $document = $p->requestableDocument((string) $request->validated('document'));
        if ($document === null) {
            throw ValidationException::withMessages(['document' => 'This document is not available on request. Select a document from the list.']);
        }

        try {
            $result = $service->submit($document, $request->safe()->except(['document', 'website', 'form_elapsed_ms', 'privacy_acknowledged']),
                $this->ipHash($request), $this->spamReason($request));
        } catch (Throwable $e) {
            Log::error('Document request could not be stored', ['exception' => $e::class]);

            return ApiResponse::error('server_error', 'Your request could not be sent. Please try again later.', 500);
        }

        // Server-confirmed conversion, once per request, never for spam (Sprint 6 §32).
        if ($result['request']->spam_reason === null) {
            app(Analytics::class)->conversion('document_request_submitted', 'document-request:'.$result['request']->id, ['path' => '/procurement/document-request']);
        }

        return ApiResponse::ok(['reference' => $result['reference']], status: $result['duplicate'] ? 200 : 201)->header('Cache-Control', 'no-store');
    }

    // ── Restricted access (internal token required) ─────────────────────────────────────

    /** Metadata for the access page. HEAD is used by the website's token gate. */
    public function access(Request $request, AccessService $access, string $token): JsonResponse
    {
        $grant = $this->grant($request, $access, $token);
        if ($grant === null) {
            return $this->notFound(true);
        }

        return $this->private(ApiResponse::ok($access->describe($grant, $request->header('X-Access-Session'))));
    }

    public function accessCode(Request $request, AccessService $access, string $token): JsonResponse
    {
        $grant = $this->grant($request, $access, $token);
        if ($grant === null) {
            return $this->notFound(true);
        }
        $sent = $access->sendCode($grant);

        return $this->private($sent
            ? ApiResponse::ok(['sent' => true])
            : ApiResponse::error('limit_reached', 'No more codes can be sent for this link. Contact us for a new one.', 429));
    }

    public function accessVerify(Request $request, AccessService $access, string $token): JsonResponse
    {
        $grant = $this->grant($request, $access, $token);
        if ($grant === null) {
            return $this->notFound(true);
        }
        $session = $access->verifyCode($grant, (string) $request->input('code', ''));
        if ($session === null) {
            return $this->private(ApiResponse::error('invalid_code', 'That code is not valid or has expired.', 422));
        }

        return $this->private(ApiResponse::ok(['session' => $session, 'expires_in' => (int) config('whizzonby.procurement.access.session_minutes') * 60]));
    }

    public function accessFile(Request $request, AccessService $access, string $token): Response
    {
        $grant = $this->grant($request, $access, $token);
        $response = $grant !== null ? $access->download($grant, $request->header('X-Access-Session')) : null;

        return $response ?? $this->notFound(true);
    }

    private function grant(Request $request, AccessService $access, string $token): ?AccessGrant
    {
        return ResolveClientIp::hasInternalToken($request) ? $access->find($token) : null;
    }

    private function private(JsonResponse $response): JsonResponse
    {
        return $response->withHeaders([
            'Cache-Control' => self::NO_STORE,
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function notFound(bool $private = false): JsonResponse
    {
        $response = ApiResponse::error('not_found', 'The requested resource was not found.', 404);

        return $private ? $this->private($response) : $response;
    }

    private function spamReason(Request $request): ?string
    {
        if (filled($request->input('website'))) {
            return 'honeypot';
        }
        $elapsed = $request->input('form_elapsed_ms');
        if (is_numeric($elapsed) && (int) $elapsed < config('whizzonby.enquiries.min_fill_seconds') * 1000) {
            return 'too_fast';
        }

        return null;
    }

    private function ipHash(Request $request): string
    {
        return ResolveClientIp::hash((string) $request->attributes->get(ResolveClientIp::ATTRIBUTE, $request->ip()));
    }

    private function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 100;
    }
}
