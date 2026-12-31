<?php

namespace App\Filament\Widgets\Crm;

use App\Filament\Resources\Commercial\Proposals\ProposalResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Filament\Resources\Crm\Partnerships\PartnershipResource;
use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Support\IndicatorStat;
use App\Filament\Support\Trend;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PartnershipStatus;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\DocumentRequest;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's headline counts (spec §7), with indicators: real period-over-period trends and
 * sparklines, progress against real totals, and highlighted cards when something needs action. Each links to its list. A stat is
 * shown only to users allowed to see the underlying records; zero is shown as zero, never hidden.
 */
class ExecutiveStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    /** Three per row on wide screens, so labels, badges and progress bars have room. */
    protected function getColumns(): int|array
    {
        return ['default' => 1, 'md' => 2, 'xl' => 3];
    }

    protected function getHeading(): ?string
    {
        return 'At a glance ('.DashboardPeriod::resolve($this->pageFilters)['label'].' where a period applies)';
    }

    protected function getStats(): array
    {
        $u = auth()->user();
        $p = DashboardPeriod::resolve($this->pageFilters);
        $period = ucfirst(str_replace('last ', '', $p['label']));
        $pct = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;
        $stats = [];

        if ($u?->can(Permission::EnquiriesView->value)) {
            $real = Enquiry::query()->where('status', '!=', EnquiryStatus::Spam);
            $trend = Trend::count($real->toBase(), 'created_at', $p['from'], $p['until']);
            $stats[] = IndicatorStat::make('New enquiries', $trend->current)->icon(Heroicon::OutlinedInboxArrowDown)
                ->badge($period, 'gray')->trend($trend)->url(EnquiryResource::getUrl('index'));

            $open = Enquiry::query()->open()->count();
            $unassigned = Enquiry::query()->open()->whereNull('assigned_to')->count();
            $stats[] = IndicatorStat::make('Unassigned enquiries', $unassigned)->icon(Heroicon::OutlinedUserMinus)
                ->description($open > 0 ? 'Open, with no one assigned' : 'No open enquiries')->attention($unassigned > 0)
                ->progress($pct($unassigned, $open), $open > 0 ? "{$unassigned} of {$open} open enquiries" : null, 'warning')
                ->url(EnquiryResource::getUrl('index'));
        }
        if ($u?->can(Permission::CrmLeadsView->value)) {
            $qualified = Lead::query()->where('status', LeadStatus::Qualified)->count();
            $activeLeads = Lead::query()->whereIn('status', [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualifying, LeadStatus::Qualified])->count();
            $stats[] = IndicatorStat::make('Qualified leads', $qualified)->icon(Heroicon::OutlinedStar)
                ->description('Ready to convert')
                ->progress($pct($qualified, $activeLeads), $activeLeads > 0 ? "{$qualified} of {$activeLeads} active leads" : null, 'success')
                ->url(LeadResource::getUrl('index'));
        }
        if ($u?->can(Permission::CrmOpportunitiesView->value)) {
            $created = Trend::count(CommercialOpportunity::query()->toBase(), 'created_at', $p['from'], $p['until']);
            $stats[] = IndicatorStat::make('Active opportunities', CommercialOpportunity::query()->open()->count())->icon(Heroicon::OutlinedBriefcase)
                ->trend($created)->description($created->current === 0 && $created->previous === 0 ? 'None created in the period' : $created->current.' created · '.$created->description())
                ->url(OpportunityResource::getUrl('index'));
        }
        if ($u?->can(Permission::ProposalsView->value)) {
            $inReview = Proposal::query()->where('status', ProposalStatus::InReview)->count();
            $stats[] = IndicatorStat::make('Proposals awaiting review', $inReview)->icon(Heroicon::OutlinedDocumentMagnifyingGlass)
                ->description($inReview > 0 ? 'Waiting for an approver' : 'Nothing waiting')->attention($inReview > 0)
                ->url(ProposalResource::getUrl('index'));
            $submitted = Trend::count(DB::table('proposal_events')->where('action', 'submitted'), 'created_at', $p['from'], $p['until']);
            $stats[] = IndicatorStat::make('Proposals submitted', $submitted->current)->icon(Heroicon::OutlinedPaperAirplane)
                ->badge($period, 'gray')->trend($submitted)->url(ProposalResource::getUrl('index'));
        }
        if ($u !== null && (new TaskResource)::canViewAny()) {
            $tasks = CrmTask::query()->when(! $u->can(Permission::CrmTasksViewAll->value), fn ($q) => $q->where('assigned_to', $u->id));
            $overdue = (clone $tasks)->overdue()->count();
            $stats[] = IndicatorStat::make('Overdue follow-ups', $overdue)->icon(Heroicon::OutlinedClock)
                ->description($overdue > 0 ? 'Past their due date' : 'All follow-ups on time')
                ->descriptionColor($overdue > 0 ? 'danger' : 'success')->attention($overdue > 0)
                ->url(TaskResource::getUrl('index'));
        }
        if ($u?->can(Permission::PartnershipsView->value)) {
            $stats[] = IndicatorStat::make('Active partnerships', Partnership::query()->where('status', PartnershipStatus::Active)->count())
                ->icon(Heroicon::OutlinedUserGroup)->description('Approved with evidence')->url(PartnershipResource::getUrl('index'));
        }
        if ($u?->can(Permission::OpportunitiesView->value)) {
            $due = Deadline::query()->active()->whereIn('kind', ['submission', 'clarification'])->whereBetween('due_at', [now(), now()->addDays(14)])->count();
            $stats[] = IndicatorStat::make('Tender deadlines', $due)->icon(Heroicon::OutlinedCalendarDays)->badge('Next 14 days', 'gray')
                ->description($due > 0 ? 'Submission or clarification due' : 'Nothing due in the next 14 days')->attention($due > 0, 'Due soon')
                ->url(url(config('whizzonby.admin.path', 'admin').'/procurement/deadlines'));
        }
        if ($u?->can(Permission::RequestsView->value)) {
            $pending = DocumentRequest::query()->where('status', 'pending')->count();
            $stats[] = IndicatorStat::make('Pending document requests', $pending)->icon(Heroicon::OutlinedDocumentArrowDown)
                ->description($pending > 0 ? 'Buyers waiting for access' : 'No requests waiting')->attention($pending > 0)
                ->url(url(config('whizzonby.admin.path', 'admin').'/procurement/document-requests'));
        }

        return $stats;
    }
}
