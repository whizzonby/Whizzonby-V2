<?php

namespace App\Modules\Enquiries\Policies;

use App\Modules\Enquiries\Models\EnquiryNote;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

/** Notes are visible to anyone who can view enquiries, can be added by updaters, and are never edited or deleted. */
class EnquiryNotePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::EnquiriesView);
    }

    public function view(User $actor, EnquiryNote $note): bool
    {
        return $actor->canDo(Permission::EnquiriesView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::EnquiriesUpdate);
    }

    public function update(User $actor, EnquiryNote $note): bool
    {
        return false;
    }

    public function delete(User $actor, EnquiryNote $note): bool
    {
        return false;
    }
}
