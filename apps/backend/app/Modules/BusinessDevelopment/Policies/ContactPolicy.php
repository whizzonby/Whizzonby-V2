<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Permission;

/** Contacts (personal data): crm.contacts.view / .manage. */
class ContactPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CrmContactsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CrmContactsManage;
    }
}
