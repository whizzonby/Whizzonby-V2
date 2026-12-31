<?php

namespace App\Modules\Marketing;

use App\Modules\Analytics\Analytics;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Marketing\Enums\Channel;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\LandingPage;

/**
 * Marketing attribution for enquiries (spec §20, §34, §35; ADR-050).
 *
 * Inputs (already validated by the request): a campaign landing-page slug, and first-touch /
 * last-touch utm values the browser kept only with consent. Stored on the enquiry; the CRM copies
 * campaign and channel when the enquiry becomes a lead or opportunity. The channel comes from the
 * recorded utm_medium, else the landing page's campaign; otherwise it is "unknown", never guessed.
 */
class Attribution
{
    /** @param array<string,mixed> $data validated request data */
    public function apply(Enquiry $e, array $data): void
    {
        $touches = [];
        foreach (['first_touch', 'last_touch'] as $k) {
            $t = $data['attribution'][$k] ?? null;
            if (is_array($t)) {
                $clean = array_filter(Analytics::utm($t) + ['landing_path' => Analytics::path($t['landing_path'] ?? null)]);
                if ($clean !== []) {
                    $touches[$k] = $clean;
                }
            }
        }
        $landing = ! empty($data['campaign']) ? LandingPage::query()->published()->where('slug', $data['campaign'])->first() : null;
        $campaignSlug = $touches['last_touch']['utm_campaign'] ?? $touches['first_touch']['utm_campaign'] ?? null;
        $campaign = $landing->campaign ?? ($campaignSlug ? Campaign::query()->where('slug', $campaignSlug)->first() : null);

        $channel = Channel::fromMedium($touches['last_touch']['utm_medium'] ?? $touches['first_touch']['utm_medium'] ?? null)
            ?? $campaign->channel ?? Channel::Unknown;

        $e->forceFill([
            'attribution' => $touches === [] ? null : $touches,
            'landing_page_id' => $landing?->id,
            'marketing_campaign_id' => $campaign?->id,
            'channel' => $channel->value,
        ])->save();
    }
}
