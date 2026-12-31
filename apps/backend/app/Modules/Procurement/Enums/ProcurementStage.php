<?php

namespace App\Modules\Procurement\Enums;

/** Where the buyer is in their process. */
enum ProcurementStage: string
{
    use HasOptions;

    case Planning = 'planning';
    case MarketEngagement = 'market_engagement';
    case TenderOpen = 'tender_open';
    case Evaluation = 'evaluation';
    case Awarded = 'awarded';
    case NotSure = 'not_sure';

    public function label(): string
    {
        return match ($this) {
            self::Planning => 'Planning or budgeting',
            self::MarketEngagement => 'Market engagement',
            self::TenderOpen => 'Tender open',
            self::Evaluation => 'Evaluation',
            self::Awarded => 'Contract awarded',
            self::NotSure => 'Not sure',
        };
    }
}
