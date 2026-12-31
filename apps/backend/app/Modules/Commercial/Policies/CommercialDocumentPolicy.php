<?php

namespace App\Modules\Commercial\Policies;

use App\Modules\Commercial\Models\CommercialDocument;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Model;

/** Commercial documents: confidential ones need commercial.documents.confidential even to open the record. */
class CommercialDocumentPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CommercialDocumentsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CommercialDocumentsManage;
    }

    public function view(User $actor, Model $record): bool
    {
        return parent::view($actor, $record) && $record instanceof CommercialDocument
            && (! $record->is_confidential || $actor->canDo(Permission::CommercialDocumentsConfidential));
    }

    public function update(User $actor, Model $record): bool
    {
        return parent::update($actor, $record) && $this->view($actor, $record);
    }
}
