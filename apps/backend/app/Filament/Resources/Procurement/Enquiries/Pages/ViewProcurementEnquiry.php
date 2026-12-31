<?php

namespace App\Filament\Resources\Procurement\Enquiries\Pages;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Enquiries\Pages\ViewEnquiry;
use App\Filament\Resources\Procurement\Enquiries\ProcurementEnquiryResource;
use App\Filament\Resources\Procurement\Opportunities\OpportunityResource;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Opportunity;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * @property Enquiry $record
 */
class ViewProcurementEnquiry extends ViewEnquiry
{
    protected static string $resource = ProcurementEnquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            // Prepares the Sprint 5 CRM link: the opportunity keeps a reference to the enquiry.
            Action::make('createOpportunity')->label('Record as opportunity')->icon(Heroicon::OutlinedBriefcase)->color('gray')
                ->visible(fn () => ProcurementUi::can(Permission::OpportunitiesManage) && ! Opportunity::query()->where('enquiry_id', $this->record->id)->exists())
                ->requiresConfirmation()
                ->modalDescription('Creates an internal opportunity linked to this enquiry, using the opportunity title and tender reference the enquirer gave. Review and complete it before qualification.')
                ->action(function () {
                    $d = $this->record->procurementDetail;
                    $o = new Opportunity;
                    $o->fill([
                        'title' => $d?->opportunity_title ?: 'Enquiry '.$this->record->reference,
                        'procuring_organisation' => $this->record->organisation ?: 'Unknown organisation',
                        'country' => $this->record->country,
                        'tender_reference' => $d?->tender_reference,
                        'estimated_value' => $d?->estimated_value,
                        'currency' => $d?->estimated_value !== null ? $d->currency : null,
                        'submission_deadline' => $d?->submission_deadline?->setTime(12, 0),
                        'deadline_timezone' => 'Europe/London',
                        'priority' => 'medium',
                        'enquiry_id' => $this->record->id,
                        'internal_notes' => 'Created from procurement enquiry '.$this->record->reference.'. The submission deadline (if any) was given by the enquirer without a time: check it against the official notice.',
                    ]);
                    $o->save();
                    $this->redirect(OpportunityResource::getUrl('edit', ['record' => $o]));
                }),
        ];
    }
}
