<?php

namespace App\Modules\Marketing\Reporting;

use App\Modules\Commercial\Money;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Marketing\Enums\Channel;
use App\Modules\Marketing\Enums\SubscriberStatus;
use App\Modules\Marketing\Models\Campaign;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Marketing reports from real records only (spec §36–§37). Website figures come from first-party
 * analytics (aggregated days plus today's raw events), never from fixtures; enquiries, leads,
 * opportunities and contracts come from the CRM. Each figure states its denominator; a rate with
 * no denominator is null ("not available"), never 0%. Money is per currency. No acquisition cost
 * or ROI is calculated: the platform records planned budgets, not actual expenditure.
 */
class MarketingReports
{
    /** not_configured | not_measured | measured */
    public function measurementState(): string
    {
        if (! config('whizzonby.analytics.enabled', true)) {
            return 'not_configured';
        }
        $any = DB::table('analytics_events')->where('is_fixture', false)->where('event', 'page_view')->exists()
            || DB::table('analytics_daily')->where('is_fixture', false)->where('event', 'page_view')->exists();

        return $any ? 'measured' : 'not_measured';
    }

    /**
     * Event counts in the period, grouped by the given dimension (path, source, medium, campaign).
     *
     * @return array<string,int>
     */
    public function events(string $event, Carbon $from, Carbon $until, string $by = 'path'): array
    {
        $col = ['path' => 'path', 'source' => 'utm_source', 'medium' => 'utm_medium', 'campaign' => 'utm_campaign', 'subject' => 'subject_slug'][$by];
        $daily = $by === 'subject' ? collect() : DB::table('analytics_daily')->where('is_fixture', false)->where('event', $event)
            ->whereBetween('day', [$from->toDateString(), $until->toDateString()])
            ->selectRaw(($by === 'path' ? 'path' : $by).' as k, sum(count) as n')->groupBy('k')->pluck('n', 'k');
        // Days not aggregated yet (normally today) come from raw events.
        $lastDay = DB::table('analytics_daily')->max('day');
        $rawFrom = $by === 'subject' ? $from : ($lastDay ? Carbon::parse($lastDay)->addDay()->startOfDay()->max($from) : $from);
        $raw = DB::table('analytics_events')->where('is_fixture', false)->where('event', $event)->whereBetween('created_at', [$rawFrom, $until])
            ->selectRaw("coalesce({$col}, '') as k, count(*) as n")->groupBy('k')->pluck('n', 'k');
        $out = [];
        foreach ([$daily, $raw] as $set) {
            foreach ($set as $k => $n) {
                $out[(string) $k] = ($out[(string) $k] ?? 0) + (int) $n;
            }
        }
        arsort($out);

        return $out;
    }

    public function total(string $event, Carbon $from, Carbon $until): int
    {
        return array_sum($this->events($event, $from, $until));
    }

    /** @return array<string,int> non-spam enquiries by channel in the period */
    public function enquiriesByChannel(Carbon $from, Carbon $until, bool $procurement = false): array
    {
        return DB::table('enquiries')->where('status', '!=', EnquiryStatus::Spam->value)->whereBetween('created_at', [$from, $until])
            ->when($procurement, fn ($q) => $q->where('category', 'procurement'), fn ($q) => $q->where('category', '!=', 'procurement'))
            ->selectRaw("coalesce(channel, 'unknown') as c, count(*) as n")->groupBy('c')->pluck('n', 'c')->map(fn ($n) => (int) $n)->all();
    }

    /** @return array<string,int> */
    public function newsletter(): array
    {
        $by = DB::table('newsletter_subscribers')->where('is_fixture', false)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $out = [];
        foreach (SubscriberStatus::cases() as $s) {
            $out[$s->value] = (int) ($by[$s->value] ?? 0);
        }

        return $out;
    }

    public function confirmations(Carbon $from, Carbon $until): int
    {
        return DB::table('newsletter_subscribers')->where('is_fixture', false)->whereBetween('confirmed_at', [$from, $until])->count();
    }

    /**
     * Marketing → CRM funnel by channel (enquiries created in the period, and what they became).
     *
     * @return list<array{channel:string, enquiries:int, leads:int, qualified:int, opportunities:int, won:int}>
     */
    public function funnel(Carbon $from, Carbon $until): array
    {
        $enq = DB::table('enquiries')->where('status', '!=', EnquiryStatus::Spam->value)->whereBetween('created_at', [$from, $until])
            ->select(['id', 'channel'])->get();
        $leads = DB::table('leads')->whereIn('enquiry_id', $enq->pluck('id'))->get(['enquiry_id', 'status']);
        $opps = DB::table('commercial_opportunities')->whereIn('enquiry_id', $enq->pluck('id'))->get(['enquiry_id', 'stage']);
        $rows = [];
        foreach ($enq->groupBy(fn ($e) => $e->channel ?? 'unknown') as $channel => $items) {
            $ids = $items->pluck('id');
            $rows[] = [
                'channel' => Channel::tryFrom((string) $channel)?->label() ?? 'Unknown',
                'enquiries' => $items->count(),
                'leads' => $leads->whereIn('enquiry_id', $ids)->count(),
                'qualified' => $leads->whereIn('enquiry_id', $ids)->whereIn('status', ['qualified', 'converted'])->count(),
                'opportunities' => $opps->whereIn('enquiry_id', $ids)->count(),
                'won' => $opps->whereIn('enquiry_id', $ids)->where('stage', 'closed_won')->count(),
            ];
        }

        return $rows;
    }

    /**
     * Per campaign: landing views, enquiries, qualified leads, opportunities, submitted proposals,
     * closed-won opportunities and confirmed contract value per currency. A tender pursued
     * commercially counts once, through its linked opportunity.
     *
     * @return list<array<string,mixed>>
     */
    public function campaigns(Carbon $from, Carbon $until): array
    {
        $out = [];
        foreach (Campaign::query()->with('landingPages')->orderBy('name')->get() as $c) {
            $paths = $c->landingPages->map(fn ($p) => '/campaigns/'.$p->slug)->all();
            $views = 0;
            foreach ($this->events('campaign_landing_view', $from, $until) as $path => $n) {
                if (in_array($path, $paths, true)) {
                    $views += $n;
                }
            }
            $oppIds = DB::table('commercial_opportunities')->where('marketing_campaign_id', $c->id)->pluck('id');
            $enquiries = DB::table('enquiries')->where('marketing_campaign_id', $c->id)->where('status', '!=', EnquiryStatus::Spam->value)
                ->whereBetween('created_at', [$from, $until])->count();
            $contracts = DB::table('contracts')->whereIn('commercial_opportunity_id', $oppIds)->whereIn('status', ['executed', 'active', 'completed'])
                ->get(['agreed_value', 'currency']);
            $out[] = [
                'name' => $c->name,
                'channel' => $c->channel->label(),
                'status' => $c->status->label(),
                'landing_views' => $views,
                'enquiries' => $enquiries,
                'enquiry_rate' => self::rate($enquiries, $views),
                'qualified_leads' => DB::table('leads')->where('marketing_campaign_id', $c->id)->whereIn('status', ['qualified', 'converted'])->count(),
                'opportunities' => $oppIds->count(),
                'proposals_submitted' => DB::table('proposals')->whereIn('commercial_opportunity_id', $oppIds)
                    ->whereIn('status', ['submitted', 'under_negotiation', 'accepted', 'rejected'])->count(),
                'won' => DB::table('commercial_opportunities')->whereIn('id', $oppIds)->where('stage', 'closed_won')->count(),
                'contract_value' => Money::totalsByCurrency($contracts->map(fn ($r) => [(string) $r->agreed_value, $r->currency])),
                'budget' => $c->budget !== null ? Money::format((string) $c->budget, (string) $c->budget_currency) : null,
            ];
        }

        return $out;
    }

    public static function rate(int $numerator, int $denominator): ?float
    {
        return $denominator > 0 ? round($numerator / $denominator * 100, 1) : null;
    }
}
