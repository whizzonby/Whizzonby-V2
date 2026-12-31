<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\LeadWorkflow;
use App\Modules\BusinessDevelopment\Models\Lead;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use App\Modules\BusinessDevelopment\Reporting\CsvExport;
use App\Modules\BusinessDevelopment\Reporting\Forecasts;
use App\Modules\BusinessDevelopment\Reporting\Reports;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Models\Contract;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use Illuminate\Auth\Access\AuthorizationException;

/*
| Sprint 5 §31–§32, §35, §38: forecasting, reports, CSV export, permissions and API boundaries.
*/

beforeEach(fn () => $this->actingAs(admin()));

describe('forecasting', function () {
    it('reports per currency, weights only assigned probabilities, counts missing values separately and excludes closed work', function () {
        crmOpportunity(['estimated_value' => '100000', 'currency' => 'GBP', 'probability' => 50, 'expected_close_on' => '2027-03-15']);
        crmOpportunity(['estimated_value' => '40000', 'currency' => 'USD', 'probability' => 25]);
        crmOpportunity(['estimated_value' => '30000', 'currency' => 'GBP']); // no probability: not weighted
        crmOpportunity(); // no value
        $lost = crmOpportunity(['estimated_value' => '999999', 'currency' => 'GBP', 'probability' => 90]);
        app(PipelineWorkflow::class)->move($lost, admin(), PipelineStage::ClosedLost, 'Lost on price');

        $f = app(Forecasts::class)->summary();
        expect($f['open'])->toBe(['GBP' => '130000.00', 'USD' => '40000.00'])
            ->and($f['weighted'])->toBe(['GBP' => '50000.00', 'USD' => '10000.00'])
            ->and($f['weighted_by_period']['2027-03'])->toBe(['GBP' => '50000.00'])
            ->and($f['counts'])->toBe(['open' => 4, 'without_value' => 1, 'without_probability' => 1]);
    });

    it('reports confirmed contract value separately from estimates', function () {
        $c = new Contract;
        $c->fill(['title' => 'Retainer', 'contract_type' => 'retainer', 'agreed_value' => '18000', 'currency' => 'EUR', 'start_on' => today()]);
        $c->save();
        expect(app(Forecasts::class)->confirmedContracts())->toBe([]);
        app(ContractWorkflow::class)->confirmExecution($c, admin(), 'Signed by both parties; copy held in documents.');
        expect(app(Forecasts::class)->confirmedContracts())->toBe(['EUR' => '18000.00']);
    });
});

describe('reports', function () {
    it('states rates with their denominators and returns null (not 0%) when nothing was decided', function () {
        $period = Reports::period(null, null);
        expect(app(Reports::class)->wonLost($period['from'], $period['until'])['win_rate'])->toBeNull()
            ->and(app(Reports::class)->proposals($period['from'], $period['until'])['acceptance_rate'])->toBeNull()
            ->and(Reports::rate(1, 4))->toBe(25.0);
    });

    it('calculates lead conversion against leads created in the period', function () {
        foreach (range(1, 4) as $i) {
            $l = new Lead;
            $l->fill(['title' => "Lead {$i}", 'source' => 'referral']);
            $l->save();
            if ($i === 1) {
                app(LeadWorkflow::class)->move($l, admin(), LeadStatus::Qualifying);
                app(LeadWorkflow::class)->move($l, admin(), LeadStatus::Qualified);
                app(LeadWorkflow::class)->convert($l, admin());
            }
        }
        $period = Reports::period(null, null);
        $referral = collect(app(Reports::class)->leadSources($period['from'], $period['until']))->firstWhere('source', 'Referral');
        expect($referral)->toMatchArray(['created' => 4, 'converted' => 1, 'conversion_rate' => 25.0]);
    });

    it('computes win rate excluding withdrawn opportunities', function () {
        $wf = app(PipelineWorkflow::class);
        $wf->move(crmOpportunity(), admin(), PipelineStage::ClosedWon, null, 'Written award letter dated 3 Jan.');
        $wf->move(crmOpportunity(), admin(), PipelineStage::ClosedLost, 'Price');
        $wf->move(crmOpportunity(), admin(), PipelineStage::Withdrawn, 'Not a fit');
        $period = Reports::period(null, null);
        expect(app(Reports::class)->wonLost($period['from'], $period['until']))->toMatchArray(['won' => 1, 'lost' => 1, 'withdrawn' => 1, 'win_rate' => 50.0]);
    });
});

describe('CSV export', function () {
    it('neutralises spreadsheet formulas in text cells but leaves numbers alone', function () {
        expect(CsvExport::safe('=HYPERLINK("http://evil")'))->toBe("'=HYPERLINK(\"http://evil\")")
            ->and(CsvExport::safe('+44 20 7946 0000'))->toBe("'+44 20 7946 0000")
            ->and(CsvExport::safe('@SUM(A1)'))->toBe("'@SUM(A1)")
            ->and(CsvExport::safe('-cmd'))->toBe("'-cmd")
            ->and(CsvExport::safe(-12.5))->toBe('-12.5')
            ->and(CsvExport::safe('Normal text'))->toBe('Normal text');
    });

    it('requires the export permission and audits exports', function () {
        expect(fn () => app(CsvExport::class)->download(admin(Role::ProcurementManager), 'Pipeline', ['A'], [['x']]))->toThrow(AuthorizationException::class);
        $response = app(CsvExport::class)->download(admin(), 'Pipeline', ['Name'], [['=1+1']]);
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        expect($csv)->toContain("'=1+1")
            ->and(AuditLog::query()->where('event', 'report.exported')->exists())->toBeTrue();
    });
});

describe('permissions', function () {
    it('keeps content managers out of CRM and commercial records', function () {
        $cm = admin(Role::ContentManager);
        foreach ([Permission::CrmOrganisationsView, Permission::CrmContactsView, Permission::CommercialFinancialsView, Permission::ProposalsView,
            Permission::ContractsView, Permission::ReportsView] as $p) {
            expect($cm->canDo($p))->toBeFalse();
        }
    });

    it('gives procurement managers the CRM records a tender needs, but not commercial approvals', function () {
        $pm = admin(Role::ProcurementManager);
        expect($pm->canDo(Permission::CrmOrganisationsManage))->toBeTrue()->and($pm->canDo(Permission::CrmContactsManage))->toBeTrue()
            ->and($pm->canDo(Permission::ProposalsManage))->toBeTrue()->and($pm->canDo(Permission::ProposalsApprove))->toBeFalse()
            ->and($pm->canDo(Permission::ContractsExecute))->toBeFalse()->and($pm->canDo(Permission::CrmRecordsMerge))->toBeFalse();
    });

    it('separates preparing from approving for business development managers', function () {
        $bd = admin(Role::BusinessDevelopmentManager);
        expect($bd->canDo(Permission::ProposalsManage))->toBeTrue()->and($bd->canDo(Permission::ProposalsApprove))->toBeFalse()
            ->and($bd->canDo(Permission::QuotationsApprove))->toBeFalse()->and($bd->canDo(Permission::TaxRatesApprove))->toBeFalse()
            ->and($bd->canDo(Permission::ContractsExecute))->toBeFalse()->and($bd->canDo(Permission::PartnershipsApprove))->toBeFalse()
            ->and($bd->canDo(Permission::ReportsExport))->toBeTrue();
    });

    it('never grants viewers personal or financial data', function () {
        $v = admin(Role::Viewer);
        expect($v->canDo(Permission::CrmContactsView))->toBeFalse()->and($v->canDo(Permission::CommercialFinancialsView))->toBeFalse();
    });
});

describe('public API boundary', function () {
    it('exposes no CRM or commercial data publicly', function () {
        crmOrganisation(['name' => '[TEST] Secret Prospect Council']);
        crmOpportunity(['title' => '[TEST] Secret Deal']);
        foreach (['/api/v1/site/navigation', '/api/v1/site/sitemap', '/api/v1/procurement/overview', '/api/v1/procurement/documents', '/api/v1/services'] as $url) {
            $res = $this->getJson($url);
            expect($res->getContent())->not->toContain('Secret Prospect')->and($res->getContent())->not->toContain('Secret Deal');
        }
        expect(collect(app('router')->getRoutes()->getRoutes())->map->uri()->filter(fn ($u) => str_starts_with($u, 'api/') && preg_match('#/(crm|organisations|contacts|leads|commercial|proposals|quotations|contracts|partnerships|reports)(/|$)#', $u))->values()->all())
            ->toBe([]);
    });
});
