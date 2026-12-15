<?php

namespace App\Modules\Settings;

/** Publication status of a setting, as shown to administrators. */
enum SettingStatus: string
{
    case NotSet = 'not_set';
    case Unverified = 'unverified';
    case NeedsReverification = 'needs_reverification';
    case VerifiedNotPublic = 'verified_not_public';
    case VerifiedInternal = 'verified_internal';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::NotSet => 'Not set',
            self::Unverified => 'Unverified: not published',
            self::NeedsReverification => 'Changed: needs re-verification before it can be published',
            self::VerifiedNotPublic => 'Verified: not shown publicly',
            self::VerifiedInternal => 'Verified (internal use only)',
            self::Published => 'Published on the website',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Published, self::VerifiedInternal => 'success',
            self::NeedsReverification => 'danger',
            self::Unverified => 'warning',
            self::VerifiedNotPublic, self::NotSet => 'gray',
        };
    }
}
