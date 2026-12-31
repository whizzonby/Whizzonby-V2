<?php

namespace App\Modules\Procurement\Enums;

/** Upload safety state. There is no malware scanner, so uploads stay quarantined until a person records a security review (spec §14). */
enum ScanStatus: string
{
    use HasOptions;

    case Quarantined = 'quarantined';
    case Cleared = 'cleared';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Quarantined => 'Quarantined: awaiting security review',
            self::Cleared => 'Security review recorded',
            self::Rejected => 'Rejected at security review',
        };
    }
}
