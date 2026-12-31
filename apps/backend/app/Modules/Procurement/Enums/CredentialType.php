<?php

namespace App\Modules\Procurement\Enums;

/** Kinds of credential (spec §19). Individual qualifications are never presented as company accreditation. */
enum CredentialType: string
{
    use HasOptions;

    case Certification = 'certification';
    case Accreditation = 'accreditation';
    case Membership = 'membership';
    case IndividualQualification = 'individual_qualification';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Certification => 'Company certification',
            self::Accreditation => 'Company accreditation',
            self::Membership => 'Membership',
            self::IndividualQualification => 'Individual professional qualification',
            self::Other => 'Other credential',
        };
    }
}
