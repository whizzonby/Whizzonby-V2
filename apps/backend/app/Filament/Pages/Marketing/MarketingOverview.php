<?php

namespace App\Filament\Pages\Marketing;

use App\Filament\Marketing\MarketingUi;
use App\Modules\Commercial\Money;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\Enums\Channel;
use App\Modules\Marketing\Reporting\MarketingReports;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Marketing → Overview (spec §36). Real figures only, with a clear difference between zero,
 * "not yet measured" (analytics on but nothing recorded) and "not configured" (analytics off).
 * No synthetic charts and no fixture data.
 */
class MarketingOverview extends Page
{
    protected string $view = 'filament.pages.marketing.overview';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::MARKETING;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Marketing overview';

    protected static ?string $slug = 'marketing';

    public string $period = '30';

    public ?string $channel = null;

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::AnalyticsView) || MarketingUi::can(Permission::CampaignsView);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $r = app(MarketingReports::class);
        $days = in_array($this->period, ['7', '30', '90', '365'], true) ? (int) $this->period : 30;
        $from = now()->subDays($days - 1)->startOfDay();
        $until = now()->endOfDay();
        $state = $r->measurementState();
        $measured = fn (int $n) => match ($state) {
            'measured' => number_format($n), 'not_measured' => 'Not yet measured', default => 'Not configured'
        };
        $enquiries = $r->enquiriesByChannel($from, $until);
        $procurement = $r->enquiriesByChannel($from, $until, true);
        if ($this->channel) {
            $enquiries = array_intersect_key($enquiries, [$this->channel => 1]);
            $procurement = array_intersect_key($procurement, [$this->channel => 1]);
        }
        $views = $r->total('page_view', $from, $until);
        $enquiryTotal = array_sum($enquiries);
        $campaigns = collect($r->campaigns($from, $until));
        $contract = [];
        foreach ($campaigns as $c) {
            foreach ($c['contract_value'] as $cur => $v) {
                $contract[$cur] = ($contract[$cur] ?? 0) + (float) $v;
            }
        }
        $newsletter = $r->newsletter();

        return [
            'state' => $state,
            'label' => $days === 365 ? 'last 12 months' : "last {$days} days",
            'cards' => [
                ['Website page views', $measured($views), 'First-party analytics, consented visitors only'],
                ['Enquiries', number_format($enquiryTotal), 'Excluding spam and procurement'],
                ['Procurement enquiries', number_format(array_sum($procurement)), 'Excluding spam'],
                ['Confirmed subscribers', number_format($newsletter['subscribed']), number_format($newsletter['pending']).' awaiting confirmation'],
                ['New confirmations', number_format($r->confirmations($from, $until)), 'Double opt-in completed in the period'],
                ['Qualified leads from marketing', number_format((int) DB::table('leads')->whereNotNull('channel')->where('channel', '!=', 'unknown')
                    ->whereIn('status', ['qualified', 'converted'])->whereBetween('created_at', [$from, $until])->count()), 'Leads with a recorded channel'],
                ['Campaign opportunities', number_format((int) $campaigns->sum('opportunities')), 'Opportunities linked to a campaign (all time)'],
                ['Campaign-attributed contract value', $contract === [] ? 'None recorded' : collect($contract)->map(fn ($v, $c) => Money::format(number_format($v, 2, '.', ''), $c))->implode(' · '),
                    'Executed contracts, per currency. Not cash received.'],
            ],
            'topPages' => array_slice($r->events('page_view', $from, $until), 0, 8, true),
            'channels' => $enquiries,
            'channelOptions' => Channel::options(),
        ];
    }
}
