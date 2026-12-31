<?php

namespace App\Filament\Widgets\Procurement;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Support\IndicatorStat;
use App\Filament\Support\Trend;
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
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;

/** Headline procurement numbers, each shown only to roles allowed to see the underlying records. */
class ProcurementStatsWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected ?string $heading = 'At a glance';

    protected function getColumns(): int|array
    {
        return ['default' => 1, 'md' => 2, 'xl' => 3];
    }

    public static function canView(): bool
    {
        return ProcurementUi::can(Permission::ProcurementView);
    }

    protected function getStats(): array
    {
        $stats = [];
        if (ProcurementUi::can(Permission::OpportunitiesView)) {
            $open = Opportunity::query()->whereNotIn('status', array_map(fn ($s) => $s->value, Opportunity::CLOSED));
            $stats[] = IndicatorStat::make('Active opportunities', (clone $open)->count())->icon(Heroicon::OutlinedBriefcase)
                ->description(sprintf('%d awaiting qualification · %d preparing a response',
                    (clone $open)->whereIn('status', [OpportunityStatus::Qualification, OpportunityStatus::GoNoGo])->count(),
                    (clone $open)->where('status', OpportunityStatus::PreparingResponse)->count()));
        }
        if (ProcurementUi::can(Permission::RequestsView)) {
            $pending = DocumentRequest::query()->where('status', RequestStatus::Pending)->count();
            $stats[] = IndicatorStat::make('Pending document requests', $pending)->icon(Heroicon::OutlinedDocumentArrowDown)
                ->description($pending > 0 ? 'Buyers waiting for access' : 'No requests waiting')->attention($pending > 0);
        }
        if (ProcurementUi::can(Permission::DocumentsView)) {
            $awaiting = DocumentVersion::query()->where('status', VersionStatus::InReview)->count();
            $stats[] = IndicatorStat::make('Documents awaiting approval', $awaiting)->icon(Heroicon::OutlinedDocumentCheck)->attention($awaiting > 0)
                ->description(DocumentVersion::query()->where('scan_status', 'quarantined')->whereNotIn('status', [VersionStatus::Archived])->count().' uploads awaiting security review');
            $statements = collect(app(PublicProcurement::class)->documents())->where('is_capability_statement', true)->count();
            $stats[] = IndicatorStat::make('Published capability statements', $statements)->icon(Heroicon::OutlinedPresentationChartBar)
                ->description($statements > 0 ? 'Available to buyers in the library' : 'None published yet');
        }
        $soon = today()->addDays(60);
        $expiring = SupplierCredential::query()->whereNotNull('expiry_date')->whereBetween('expiry_date', [today(), $soon])->count();
        $stats[] = IndicatorStat::make('Credentials expiring', $expiring)->icon(Heroicon::OutlinedIdentification)->badge('Next 60 days', 'gray')->attention($expiring > 0, 'Renew soon')
            ->description(InsurancePolicy::query()->whereNotNull('expiry_date')->whereBetween('expiry_date', [today(), $soon])->count().' insurance policies expiring');
        $readiness = app(Readiness::class)->summary();
        $stats[] = IndicatorStat::make('Internal preparation progress', $readiness['percentage'] === null ? 'Not set' : $readiness['percentage'].'%')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)->description('Not a compliance or eligibility score')
            ->progress($readiness['percentage'] === null ? null : (float) $readiness['percentage'], "{$readiness['verified']} of {$readiness['applicable']} applicable items verified", 'primary');
        if (ProcurementUi::can(Permission::EnquiriesView)) {
            $trend = Trend::count(Enquiry::query()->where('category', EnquiryCategory::Procurement)->where('status', '!=', 'spam')->toBase(),
                'created_at', now()->subDays(29)->startOfDay(), now()->endOfDay());
            $stats[] = IndicatorStat::make('Procurement enquiries', $trend->current)->icon(Heroicon::OutlinedInboxArrowDown)
                ->badge('30 days', 'gray')->trend($trend);
        }

        return $stats;
    }
}
