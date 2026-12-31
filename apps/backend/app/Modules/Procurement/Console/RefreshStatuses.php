<?php

namespace App\Modules\Procurement\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\DeadlineSync;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\RegistrationStatus;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use App\Modules\Procurement\PublicProcurement;
use Illuminate\Console\Command;

/**
 * Daily housekeeping for date-driven states (spec §13, §19, §20, §24):
 * 1. Published document versions past their expiry date become Expired (grants revoked).
 * 2. Registrations past their expiry date become Expired.
 * 3. Capability statements whose source claims are no longer approved are flagged and withdrawn.
 * 4. Deadlines are re-synchronised from their sources.
 *
 * Public pages never depend on this running: every public query also checks dates itself.
 */
class RefreshStatuses extends Command
{
    protected $signature = 'procurement:refresh';

    protected $description = 'Expire documents and registrations, check capability statements and re-sync deadlines';

    public function handle(DocumentWorkflow $workflow, CapabilityStatements $statements, DeadlineSync $sync, AuditLogger $audit): int
    {
        $expired = 0;
        DocumentVersion::query()->with('document')->where('status', VersionStatus::Published)
            ->whereNotNull('expiry_date')->where('expiry_date', '<', today())->get()
            ->each(function (DocumentVersion $v) use ($workflow, &$expired) {
                $expired += (int) $workflow->expire($v);
            });

        $registrations = 0;
        SupplierRegistration::query()->where('status', RegistrationStatus::Registered)
            ->whereNotNull('expiry_date')->where('expiry_date', '<', today())->get()
            ->each(function (SupplierRegistration $r) use (&$registrations) {
                $r->status = RegistrationStatus::Expired;
                $r->save();
                $registrations++;
            });

        $flagged = $statements->checkIntegrity();

        SupplierCredential::query()->each(fn (SupplierCredential $c) => $sync->forCredential($c));
        InsurancePolicy::query()->each(fn (InsurancePolicy $p) => $sync->forInsurance($p));
        SupplierRegistration::query()->each(fn (SupplierRegistration $r) => $sync->forRegistration($r));
        DocumentVersion::query()->with('document')->whereIn('status', [VersionStatus::Published, VersionStatus::Superseded, VersionStatus::Withdrawn, VersionStatus::Expired])
            ->each(fn (DocumentVersion $v) => $sync->forDocumentVersion($v));

        PublicProcurement::bump();
        $counts = ['documents_expired' => $expired, 'registrations_expired' => $registrations, 'statements_flagged' => $flagged];
        if (array_sum($counts) > 0) {
            $audit->record('procurement.statuses_refreshed', description: 'Date-driven procurement statuses updated', new: $counts);
        }
        $this->info(json_encode($counts) ?: '');

        return self::SUCCESS;
    }
}
