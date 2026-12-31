<?php

namespace App\Filament\Pages\Analytics;

use App\Filament\Marketing\AnalyticsReportPage;
use App\Modules\Marketing\Enums\Channel;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Analytics → Acquisition: where visitors and enquiries come from. */
class AcquisitionReport extends AnalyticsReportPage
{
    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?string $navigationLabel = 'Acquisition';

    protected static ?string $slug = 'analytics/acquisition';

    protected function sections(): array
    {
        ['from' => $f, 'until' => $u] = $this->period();
        $r = $this->reports();
        $enq = $r->enquiriesByChannel($f, $u);

        return [
            ['title' => 'Page views by source (utm_source)', 'headers' => ['Source', 'Page views'], 'rows' => self::rows($r->events('page_view', $f, $u, 'source')),
                'note' => 'Measured page views: '.$this->measured($r->total('page_view', $f, $u)).'. "(none)" means no campaign parameter.'],
            ['title' => 'Page views by medium (utm_medium)', 'headers' => ['Medium', 'Page views'], 'rows' => self::rows($r->events('page_view', $f, $u, 'medium'))],
            ['title' => 'Enquiries by channel', 'headers' => ['Channel', 'Enquiries'],
                'rows' => array_map(fn ($c, $n) => [Channel::tryFrom($c)?->label() ?? 'Unknown', $n], array_keys($enq), $enq)],
            ['title' => 'Marketing → CRM', 'headers' => ['Channel', 'Enquiries', 'Leads', 'Qualified', 'Opportunities', 'Won'],
                'rows' => array_map(fn ($row) => array_values($row), $r->funnel($f, $u))],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Page views are recorded only for visitors who accepted analytics cookies, so they undercount real traffic. No visitor or session is identified.',
            'Channel comes from the recorded utm_medium (or the landing page\'s campaign). Without either it is Unknown: nothing is guessed from referrers.',
            'Marketing → CRM follows enquiries created in the period: leads and opportunities made from them, qualified leads (Qualified or Converted) and opportunities closed won.',
        ];
    }
}
