<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Partnership lifecycle. Active needs recorded approval and evidence (spec §21). */
enum PartnershipStatus: string
{
    use HasOptions;

    case Identified = 'identified';
    case Contacted = 'contacted';
    case UnderDiscussion = 'under_discussion';
    case DueDiligence = 'due_diligence';
    case AgreementPending = 'agreement_pending';
    case Active = 'active';
    case Inactive = 'inactive';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Identified => 'Identified',
            self::Contacted => 'Contacted',
            self::UnderDiscussion => 'Under discussion',
            self::DueDiligence => 'Due diligence',
            self::AgreementPending => 'Agreement pending',
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Declined => 'Declined',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Identified => 'gray',
            self::Contacted => 'info',
            self::UnderDiscussion => 'info',
            self::DueDiligence => 'warning',
            self::AgreementPending => 'warning',
            self::Active => 'success',
            self::Inactive => 'gray',
            self::Declined => 'gray',
        };
    }
}
