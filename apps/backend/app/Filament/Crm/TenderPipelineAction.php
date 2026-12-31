<?php

namespace App\Filament\Crm;

use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\ProcurementLink;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Opportunity as Tender;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * "Link to sales pipeline" on a procurement tender (spec §27). Needs a go decision. Creates one
 * commercial opportunity (idempotent); once linked, the action becomes a link to it. The tender
 * keeps its own value fields; the opportunity owns the commercial estimate (ADR-042).
 */
final class TenderPipelineAction
{
    public static function make(): Action
    {
        return Action::make('pipeline')
            ->label(fn (Tender $record) => app(ProcurementLink::class)->linkedOpportunity($record) ? 'View sales opportunity' : 'Link to sales pipeline')
            ->icon(Heroicon::OutlinedViewColumns)->color('gray')
            ->visible(fn (Tender $record) => CrmUi::can(Permission::CrmOpportunitiesView)
                && (app(ProcurementLink::class)->linkedOpportunity($record) !== null || CrmUi::can(Permission::CrmOpportunitiesManage)))
            ->url(function (Tender $record) {
                $o = app(ProcurementLink::class)->linkedOpportunity($record);

                return $o ? OpportunityResource::getUrl('view', ['record' => $o]) : null;
            })
            ->requiresConfirmation()
            ->modalDescription('Creates a commercial opportunity for this tender so it appears in the pipeline and forecasts. It is counted once, through the opportunity.')
            ->action(function (Tender $record, Action $action) {
                try {
                    $o = app(ProcurementLink::class)->link($record, CrmUi::user());
                } catch (ValidationException|AuthorizationException $e) {
                    Notification::make()->title('Not linked')->body($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title("Linked to opportunity {$o->reference}")->success()->send();
                $action->redirect(OpportunityResource::getUrl('view', ['record' => $o]));
            });
    }
}
