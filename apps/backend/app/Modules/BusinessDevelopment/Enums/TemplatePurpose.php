<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Why a template exists. Direct marketing templates are deliberately not supported (spec §20, §39). */
enum TemplatePurpose: string
{
    use HasOptions;

    case EnquiryResponse = 'enquiry_response';
    case ExistingBusiness = 'existing_business';
    case Partnership = 'partnership';

    public function label(): string
    {
        return match ($this) {
            self::EnquiryResponse => 'Response to an enquiry',
            self::ExistingBusiness => 'Existing business communication',
            self::Partnership => 'Partnership discussion',
        };
    }
}
