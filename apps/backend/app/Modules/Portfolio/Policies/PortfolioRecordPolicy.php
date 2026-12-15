<?php

namespace App\Modules\Portfolio\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\PortfolioRecord;
use App\Modules\Portfolio\PublicationStatus;

/**
 * Shared policy for projects, case studies and products. Workflow transitions (submit, approve,
 * publish, archive) are authorised separately inside PublicationWorkflow.
 */
class PortfolioRecordPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::PortfolioView);
    }

    public function view(User $actor, PortfolioRecord $record): bool
    {
        return $actor->canDo(Permission::PortfolioView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::PortfolioCreate);
    }

    /** Archived records are read-only until restored. */
    public function update(User $actor, PortfolioRecord $record): bool
    {
        return $actor->canDo(Permission::PortfolioUpdate) && $record->publication_status !== PublicationStatus::Archived;
    }

    /** Only drafts and archived records can be deleted (soft delete). Published content is unpublished or archived first. */
    public function delete(User $actor, PortfolioRecord $record): bool
    {
        return $actor->canDo(Permission::PortfolioArchive)
            && in_array($record->publication_status, [PublicationStatus::Draft, PublicationStatus::Archived], true);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    public function forceDelete(User $actor, PortfolioRecord $record): bool
    {
        return false;
    }

    public function restore(User $actor, PortfolioRecord $record): bool
    {
        return $actor->canDo(Permission::PortfolioArchive);
    }
}
