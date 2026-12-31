<?php

use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\Models\TaxRate;
use App\Modules\Commercial\Money;
use App\Modules\Commercial\QuotationCalculator;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use App\Modules\Identity\Role;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §26–§27: quotation arithmetic (decimal-safe), tax rules and lifecycle.
*/

beforeEach(function () {
    Storage::fake('commercial_documents');
    $this->actingAs(admin());
});

describe('calculation rules', function () {
    it('rounds half-up per line and makes totals the sum of the lines', function () {
        $calc = app(QuotationCalculator::class);
        // 3 × 33.335 = 100.005 → 100.01 (half-up); a float would give 100.00 or 100.01 unpredictably.
        expect($calc->line(['quantity' => '3', 'unit_price' => '33.335'], 'GBP')['subtotal'])->toBe('100.01');

        $t = $calc->totals([
            ['quantity' => '2.5', 'unit_price' => '850.00', 'discount_percent' => '10', 'tax_percent' => '20'],
            ['quantity' => '1', 'unit_price' => '0.10', 'tax_percent' => '20'],
        ], 'GBP');
        // Line 1: 2125.00 − 212.50 = 1912.50; tax 382.50; total 2295.00. Line 2: 0.10 + 0.02 = 0.12.
        expect($t['lines'][0])->toBe(['subtotal' => '2125.00', 'discount' => '212.50', 'tax' => '382.50', 'total' => '2295.00'])
            ->and($t['lines'][1]['total'])->toBe('0.12')
            ->and($t['subtotal'])->toBe('2125.10')->and($t['discount_total'])->toBe('212.50')
            ->and($t['tax_total'])->toBe('382.52')->and($t['total'])->toBe('2295.12');
    });

    it('respects zero-decimal currencies', function () {
        expect(app(QuotationCalculator::class)->line(['quantity' => '3', 'unit_price' => '1000.50'], 'XOF')['subtotal'])->toBe('3002.00');
    });

    it('rejects negative quantities and prices, out-of-range percentages, non-numbers and unsupported currencies', function () {
        $calc = app(QuotationCalculator::class);
        foreach ([['quantity' => '-1', 'unit_price' => '10'], ['quantity' => '0', 'unit_price' => '10'], ['quantity' => '1', 'unit_price' => '-5'],
            ['quantity' => '1', 'unit_price' => '5', 'discount_percent' => '101'], ['quantity' => '1', 'unit_price' => '5', 'tax_percent' => '-1'],
            ['quantity' => 'abc', 'unit_price' => '5']] as $bad) {
            expect(fn () => $calc->line($bad, 'GBP'))->toThrow(ValidationException::class);
        }
        expect(fn () => $calc->totals([['quantity' => '1', 'unit_price' => '1']], 'BTC'))->toThrow(InvalidArgumentException::class);
    });

    it('never adds different currencies together', function () {
        expect(Money::totalsByCurrency([['100.00', 'GBP'], ['50.00', 'USD'], ['25.50', 'GBP'], [null, 'EUR']]))
            ->toBe(['GBP' => '125.50', 'USD' => '50.00']);
    });

    it('formats amounts for display only', function () {
        expect(Money::format('1234567.5', 'GBP'))->toBe('GBP 1,234,567.50')->and(Money::format('1500', 'XOF'))->toBe('XOF 1,500');
    });
});

function draftQuotation(array $attributes = []): Quotation
{
    $q = new Quotation;
    $q->fill($attributes + ['title' => '[TEST] Build quote', 'currency' => 'GBP', 'pricing_model' => 'fixed',
        'organisation_id' => crmOrganisation()->id, 'validity_on' => today()->addMonth()]);
    $q->save();

    return $q;
}

describe('tax rates', function () {
    it('only allows approved, active tax rates, and a rate change removes the approval', function () {
        $rate = new TaxRate;
        $rate->fill(['name' => 'Test VAT', 'rate' => '20.00', 'jurisdiction' => 'Test']);
        $rate->save();
        $q = draftQuotation();
        expect(fn () => app(QuotationWorkflow::class)->saveLines($q, admin(), [['description' => 'Work', 'unit' => 'day', 'quantity' => '1', 'unit_price' => '100', 'commercial_tax_rate_id' => $rate->id]]))
            ->toThrow(ValidationException::class);

        $rate->forceFill(['approved_by' => admin()->id, 'approved_at' => now()])->save();
        app(QuotationWorkflow::class)->saveLines($q, admin(), [['description' => 'Work', 'unit' => 'day', 'quantity' => '1', 'unit_price' => '100', 'commercial_tax_rate_id' => $rate->id]]);
        expect((string) $q->refresh()->tax_total)->toBe('20.00');

        $rate->update(['rate' => '17.50']);
        expect($rate->refresh()->approved_at)->toBeNull();
    });

    it('applies no tax by default: UK VAT is never assumed', function () {
        $q = draftQuotation();
        app(QuotationWorkflow::class)->saveLines($q, admin(), [['description' => 'Discovery', 'unit' => 'day', 'quantity' => '3', 'unit_price' => '800']]);
        expect((string) $q->refresh()->tax_total)->toBe('0.00')->and((string) $q->total)->toBe('2400.00');
    });
});

describe('lifecycle', function () {
    it('approves into an immutable version with a PDF, then locks the quotation until revised', function () {
        verifiedCompanyFacts();
        $preparer = admin(Role::BusinessDevelopmentManager);
        $q = draftQuotation();
        app(QuotationWorkflow::class)->saveLines($q, $preparer, [['description' => 'Implementation', 'unit' => 'fixed', 'quantity' => '1', 'unit_price' => '12000']]);
        app(QuotationWorkflow::class)->submitForReview($q, $preparer);
        $v = app(QuotationWorkflow::class)->approve($q->refresh(), admin());

        expect($q->refresh()->status)->toBe(QuotationStatus::Approved)
            ->and($v->snapshot['total_raw'])->toBe('12000.00')
            ->and($v->documentVersion->sha256)->toHaveLength(64)
            ->and(fn () => $q->update(['title' => 'Changed']))->toThrow(LogicException::class)
            ->and(fn () => app(QuotationWorkflow::class)->saveLines($q, admin(), []))->toThrow(ValidationException::class)
            ->and(fn () => $v->forceFill(['snapshot_sha256' => 'x'])->save())->toThrow(LogicException::class);

        app(QuotationWorkflow::class)->revise($q, $preparer);
        expect($q->refresh()->status)->toBe(QuotationStatus::Draft)->and($q->versions()->count())->toBe(1);
    });

    it('enforces four-eyes on quotations when enabled', function () {
        verifiedCompanyFacts();
        $p = ApprovalPolicy::query()->where('domain', 'quotations')->first() ?? new ApprovalPolicy;
        $p->domain = ApprovalDomain::Quotations;
        $p->four_eyes = true;
        $p->save();
        $author = admin();
        $q = draftQuotation();
        $this->actingAs($author);
        app(QuotationWorkflow::class)->saveLines($q, $author, [['description' => 'Work', 'unit' => 'day', 'quantity' => '1', 'unit_price' => '1']]);
        app(QuotationWorkflow::class)->submitForReview($q, $author);
        expect(fn () => app(QuotationWorkflow::class)->approve($q->refresh(), $author))->toThrow(ValidationException::class);
    });

    it('blocks approval while company facts are unverified', function () {
        $q = draftQuotation();
        app(QuotationWorkflow::class)->saveLines($q, admin(), [['description' => 'Work', 'unit' => 'day', 'quantity' => '1', 'unit_price' => '1']]);
        expect(fn () => app(QuotationWorkflow::class)->submitForReview($q, admin()))->toThrow(ValidationException::class);
    });
});
