<?php

namespace App\Modules\Enquiries\Policies;

use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

/** Enquiries contain personal data: access is limited to roles that handle them. */
class EnquiryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::EnquiriesView);
    }

    public function view(User $actor, Enquiry $enquiry): bool
    {
        return $actor->canDo(Permission::EnquiriesView);
    }

    /** Enquiries are only created by the public form, never in the admin panel. */
    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, Enquiry $enquiry): bool
    {
        return $actor->canDo(Permission::EnquiriesUpdate);
    }

    /** Erasure, e.g. for a data-subject deletion request. Audited. */
    public function delete(User $actor, Enquiry $enquiry): bool
    {
        return $actor->canDo(Permission::EnquiriesDelete);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
