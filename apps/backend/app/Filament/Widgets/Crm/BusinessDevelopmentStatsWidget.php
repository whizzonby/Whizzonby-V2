<?php

namespace App\Filament\Widgets\Crm;

use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Lead and opportunity counts for the BD overview (no values, no percentages). */
class BusinessDevelopmentStatsWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected function getStats(): array
    {
        $u = auth()->user();
        $stats = [];
        if ($u?->can(Permission::EnquiriesView->value)) {
            $stats[] = Stat::make('Enquiries awaiting review', Enquiry::query()->open()->count());
        }
        if ($u?->can(Permission::CrmLeadsView->value)) {
            $stats[] = Stat::make('New leads', Lead::query()->where('status', LeadStatus::New)->count());
            $stats[] = Stat::make('Leads being qualified', Lead::query()->whereIn('status', [LeadStatus::Contacted, LeadStatus::Qualifying])->count());
            $stats[] = Stat::make('Leads overdue for follow-up', Lead::query()->whereIn('status', [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified])
                ->whereDate('next_follow_up_on', '<', today())->count())->color('danger');
        }
        if ($u?->can(Permission::CrmOpportunitiesView->value)) {
            $stats[] = Stat::make('In discovery or design', CommercialOpportunity::query()->whereIn('stage', [PipelineStage::Discovery, PipelineStage::SolutionDesign])->count());
            $stats[] = Stat::make('Proposal stage', CommercialOpportunity::query()->whereIn('stage', [PipelineStage::ProposalPreparation, PipelineStage::ProposalSubmitted])->count());
            $stats[] = Stat::make('In negotiation', CommercialOpportunity::query()->where('stage', PipelineStage::Negotiation)->count());
        }

        return $stats;
    }
}
