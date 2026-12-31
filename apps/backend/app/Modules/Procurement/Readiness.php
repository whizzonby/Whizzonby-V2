<?php

namespace App\Modules\Procurement;

use App\Modules\Procurement\Enums\Applicability;
use App\Modules\Procurement\Enums\ReadinessStatus;
use App\Modules\Procurement\Models\ReadinessRequirement;

/**
 * Internal procurement preparation progress (spec §21).
 *
 * The percentage counts only requirements explicitly marked Applicable; items Under assessment
 * or Not applicable are excluded from both sides. An item counts as done only when its effective
 * status is Verified (so an expired item stops counting by itself). This is internal
 * preparation progress. It is not a legal compliance score and not a measure of eligibility for
 * any tender, and must never be published.
 */
class Readiness
{
    /** @return array{applicable:int, verified:int, percentage:?int, by_status:array<string,int>, under_assessment:int} */
    public function summary(): array
    {
        $items = ReadinessRequirement::query()->get();
        $applicable = $items->filter(fn (ReadinessRequirement $r) => $r->applicability === Applicability::Applicable
            && $r->effectiveStatus() !== ReadinessStatus::NotApplicable);
        $verified = $applicable->filter(fn (ReadinessRequirement $r) => in_array($r->effectiveStatus(), [ReadinessStatus::Verified, ReadinessStatus::ExpiringSoon], true));

        $byStatus = [];
        foreach (ReadinessStatus::cases() as $s) {
            $byStatus[$s->value] = 0;
        }
        foreach ($items as $r) {
            $byStatus[$r->effectiveStatus()->value]++;
        }

        return [
            'applicable' => $applicable->count(),
            'verified' => $verified->count(),
            'percentage' => $applicable->isEmpty() ? null : (int) floor($verified->count() * 100 / $applicable->count()),
            'by_status' => $byStatus,
            'under_assessment' => $items->filter(fn (ReadinessRequirement $r) => $r->applicability === Applicability::UnderAssessment)->count(),
        ];
    }
}
