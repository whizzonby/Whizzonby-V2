<?php

namespace App\Modules\Procurement;

use App\Modules\Content\Models\Service;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\OpportunityRequirement;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Support\Facades\DB;

/**
 * Model event wiring for the procurement module (registered by AppServiceProvider):
 * - keeps deadlines in step with the dates on their source records;
 * - invalidates the public procurement cache when anything it shows changes;
 * - re-checks approved capability statements when a claim they rely on changes, so a withdrawn
 *   project, an unverified fact or a lapsed credential stops distribution straight away (§24).
 */
final class ProcurementEvents
{
    private static bool $integrityQueued = false;

    public static function register(): void
    {
        $sync = fn () => app(DeadlineSync::class);

        Opportunity::saved(fn (Opportunity $o) => $sync()->forOpportunity($o));
        OpportunityRequirement::saved(fn (OpportunityRequirement $r) => $sync()->forRequirement($r));

        SupplierCredential::saved(function (SupplierCredential $c) use ($sync) {
            $sync()->forCredential($c);
            PublicProcurement::bump();
            self::checkStatementsAfterCommit();
        });
        InsurancePolicy::saved(function (InsurancePolicy $p) use ($sync) {
            $sync()->forInsurance($p);
            PublicProcurement::bump();
        });
        SupplierRegistration::saved(function (SupplierRegistration $r) use ($sync) {
            $sync()->forRegistration($r);
            PublicProcurement::bump();
        });
        DocumentVersion::saved(function (DocumentVersion $v) use ($sync) {
            if ($v->wasChanged(['status', 'review_date', 'expiry_date']) || $v->wasRecentlyCreated) {
                $sync()->forDocumentVersion($v->loadMissing('document'));
            }
        });

        foreach ([ProcurementDocument::class, ComplianceTopic::class] as $model) {
            $model::saved(fn () => PublicProcurement::bump());
            $model::deleted(fn () => PublicProcurement::bump());
        }

        // The supplier profile is built from company settings, which aren't part of the content version.
        SiteSetting::saved(fn () => PublicProcurement::bump());
        SiteSetting::deleted(fn () => PublicProcurement::bump());

        // Claims capability statements draw on.
        foreach ([SiteSetting::class, Service::class, Industry::class, Project::class] as $model) {
            $model::saved(fn () => self::checkStatementsAfterCommit());
            $model::deleted(fn () => self::checkStatementsAfterCommit());
        }
    }

    /** Runs the integrity check once, after the surrounding transaction commits. */
    private static function checkStatementsAfterCommit(): void
    {
        if (self::$integrityQueued || CapabilityStatements::isTransitioning()) {
            return;
        }
        self::$integrityQueued = true;
        DB::afterCommit(function () {
            self::$integrityQueued = false;
            app(CapabilityStatements::class)->checkIntegrity();
        });
    }
}
