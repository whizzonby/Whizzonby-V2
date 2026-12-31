<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Middleware\ResolveClientIp;
use App\Http\Responses\ApiResponse;
use App\Modules\Analytics\Analytics;
use App\Modules\Insights\Models\Topic;
use App\Modules\Marketing\Delivery\DeliveryEvents;
use App\Modules\Marketing\Delivery\SnsVerifier;
use App\Modules\Marketing\Models\LandingPage;
use App\Modules\Marketing\Newsletter;
use App\Modules\Marketing\PublicMarketing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Public marketing endpoints (Sprint 6): campaign landing pages, newsletter subscription with
 * double opt-in and token-based preferences, first-party analytics ingest, and the SES delivery
 * webhook. Responses never reveal whether an address is subscribed or suppressed.
 */
class MarketingController
{
    private const NO_STORE = ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function landingPage(string $slug, PublicMarketing $marketing): JsonResponse
    {
        $page = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) ? $marketing->landingPage($slug) : null;

        return $page === null
            ? ApiResponse::error('not_found', 'The requested resource was not found.', 404)
            : ApiResponse::ok($page)->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }

    public function topics(Newsletter $newsletter): JsonResponse
    {
        return ApiResponse::ok(Topic::query()->where('is_active', true)->orderBy('display_order')
            ->get(['slug', 'title'])->map(fn ($t) => ['slug' => $t->slug, 'title' => $t->title])->all())
            ->header('Cache-Control', 'public, max-age=300');
    }

    public function subscribe(Request $request, Newsletter $newsletter): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'topics' => ['nullable', 'array', 'max:12'],
            'topics.*' => ['string', 'max:120'],
            'consent' => ['required', 'accepted'],
            'source' => ['required', Rule::in(['newsletter_page', 'article', 'footer', 'campaign', 'insights'])],
            'campaign' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'website' => ['nullable', 'string', 'max:200'], // honeypot
            'form_elapsed_ms' => ['nullable', 'integer', 'min:0'],
        ]);
        if ($v->fails()) {
            return ApiResponse::error('validation_failed', 'Please check the form.', 422, $v->errors()->toArray());
        }
        $d = $v->validated();
        $spam = filled($d['website'] ?? null) || (isset($d['form_elapsed_ms']) && $d['form_elapsed_ms'] < 2000);
        if (! $spam) {
            $campaignId = ! empty($d['campaign']) ? LandingPage::query()->published()->where('slug', $d['campaign'])->value('marketing_campaign_id') : null;
            $source = $d['source'] === 'campaign' && ! empty($d['campaign']) ? 'campaign:'.$d['campaign'] : $d['source'];
            $newsletter->subscribe(['email' => $d['email'], 'first_name' => $d['first_name'] ?? null, 'topics' => $d['topics'] ?? [], 'consent' => true],
                $source, $campaignId);
        }

        // The same answer whatever happened: no enumeration of subscribers or suppressions.
        return ApiResponse::ok(['status' => 'check_your_email'], status: 202)->withHeaders(self::NO_STORE);
    }

    public function confirm(Request $request, Newsletter $newsletter): JsonResponse
    {
        $manage = $newsletter->confirm((string) $request->input('token', ''));

        return ApiResponse::ok(['confirmed' => $manage !== null, 'manage_token' => $manage])->withHeaders(self::NO_STORE);
    }

    public function preferences(string $token, Newsletter $newsletter): JsonResponse
    {
        $p = $newsletter->preferences($token);

        return $p === null
            ? ApiResponse::error('not_found', 'This link is no longer valid.', 404)->withHeaders(self::NO_STORE)
            : ApiResponse::ok($p)->withHeaders(self::NO_STORE);
    }

    public function updatePreferences(Request $request, string $token, Newsletter $newsletter): JsonResponse
    {
        $topics = array_values(array_filter((array) $request->input('topics', []), 'is_string'));

        return $newsletter->updatePreferences($token, $topics)
            ? ApiResponse::ok(['updated' => true])->withHeaders(self::NO_STORE)
            : ApiResponse::error('not_found', 'This link is no longer valid.', 404)->withHeaders(self::NO_STORE);
    }

    /** One-click unsubscribe (RFC 8058 POST from mail clients, or the unsubscribe page). Always 200. */
    public function unsubscribe(string $token, Newsletter $newsletter): JsonResponse
    {
        $newsletter->unsubscribe($token);

        return ApiResponse::ok(['unsubscribed' => true])->withHeaders(self::NO_STORE);
    }

    /** Browser analytics, relayed by the Next.js server with the internal token. */
    public function analytics(Request $request, Analytics $analytics): JsonResponse
    {
        if (! ResolveClientIp::hasInternalToken($request)) {
            return ApiResponse::error('forbidden', 'Forbidden.', 403);
        }
        $analytics->recordClient((array) $request->only(['event', 'path', 'referrer', 'subject', ...Analytics::UTM]));

        return response()->json(null, 204);
    }

    /** Amazon SES notifications through SNS: verified, deduplicated, replay-protected. */
    public function sesWebhook(Request $request, SnsVerifier $verifier, DeliveryEvents $events): JsonResponse
    {
        $m = json_decode($request->getContent(), true);
        if (! is_array($m)) {
            return ApiResponse::error('bad_request', 'Invalid message.', 400);
        }
        if (($error = $verifier->verify($m)) !== null) {
            Log::warning('Rejected SNS message', ['reason' => $error]);

            return ApiResponse::error('forbidden', 'Message rejected.', 403);
        }
        if ($m['Type'] === 'SubscriptionConfirmation') {
            // Only a confirmation URL on an AWS SNS host for an allowlisted topic (verified above).
            $url = (string) ($m['SubscribeURL'] ?? '');
            if (! preg_match('#^https://sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?/\?Action=ConfirmSubscription&#', $url)) {
                return ApiResponse::error('forbidden', 'Message rejected.', 403);
            }
            Http::timeout(5)->get($url);

            return ApiResponse::ok(['subscribed' => true]);
        }
        if ($m['Type'] !== 'Notification') {
            return ApiResponse::ok(['ignored' => true]);
        }

        return ApiResponse::ok(['result' => $events->handle($m)]);
    }
}
