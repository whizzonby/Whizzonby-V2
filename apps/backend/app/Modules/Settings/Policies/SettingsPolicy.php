<?php

namespace App\Modules\Settings\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Settings\Models\SiteSetting;

class SettingsPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::SettingsView);
    }

    public function update(User $actor, ?SiteSetting $setting = null): bool
    {
        return $actor->canDo(Permission::SettingsUpdate);
    }

    /** Marking a fact as verified, or making it public, takes a separate permission. */
    public function verify(User $actor, ?SiteSetting $setting = null): bool
    {
        return $actor->canDo(Permission::SettingsVerify);
    }
}
