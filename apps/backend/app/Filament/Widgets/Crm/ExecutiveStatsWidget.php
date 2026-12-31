<?php

namespace App\Filament\Widgets\Crm;

use App\Filament\Resources\Commercial\Proposals\ProposalResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Filament\Resources\Crm\Partnerships\PartnershipResource;
use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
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
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's headline counts (spec §7). Counts only, each linking to its list. A stat is
 * shown only to users allowed to see the underlying records; zero is shown as zero, never hidden.
 */
class ExecutiveStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    protected function getHeading(): ?string
    {
        return 'At a glance ('.DashboardPeriod::resolve($this->pageFilters)['label'].' where a period applies)';
    }

    protected function getStats(): array
    {
        $u = auth()->user();
        $p = DashboardPeriod::resolve($this->pageFilters);
        $stats = [];

        if ($u?->can(Permission::EnquiriesView->value)) {
            $stats[] = Stat::make('New enquiries', Enquiry::query()->where('status', '!=', EnquiryStatus::Spam)->whereBetween('created_at', [$p['from'], $p['until']])->count())
                ->description('Received in the period')->url(EnquiryResource::getUrl('index'));
            $stats[] = Stat::make('Unassigned enquiries', Enquiry::query()->open()->whereNull('assigned_to')->count())
                ->description('Open, no one assigned')->color('warning')->url(EnquiryResource::getUrl('index'));
        }
        if ($u?->can(Permission::CrmLeadsView->value)) {
            $stats[] = Stat::make('Qualified leads', Lead::query()->where('status', LeadStatus::Qualified)->count())
                ->description('Ready to convert')->url(LeadResource::getUrl('index'));
        }
        if ($u?->can(Permission::CrmOpportunitiesView->value)) {
            $stats[] = Stat::make('Active opportunities', CommercialOpportunity::query()->open()->count())
                ->description('Open in the pipeline')->url(OpportunityResource::getUrl('index'));
        }
        if ($u?->can(Permission::ProposalsView->value)) {
            $stats[] = Stat::make('Proposals awaiting review', Proposal::query()->where('status', ProposalStatus::InReview)->count())
                ->color('warning')->url(ProposalResource::getUrl('index'));
            $submitted = DB::table('proposal_events')->where('action', 'submitted')->whereBetween('created_at', [$p['from'], $p['until']])->distinct()->count('proposal_id');
            $stats[] = Stat::make('Proposals submitted', $submitted)->description('Recorded in the period')->url(ProposalResource::getUrl('index'));
        }
        if ($u !== null && (new TaskResource)::canViewAny()) {
            $stats[] = Stat::make('Overdue follow-ups', CrmTask::query()->overdue()
                ->when(! $u->can(Permission::CrmTasksViewAll->value), fn ($q) => $q->where('assigned_to', $u->id))->count())
                ->color('danger')->url(TaskResource::getUrl('index'));
        }
        if ($u?->can(Permission::PartnershipsView->value)) {
            $stats[] = Stat::make('Active partnerships', Partnership::query()->where('status', PartnershipStatus::Active)->count())
                ->description('Approved with evidence')->url(PartnershipResource::getUrl('index'));
        }
        if ($u?->can(Permission::OpportunitiesView->value)) {
            $stats[] = Stat::make('Tender deadlines (next 14 days)', Deadline::query()->active()->whereIn('kind', ['submission', 'clarification'])
                ->whereBetween('due_at', [now(), now()->addDays(14)])->count())->url(url(config('whizzonby.admin.path', 'admin').'/procurement/deadlines'));
        }
        if ($u?->can(Permission::RequestsView->value)) {
            $stats[] = Stat::make('Pending document requests', DocumentRequest::query()->where('status', 'pending')->count())
                ->url(url(config('whizzonby.admin.path', 'admin').'/procurement/document-requests'));
        }

        return $stats;
    }
}
