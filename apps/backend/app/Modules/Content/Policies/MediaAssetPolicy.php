<?php

namespace App\Modules\Content\Policies;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

class MediaAssetPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::MediaView);
    }

    public function view(User $actor, MediaAsset $asset): bool
    {
        return $actor->canDo(Permission::MediaView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::MediaManage);
    }

    public function update(User $actor, MediaAsset $asset): bool
    {
        return $actor->canDo(Permission::MediaManage);
    }

    public function delete(User $actor, MediaAsset $asset): bool
    {
        return $actor->canDo(Permission::MediaManage);
    }

    public function restore(User $actor, MediaAsset $asset): bool
    {
        return $actor->canDo(Permission::MediaManage);
    }

    public function forceDelete(User $actor, MediaAsset $asset): bool
    {
        return false;
    }
}
