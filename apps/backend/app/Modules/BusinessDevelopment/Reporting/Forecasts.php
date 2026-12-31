<?php

namespace App\Modules\BusinessDevelopment\Reporting;

use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Revenue forecasting (spec §31, ADR-042).
 *
 * Definitions (all per currency; currencies are never combined or converted):
 * - Open value: estimated value of opportunities not Closed won, Closed lost or Withdrawn
 *   (On hold included and also shown separately).
 * - Qualified value: open opportunities with a recorded "qualified" decision.
 * - Submitted value / Negotiation value: open opportunities at those stages.
 * - Weighted value (a FORECAST): estimated value × the probability someone assigned. Probabilities
 *   are assumptions, never calculated; opportunities without a probability are not weighted and
 *   are counted separately.
 * - Confirmed contract value: agreed value of contracts recorded as Executed, Active or Completed.
 *   It is not invoiced revenue or cash received: neither is known to this platform.
 * - Opportunities with no estimated value are counted as "no value recorded", never as zero.
 * - Procurement tenders are not included: a tender that is pursued commercially is represented
 *   by its linked commercial opportunity, which owns the value, so nothing is counted twice.
 */
class Forecasts
{
    /**
     * @param  array{assigned_to?:?int, service_id?:?int, organisation_id?:?int, from?:?string, until?:?string}  $filters
     * @return array<string,mixed>
     */
    public function summary(array $filters = []): array
    {
        $open = $this->open($filters)->get();

        $buckets = ['open' => [], 'qualified' => [], 'submitted' => [], 'negotiation' => [], 'on_hold' => [], 'weighted' => []];
        $noValue = 0;
        $unweighted = 0;
        $periods = [];
        foreach ($open as $o) {
            if ($o->estimated_value === null || $o->currency === null) {
                $noValue++;

                continue;
            }
            $v = BigDecimal::of((string) $o->estimated_value);
            $this->add($buckets['open'], $o->currency, $v);
            if ($o->qualification_decision === 'qualified') {
                $this->add($buckets['qualified'], $o->currency, $v);
            }
            if ($o->stage === PipelineStage::ProposalSubmitted) {
                $this->add($buckets['submitted'], $o->currency, $v);
            }
            if ($o->stage === PipelineStage::Negotiation) {
                $this->add($buckets['negotiation'], $o->currency, $v);
            }
            if ($o->stage === PipelineStage::OnHold) {
                $this->add($buckets['on_hold'], $o->currency, $v);
            }
            if ($o->probability === null) {
                $unweighted++;
            } else {
                $weighted = $v->multipliedBy($o->probability)->dividedBy(100, 2, RoundingMode::HalfUp);
                $this->add($buckets['weighted'], $o->currency, $weighted);
                $period = $o->expected_close_on?->format('Y-m') ?? 'unscheduled';
                $this->add($periods[$period], $o->currency, $weighted);
            }
        }
        ksort($periods);

        return [
            'open' => $this->format($buckets['open']),
            'qualified' => $this->format($buckets['qualified']),
            'submitted' => $this->format($buckets['submitted']),
            'negotiation' => $this->format($buckets['negotiation']),
            'on_hold' => $this->format($buckets['on_hold']),
            'weighted' => $this->format($buckets['weighted']),
            'weighted_by_period' => array_map(fn ($b) => $this->format($b), $periods),
            'confirmed_contracts' => $this->confirmedContracts($filters),
            'counts' => [
                'open' => $open->count(),
                'without_value' => $noValue,
                'without_probability' => $unweighted,
            ],
        ];
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return Builder<CommercialOpportunity>
     */
    public function open(array $filters = []): Builder
    {
        $q = CommercialOpportunity::query();
        $q->open();
        if (! empty($filters['assigned_to'])) {
            $q->where('assigned_to', $filters['assigned_to']);
        }
        if (! empty($filters['organisation_id'])) {
            $q->where('organisation_id', $filters['organisation_id']);
        }
        if (! empty($filters['service_id'])) {
            $q->whereHas('services', fn ($s) => $s->where('services.id', $filters['service_id']));
        }
        if (! empty($filters['from'])) {
            $q->where(fn ($w) => $w->whereNull('expected_close_on')->orWhereDate('expected_close_on', '>=', $filters['from']));
        }
        if (! empty($filters['until'])) {
            $q->whereDate('expected_close_on', '<=', $filters['until']);
        }

        return $q;
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array<string,string>
     */
    public function confirmedContracts(array $filters = []): array
    {
        $rows = DB::table('contracts')->whereIn('status', ['executed', 'active', 'completed'])
            ->whereNotNull('agreed_value')->whereNotNull('currency')
            ->when($filters['organisation_id'] ?? null, fn ($q, $v) => $q->where('organisation_id', $v))
            ->when($filters['assigned_to'] ?? null, fn ($q, $v) => $q->where('responsible_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('executed_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filters['until'] ?? null, fn ($q, $v) => $q->where('executed_at', '<=', Carbon::parse($v)->endOfDay()))
            ->selectRaw('currency, sum(agreed_value) as total')->groupBy('currency')->orderBy('currency')->get();

        $out = [];
        foreach ($rows as $r) {
            $out[$r->currency] = (string) BigDecimal::of((string) $r->total)->toScale(2, RoundingMode::HalfUp);
        }

        return $out;
    }

    /**
     * @param  array<string,BigDecimal>|null  $bucket
     *
     * @param-out array<string,BigDecimal> $bucket
     */
    private function add(?array &$bucket, string $currency, BigDecimal $v): void
    {
        $bucket ??= [];
        $bucket[$currency] = ($bucket[$currency] ?? BigDecimal::zero())->plus($v);
    }

    /**
     * @param  array<string,BigDecimal>  $bucket
     * @return array<string,string>
     */
    private function format(array $bucket): array
    {
        ksort($bucket);

        return array_map(fn (BigDecimal $d) => (string) $d->toScale(2, RoundingMode::HalfUp), $bucket);
    }
}
