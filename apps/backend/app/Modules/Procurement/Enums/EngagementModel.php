<?php

namespace App\Modules\Procurement\Enums;

/** Potential engagement models (spec §10). Not existing contractual commitments. */
enum EngagementModel: string
{
    use HasOptions;

    case FixedScope = 'fixed_scope';
    case Discovery = 'discovery';
    case DedicatedCapacity = 'dedicated_capacity';
    case Implementation = 'implementation';
    case Subcontracting = 'subcontracting';
    case SystemsIntegration = 'systems_integration';
    case Modernisation = 'modernisation';
    case Support = 'support';
    case NotSure = 'not_sure';

    public function label(): string
    {
        return match ($this) {
            self::FixedScope => 'Fixed-scope project',
            self::Discovery => 'Discovery and technical consultancy',
            self::DedicatedCapacity => 'Dedicated engineering capacity',
            self::Implementation => 'Technology implementation',
            self::Subcontracting => 'Subcontracting',
            self::SystemsIntegration => 'Systems integration',
            self::Modernisation => 'Application modernisation',
            self::Support => 'Ongoing technical support',
            self::NotSure => 'Not sure yet',
        };
    }
}
