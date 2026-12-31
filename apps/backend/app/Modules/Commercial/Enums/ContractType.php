<?php

namespace App\Modules\Commercial\Enums;

/** Contract types. */
enum ContractType: string
{
    use HasOptions;

    case FixedPrice = 'fixed_price';
    case TimeMaterials = 'time_materials';
    case Retainer = 'retainer';
    case ManagedService = 'managed_service';
    case Subcontract = 'subcontract';
    case FrameworkCallOff = 'framework_call_off';
    case Nda = 'nda';
    case Partnership = 'partnership';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::FixedPrice => 'Fixed-price project',
            self::TimeMaterials => 'Time and materials',
            self::Retainer => 'Retainer',
            self::ManagedService => 'Managed service',
            self::Subcontract => 'Subcontract',
            self::FrameworkCallOff => 'Framework call-off',
            self::Nda => 'Non-disclosure agreement',
            self::Partnership => 'Partnership agreement',
            self::Other => 'Other',
        };
    }
}
