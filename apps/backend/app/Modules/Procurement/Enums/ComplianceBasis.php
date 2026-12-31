<?php

namespace App\Modules\Procurement\Enums;

/** What a compliance statement rests on (spec §17): kept distinct so policies are never presented as certification. */
enum ComplianceBasis: string
{
    use HasOptions;

    case ApprovedPolicy = 'approved_policy';
    case InternalCommitment = 'internal_commitment';
    case ImplementedControl = 'implemented_control';
    case IndependentCredential = 'independent_credential';

    public function label(): string
    {
        return match ($this) {
            self::ApprovedPolicy => 'Approved company policy',
            self::InternalCommitment => 'Internal commitment',
            self::ImplementedControl => 'Implemented technical control',
            self::IndependentCredential => 'Independently issued credential',
        };
    }
}
