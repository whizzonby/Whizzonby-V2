<?php

use App\Filament\Support\IndicatorStat;
use App\Filament\Support\Trend;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Support\Carbon;

/* Dashboard stat indicators: real period-over-period trends, honest when there's nothing to compare. */

function enquiriesOn(Carbon $day, int $n): void
{
    Enquiry::factory()->count($n)->create(['created_at' => $day, 'status' => 'new']);
}

beforeEach(fn () => $this->travelTo(Carbon::parse('2026-12-31 12:00')));

it('reports an increase with an upward arrow, green when higher is better', function () {
    enquiriesOn(now()->subDays(40), 4);   // previous 30-day window
    enquiriesOn(now()->subDays(5), 5);    // current window
    $t = Trend::count(Enquiry::query()->toBase(), 'created_at', now()->subDays(29)->startOfDay(), now()->endOfDay());
    expect($t->current)->toBe(5)->and($t->previous)->toBe(4)
        ->and($t->description())->toBe('25% increase')->and($t->color())->toBe('success')
        ->and($t->icon()?->value)->toContain('trending-up')
        ->and(array_sum($t->chart() ?? []))->toEqual(5.0);
});

it('shows a decrease as bad or good depending on the metric', function () {
    enquiriesOn(now()->subDays(40), 8);
    enquiriesOn(now()->subDays(3), 6);
    $from = now()->subDays(29)->startOfDay();
    expect(Trend::count(Enquiry::query()->toBase(), 'created_at', $from, now()->endOfDay())->description())->toBe('25% decrease')
        ->and(Trend::count(Enquiry::query()->toBase(), 'created_at', $from, now()->endOfDay())->color())->toBe('danger')
        ->and(Trend::count(Enquiry::query()->toBase(), 'created_at', $from, now()->endOfDay(), higherIsBetter: false)->color())->toBe('success');
});

it('never invents a percentage when there is nothing to compare with', function () {
    $from = now()->subDays(29)->startOfDay();
    $empty = Trend::count(Enquiry::query()->toBase(), 'created_at', $from, now()->endOfDay());
    expect($empty->description())->toBe('No activity in this or the previous period')->and($empty->chart())->toBeNull()->and($empty->color())->toBe('gray');
    enquiriesOn(now()->subDays(2), 3);
    $first = Trend::count(Enquiry::query()->toBase(), 'created_at', $from, now()->endOfDay());
    expect($first->description())->toBe('None in the previous period')->and($first->color())->toBe('gray');
});

it('clamps progress and adds an attention badge only when needed', function () {
    $s = IndicatorStat::make('X', 1)->progress(140)->attention();
    expect($s->getProgress())->toBe(100.0)->and($s->getBadge())->toBe('Needs attention')->and($s->needsAttention())->toBeTrue();
    expect(IndicatorStat::make('Y', 0)->attention(false)->getBadge())->toBeNull();
});
