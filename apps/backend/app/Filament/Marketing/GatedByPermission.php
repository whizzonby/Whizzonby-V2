<?php

namespace App\Filament\Marketing;

use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Model;

/**
 * Server-side authorisation for Sprint 6 resources (spec §49). Each resource declares the
 * permission to view and the permission to change; Filament checks these on every page, action
 * and record. Deleting is off unless a resource opts in.
 */
trait GatedByPermission
{
    abstract protected static function viewPermission(): Permission;

    abstract protected static function managePermission(): Permission;

    public static function canViewAny(): bool
    {
        return MarketingUi::can(static::viewPermission());
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return MarketingUi::can(static::managePermission());
    }

    public static function canEdit(Model $record): bool
    {
        return MarketingUi::can(static::managePermission());
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
