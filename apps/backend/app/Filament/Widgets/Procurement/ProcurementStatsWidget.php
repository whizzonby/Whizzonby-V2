<?php

namespace App\Filament\Widgets\Procurement;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\OpportunityStatus;
use App\Modules\Procurement\Enums\RequestStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\DocumentRequest;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\PublicProcurement;
use App\Modules\Procurement\Readiness;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Headline procurement numbers, each shown only to roles allowed to see the underlying records. */
class ProcurementStatsWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected ?string $heading = 'At a glance';

    public static function canView(): bool
    {
        return ProcurementUi::can(Permission::ProcurementView);
    }

    protected function getStats(): array
    {
        $stats = [];
        if (ProcurementUi::can(Permission::OpportunitiesView)) {
            $open = Opportunity::query()->whereNotIn('status', array_map(fn ($s) => $s->value, Opportunity::CLOSED));
            $stats[] = Stat::make('Active opportunities', (clone $open)->count())
                ->description(sprintf('%d awaiting qualification · %d preparing a response',
                    (clone $open)->whereIn('status', [OpportunityStatus::Qualification, OpportunityStatus::GoNoGo])->count(),
                    (clone $open)->where('status', OpportunityStatus::PreparingResponse)->count()));
        }
        if (ProcurementUi::can(Permission::RequestsView)) {
            $stats[] = Stat::make('Pending document requests', DocumentRequest::query()->where('status', RequestStatus::Pending)->count())
                ->color('warning');
        }
        if (ProcurementUi::can(Permission::DocumentsView)) {
            $stats[] = Stat::make('Documents awaiting approval', DocumentVersion::query()->where('status', VersionStatus::InReview)->count())
                ->description(DocumentVersion::query()->where('scan_status', 'quarantined')->whereNotIn('status', [VersionStatus::Archived])->count().' uploads awaiting security review');
            $statements = collect(app(PublicProcurement::class)->documents())->where('is_capability_statement', true)->count();
            $stats[] = Stat::make('Published capability statements', $statements);
        }
        $soon = today()->addDays(60);
        $stats[] = Stat::make('Credentials expiring (60 days)', SupplierCredential::query()->whereNotNull('expiry_date')->whereBetween('expiry_date', [today(), $soon])->count())
            ->description(InsurancePolicy::query()->whereNotNull('expiry_date')->whereBetween('expiry_date', [today(), $soon])->count().' insurance policies expiring');
        $readiness = app(Readiness::class)->summary();
        $stats[] = Stat::make('Internal preparation progress', $readiness['percentage'] === null ? 'Not set' : $readiness['percentage'].'%')
            ->description("{$readiness['verified']} of {$readiness['applicable']} applicable items verified. Not a compliance or eligibility score.");
        if (ProcurementUi::can(Permission::EnquiriesView)) {
            $stats[] = Stat::make('Procurement enquiries (30 days)', Enquiry::query()->where('category', EnquiryCategory::Procurement)
                ->where('status', '!=', 'spam')->where('created_at', '>=', now()->subDays(30))->count());
        }

        return $stats;
    }
}
