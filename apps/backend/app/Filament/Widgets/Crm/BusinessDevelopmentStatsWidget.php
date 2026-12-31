<?php

namespace App\Filament\Widgets\Crm;

use App\Filament\Support\IndicatorStat;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;

/** Lead and opportunity counts for the BD overview (no values, no percentages). */
class BusinessDevelopmentStatsWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected function getColumns(): int|array
    {
        return ['default' => 1, 'md' => 2, 'xl' => 3];
    }

    protected function getStats(): array
    {
        $u = auth()->user();
        $stats = [];
        if ($u?->can(Permission::EnquiriesView->value)) {
            $open = Enquiry::query()->open()->count();
            $stats[] = IndicatorStat::make('Enquiries awaiting review', $open)->icon(Heroicon::OutlinedInboxStack)
                ->description($open > 0 ? 'Open enquiries to review or convert' : 'Nothing waiting')->attention($open > 0);
        }
        if ($u?->can(Permission::CrmLeadsView->value)) {
            $active = [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified];
            $total = Lead::query()->whereIn('status', $active)->count();
            $new = Lead::query()->where('status', LeadStatus::New)->count();
            $qualifying = Lead::query()->whereIn('status', [LeadStatus::Contacted, LeadStatus::Qualifying])->count();
            $overdue = Lead::query()->whereIn('status', $active)->whereDate('next_follow_up_on', '<', today())->count();
            $share = fn (int $n) => $total > 0 ? round($n / $total * 100, 1) : null;
            $stats[] = IndicatorStat::make('New leads', $new)->icon(Heroicon::OutlinedSparkles)
                ->description('Not yet contacted')->progress($share($new), $total > 0 ? "{$new} of {$total} active leads" : null, 'info');
            $stats[] = IndicatorStat::make('Leads being qualified', $qualifying)->icon(Heroicon::OutlinedFunnel)
                ->description('Contacted or qualifying')->progress($share($qualifying), $total > 0 ? "{$qualifying} of {$total} active leads" : null, 'primary');
            $stats[] = IndicatorStat::make('Leads overdue for follow-up', $overdue)->icon(Heroicon::OutlinedClock)
                ->description($overdue > 0 ? 'Follow-up date has passed' : 'All follow-ups on time')
                ->descriptionColor($overdue > 0 ? 'danger' : 'success')->attention($overdue > 0);
        }
        if ($u?->can(Permission::CrmOpportunitiesView->value)) {
            $open = CommercialOpportunity::query()->open()->count();
            $share = fn (int $n) => $open > 0 ? round($n / $open * 100, 1) : null;
            foreach ([
                ['In discovery or design', [PipelineStage::Discovery, PipelineStage::SolutionDesign], Heroicon::OutlinedMagnifyingGlass, 'info'],
                ['Proposal stage', [PipelineStage::ProposalPreparation, PipelineStage::ProposalSubmitted], Heroicon::OutlinedDocumentText, 'primary'],
                ['In negotiation', [PipelineStage::Negotiation], Heroicon::OutlinedScale, 'success'],
            ] as [$label, $stages, $icon, $color]) {
                $n = CommercialOpportunity::query()->whereIn('stage', $stages)->count();
                $stats[] = IndicatorStat::make($label, $n)->icon($icon)
                    ->progress($share($n), $open > 0 ? "{$n} of {$open} open opportunities" : null, $color)
                    ->description($open > 0 ? null : 'No open opportunities');
            }
        }

        return $stats;
    }
}
