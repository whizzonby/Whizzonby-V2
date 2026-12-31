<?php

namespace App\Modules\BusinessDevelopment\Reporting;

use App\Modules\BusinessDevelopment\Enums\LeadSource;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PartnershipStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Enums\TaskStatus;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\Models\Partnership;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Business development reports (spec §32). Real records only. Every rate states its numerator and
 * denominator; when the denominator is zero the rate is `null` ("not available"), never 0 %.
 *
 * Period filters apply to: leads (created), closed opportunities (closed), proposals (decided),
 * tasks (due), and are documented with each report.
 */
class Reports
{
    /** @return array{from:Carbon, until:Carbon} */
    public static function period(?string $from, ?string $until): array
    {
        $u = $until ? Carbon::parse($until)->endOfDay() : now()->endOfDay();
        $f = $from ? Carbon::parse($from)->startOfDay() : $u->copy()->subDays(89)->startOfDay();

        return ['from' => $f, 'until' => $u];
    }

    /**
     * Leads created in the period, by source, with conversion.
     * Conversion rate = leads now Converted ÷ leads created in the period (same source).
     *
     * @return list<array{source:string, created:int, qualified:int, converted:int, disqualified:int, conversion_rate:?float}>
     */
    public function leadSources(Carbon $from, Carbon $until, ?int $assignedTo = null): array
    {
        $rows = Lead::query()->whereBetween('created_at', [$from, $until])
            ->when($assignedTo, fn ($q) => $q->where('assigned_to', $assignedTo))
            ->selectRaw("source, count(*) as created,
                sum(case when status = 'qualified' then 1 else 0 end) as qualified,
                sum(case when status = 'converted' then 1 else 0 end) as converted,
                sum(case when status = 'disqualified' then 1 else 0 end) as disqualified")
            ->groupBy('source')->get()->keyBy('source');

        $out = [];
        foreach (LeadSource::cases() as $source) {
            $r = $rows->get($source->value);
            $created = (int) ($r->created ?? 0);
            $converted = (int) ($r->converted ?? 0);
            $out[] = ['source' => $source->label(), 'created' => $created, 'qualified' => (int) ($r->qualified ?? 0),
                'converted' => $converted, 'disqualified' => (int) ($r->disqualified ?? 0), 'conversion_rate' => self::rate($converted, $created)];
        }

        return $out;
    }

    /**
     * Current open pipeline by stage: count and value per currency (no conversion).
     *
     * @return list<array{stage:string, count:int, values:array<string,string>, without_value:int}>
     */
    public function stageDistribution(?int $assignedTo = null): array
    {
        $closed = array_map(fn (PipelineStage $s) => $s->value, PipelineStage::closed());
        $rows = DB::table('commercial_opportunities')->whereNotIn('stage', $closed)->when($assignedTo, fn ($q) => $q->where('assigned_to', $assignedTo))
            ->selectRaw('stage, currency, count(*) as n, sum(estimated_value) as total, sum(case when estimated_value is null then 1 else 0 end) as missing')
            ->groupBy('stage', 'currency')->get();
        $out = [];
        foreach (PipelineStage::open() as $stage) {
            $mine = $rows->where('stage', $stage->value);
            $values = [];
            foreach ($mine as $r) {
                if ($r->currency !== null && $r->total !== null) {
                    $values[$r->currency] = bcadd((string) $r->total, '0', 2); // decimal string, never a float
                }
            }
            ksort($values);
            $out[] = ['stage' => $stage->label(), 'count' => (int) $mine->sum('n'), 'values' => $values, 'without_value' => (int) $mine->sum('missing')];
        }

        return $out;
    }

    /**
     * Age of open opportunities (days since created), in buckets.
     *
     * @return array<string,int>
     */
    public function ageing(?int $assignedTo = null): array
    {
        $buckets = ['0–30 days' => 0, '31–90 days' => 0, '91–180 days' => 0, 'Over 180 days' => 0];
        CommercialOpportunity::query()->open()->when($assignedTo, fn ($q) => $q->where('assigned_to', $assignedTo))
            ->pluck('created_at')->each(function ($created) use (&$buckets) {
                $days = Carbon::parse($created)->diffInDays(now());
                $key = match (true) {
                    $days <= 30 => '0–30 days',
                    $days <= 90 => '31–90 days',
                    $days <= 180 => '91–180 days',
                    default => 'Over 180 days',
                };
                $buckets[$key]++;
            });

        return $buckets;
    }

    /**
     * Opportunities closed in the period. Win rate = won ÷ (won + lost); withdrawn are excluded
     * from the rate (Whizzonby chose not to pursue them) but listed.
     *
     * @return array{won:int, lost:int, withdrawn:int, win_rate:?float, won_values:array<string,string>, loss_reasons:array<string,int>}
     */
    public function wonLost(Carbon $from, Carbon $until, ?int $assignedTo = null): array
    {
        $closed = CommercialOpportunity::query()->whereBetween('closed_at', [$from, $until])
            ->when($assignedTo, fn ($q) => $q->where('assigned_to', $assignedTo))->get(['stage', 'estimated_value', 'currency', 'close_reason']);
        $won = $closed->where('stage', PipelineStage::ClosedWon);
        $lost = $closed->where('stage', PipelineStage::ClosedLost);
        $values = [];
        foreach ($won as $o) {
            if ($o->estimated_value !== null && $o->currency !== null) {
                $values[$o->currency] = bcadd($values[$o->currency] ?? '0', (string) $o->estimated_value, 2);
            }
        }
        ksort($values);
        $reasons = $lost->groupBy(fn ($o) => mb_strimwidth((string) $o->close_reason, 0, 80, '…'))->map->count()->sortDesc()->all();

        return ['won' => $won->count(), 'lost' => $lost->count(), 'withdrawn' => $closed->where('stage', PipelineStage::Withdrawn)->count(),
            'win_rate' => self::rate($won->count(), $won->count() + $lost->count()), 'won_values' => $values, 'loss_reasons' => $reasons];
    }

    /**
     * Proposals: submitted in the period, and decided in the period.
     * Acceptance rate = accepted ÷ (accepted + rejected) among proposals decided in the period.
     *
     * @return array{submitted:int, accepted:int, rejected:int, withdrawn:int, expired:int, acceptance_rate:?float, in_review:int}
     */
    public function proposals(Carbon $from, Carbon $until, ?int $responsible = null): array
    {
        $events = DB::table('proposal_events')->join('proposals', 'proposals.id', '=', 'proposal_events.proposal_id')
            ->whereBetween('proposal_events.created_at', [$from, $until])
            ->when($responsible, fn ($q) => $q->where('proposals.responsible_id', $responsible))
            ->selectRaw('proposal_events.action, count(distinct proposal_events.proposal_id) as n')->groupBy('proposal_events.action')->pluck('n', 'action');
        $accepted = (int) ($events['accepted'] ?? 0);
        $rejected = (int) ($events['rejected'] ?? 0);

        return [
            'submitted' => (int) ($events['submitted'] ?? 0),
            'accepted' => $accepted,
            'rejected' => $rejected,
            'withdrawn' => (int) ($events['withdrawn'] ?? 0),
            'expired' => (int) ($events['expired'] ?? 0),
            'acceptance_rate' => self::rate($accepted, $accepted + $rejected),
            'in_review' => DB::table('proposals')->where('status', 'in_review')->when($responsible, fn ($q) => $q->where('responsible_id', $responsible))->count(),
        ];
    }

    /**
     * Follow-ups due in the period. Completion rate = completed ÷ (due in period, excluding cancelled).
     * On time = completed at or before the due time.
     *
     * @return array{due:int, completed:int, completed_on_time:int, overdue_open:int, cancelled:int, completion_rate:?float}
     */
    public function followUps(Carbon $from, Carbon $until, ?int $assignedTo = null): array
    {
        $tasks = CrmTask::query()->whereBetween('due_at', [$from, $until])->when($assignedTo, fn ($q) => $q->where('assigned_to', $assignedTo))
            ->get(['status', 'due_at', 'completed_at']);
        $cancelled = $tasks->where('status', TaskStatus::Cancelled)->count();
        $due = $tasks->count() - $cancelled;
        $completed = $tasks->where('status', TaskStatus::Completed);

        return [
            'due' => $due,
            'completed' => $completed->count(),
            'completed_on_time' => $completed->filter(fn ($t) => $t->completed_at !== null && $t->completed_at->lte($t->due_at))->count(),
            'overdue_open' => $tasks->filter(fn ($t) => in_array($t->status, [TaskStatus::Pending, TaskStatus::InProgress], true) && $t->due_at->isPast())->count(),
            'cancelled' => $cancelled,
            'completion_rate' => self::rate($completed->count(), $due),
        ];
    }

    /** @return array<string,int> procurement tenders by current status */
    public function procurement(): array
    {
        return DB::table('procurement_opportunities')->selectRaw('status, count(*) as n')->groupBy('status')->orderBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** @return array<string,int> partnerships by status */
    public function partnerships(): array
    {
        $counts = Partnership::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $out = [];
        foreach (PartnershipStatus::cases() as $s) {
            $out[$s->label()] = (int) ($counts[$s->value] ?? 0);
        }

        return $out;
    }

    /** @return array<string,int> open leads by status (for the dashboard) */
    public function openLeads(): array
    {
        $counts = Lead::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect([LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified])
            ->mapWithKeys(fn (LeadStatus $s) => [$s->label() => (int) ($counts[$s->value] ?? 0)])->all();
    }

    /** null when the denominator is zero: "not available", never 0 %. */
    public static function rate(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : round($numerator / $denominator * 100, 1);
    }
}
