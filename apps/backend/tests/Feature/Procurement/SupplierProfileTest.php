<?php

use App\Modules\Identity\Role;
use App\Modules\Procurement\Enums\ComplianceStatus;
use App\Modules\Procurement\Enums\VerificationStatus;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use App\Modules\Settings\Models\SiteSetting;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 4 §9, §17–§20: supplier profile, registrations, credentials, insurance and compliance.
| Nothing is public until verified; private fields never leave the server.
*/

beforeEach(function () {
    Storage::fake('procurement_documents');
});

/** Publishes a company fact the way an administrator would: set, verify, make public. */
function publishFact(string $group, string $key, string $value): void
{
    $s = SiteSetting::query()->firstOrNew(['group' => $group, 'key' => $key]);
    $s->value = $value;
    $s->save();
    $s->forceFill(['is_verified' => true, 'is_public' => true])->save();
}

function verifiedRegistration(array $attributes = []): SupplierRegistration
{
    $r = SupplierRegistration::query()->create($attributes + [
        'platform_name' => 'Central Digital Platform (Find a Tender)', 'jurisdiction' => 'England, Wales and Northern Ireland',
        'status' => 'registered', 'supplier_identifier' => 'PRIVATE-ID-123', 'official_url' => 'https://www.find-tender.service.gov.uk/',
        'evidence_path' => 'registrations/confirmation.pdf', 'internal_notes' => 'SECRET-NOTE',
    ]);
    $r->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true])->save();

    return $r->refresh();
}

describe('supplier profile', function () {
    it('is not offered until the registered legal name is verified and public', function () {
        $this->actingAs(admin());
        $this->getJson('/api/v1/procurement/profile')->assertNotFound();
        expect($this->getJson('/api/v1/procurement/overview')->json('data.sections.supplier_profile'))->toBeFalse();

        $legal = SiteSetting::query()->create(['group' => 'legal', 'key' => 'legal_name', 'value' => 'Whizzonby Ltd']);
        $this->getJson('/api/v1/procurement/profile')->assertNotFound(); // set but unverified

        $legal->forceFill(['is_verified' => true, 'is_public' => true])->save();
        $this->getJson('/api/v1/procurement/profile')->assertOk()->assertJsonPath('data.corporate.legal_name', 'Whizzonby Ltd');
    });

    it('reuses company settings and omits unverified fields entirely', function () {
        $this->actingAs(admin());
        publishFact('legal', 'legal_name', 'Whizzonby Ltd');
        publishFact('legal', 'company_number', '12345678');
        publishFact('company', 'country_of_incorporation', 'United Kingdom');
        SiteSetting::query()->create(['group' => 'legal', 'key' => 'vat_number', 'value' => 'GB999999973']); // unverified

        $data = $this->getJson('/api/v1/procurement/profile')->assertOk()->json('data');
        expect($data['corporate'])->toHaveKeys(['legal_name', 'company_number', 'company_number_url'])
            ->not->toHaveKey('vat_number')
            ->and($data['corporate']['company_number_url'])->toBe('https://find-and-update.company-information.service.gov.uk/company/12345678');
    });

    it('allowlists registration fields: no private identifier, notes or evidence', function () {
        $this->actingAs(admin());
        publishFact('legal', 'legal_name', 'Whizzonby Ltd');
        verifiedRegistration();

        $body = $this->getJson('/api/v1/procurement/profile')->assertOk()->getContent();
        expect($body)->toContain('Central Digital Platform')->not->toContain('PRIVATE-ID-123')
            ->not->toContain('SECRET-NOTE')->not->toContain('confirmation.pdf');

        SupplierRegistration::query()->firstOrFail()->forceFill(['show_identifier' => true])->save();
        expect($this->getJson('/api/v1/procurement/profile')->getContent())->toContain('PRIVATE-ID-123');
    });

    it('never shows registrations that are not registered, verified, current and public', function () {
        $this->actingAs(admin());
        publishFact('legal', 'legal_name', 'Whizzonby Ltd');
        verifiedRegistration(['platform_name' => 'Submitted platform', 'status' => 'submitted']);
        verifiedRegistration(['platform_name' => 'Expired platform', 'expiry_date' => today()->subDay()]);
        SupplierRegistration::query()->create(['platform_name' => 'Unverified platform', 'status' => 'registered', 'is_public' => true]);

        expect($this->getJson('/api/v1/procurement/profile')->json('data.registrations'))->toBe([]);
    });
});

describe('verification controls', function () {
    it('drops verification when a material field changes, which hides the record', function () {
        $this->actingAs(admin());
        $r = verifiedRegistration();
        $r->update(['supplier_identifier' => 'NEW-ID']);
        expect($r->refresh()->verification_status)->toBe(VerificationStatus::Unverified)->and($r->verified_at)->toBeNull();

        $r->update(['internal_notes' => 'harmless note']);
        expect(SupplierRegistration::query()->publiclyListed()->count())->toBe(0);
    });

    it('only lets verifiers verify or publish supplier records', function () {
        $this->actingAs(admin(Role::ProcurementManager));
        $c = SupplierCredential::query()->create(['name' => 'Cyber Essentials', 'issuer' => 'IASME', 'credential_type' => 'certification']);
        $c->verification_status = VerificationStatus::Verified;
        expect(fn () => $c->save())->toThrow(AuthorizationException::class);
        $c->refresh()->is_public = true;
        expect(fn () => $c->save())->toThrow(AuthorizationException::class);

        $this->actingAs(admin(Role::Administrator));
        $c->refresh()->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true])->save();
        expect($c->refresh()->verified_by)->not->toBeNull();
    });

    it('never presents an individual qualification as company accreditation', function () {
        $this->actingAs(admin());
        $c = SupplierCredential::query()->create(['name' => 'AWS Certified Solutions Architect', 'issuer' => 'AWS',
            'credential_type' => 'individual_qualification', 'holder_type' => 'individual', 'holder_name' => 'A. Engineer']);
        $c->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true])->save();
        expect($c->refresh()->is_public)->toBeFalse()->and(SupplierCredential::query()->publiclyListed()->count())->toBe(0);
    });

    it('removes expired, revoked or withdrawn credentials from public claims', function () {
        $this->actingAs(admin());
        foreach (['current' => ['expiry_date' => today()->addYear()], 'expired' => ['expiry_date' => today()->subDay()], 'revoked' => ['status' => 'revoked']] as $name => $extra) {
            $c = SupplierCredential::query()->create($extra + ['name' => $name, 'issuer' => 'Issuer', 'credential_type' => 'certification']);
            $c->forceFill(['verification_status' => VerificationStatus::Verified, 'is_public' => true])->save();
        }
        expect(SupplierCredential::query()->publiclyListed()->pluck('name')->all())->toBe(['current']);
    });

    it('keeps insurance private unless disclosure is approved, and never exposes the policy number', function () {
        $this->actingAs(admin());
        publishFact('legal', 'legal_name', 'Whizzonby Ltd');
        $p = InsurancePolicy::query()->create(['insurance_type' => 'professional_indemnity', 'provider' => 'Example Insurer',
            'policy_reference' => 'POL-SECRET-9', 'coverage_amount' => 1000000, 'currency' => 'GBP', 'expiry_date' => today()->addYear()]);
        $p->forceFill(['verification_status' => VerificationStatus::Verified])->save();
        expect($this->getJson('/api/v1/procurement/profile')->json('data.insurance'))->toBe([]);

        $p->forceFill(['disclosure_approved' => true])->save();
        $insurance = $this->getJson('/api/v1/procurement/profile')->json('data.insurance');
        expect($insurance[0])->toMatchArray(['type' => 'Professional indemnity', 'provider' => 'Example Insurer'])
            ->not->toHaveKey('coverage')
            ->and(json_encode($insurance))->not->toContain('POL-SECRET-9');

        $p->forceFill(['disclose_amount' => true])->save();
        expect($this->getJson('/api/v1/procurement/profile')->json('data.insurance.0.coverage'))->toBe('GBP 1,000,000');

        $this->travel(13)->months();
        expect(InsurancePolicy::query()->publiclyListed()->count())->toBe(0);
    });
});

describe('compliance statements', function () {
    it('shows only approved and published statements, with their basis', function () {
        $this->actingAs(admin());
        $this->seed(ProcurementSeeder::class);
        $this->getJson('/api/v1/procurement/compliance')->assertNotFound();

        $t = ComplianceTopic::query()->where('key', 'accessibility')->firstOrFail();
        $t->forceFill(['status' => ComplianceStatus::Published, 'approved_at' => now(), 'approved_fingerprint' => $t->fingerprint()])->save();

        $res = $this->getJson('/api/v1/procurement/compliance')->assertOk();
        expect($res->json('data.topics'))->toHaveCount(1)
            ->and($res->json('data.topics.0.basis.label'))->toBe('Implemented technical control');
    });

    it('takes a statement off the website when its approved text changes', function () {
        $this->actingAs(admin());
        $this->seed(ProcurementSeeder::class);
        $t = ComplianceTopic::query()->where('key', 'accessibility')->firstOrFail();
        $t->forceFill(['status' => ComplianceStatus::Published, 'approved_at' => now(), 'approved_fingerprint' => $t->fingerprint()])->save();

        $t->update(['summary' => 'We are fully WCAG certified.']);
        expect($t->refresh()->status)->toBe(ComplianceStatus::Draft)->and($t->approved_fingerprint)->toBeNull();
        $this->getJson('/api/v1/procurement/compliance')->assertNotFound();
    });

    it('requires a published policy behind any statement based on an approved policy', function () {
        $t = ComplianceTopic::query()->create(['key' => 'security-policy', 'title' => 'Information security policy', 'basis' => 'approved_policy', 'summary' => 'Summary']);
        expect($t->approvalBlockers())->not->toBeEmpty();
        $doc = procurementDocument(['visibility' => 'public', 'category' => 'policy']);
        $t->update(['procurement_document_id' => $doc->id]);
        expect($t->refresh()->approvalBlockers())->toBe([]);
    });

    it('sanitises rich text', function () {
        $t = ComplianceTopic::query()->create(['key' => 'x', 'title' => 'X', 'basis' => 'internal_commitment', 'summary' => 'S',
            'body' => '<p>ok</p><script>alert(1)</script><img src=x onerror=alert(1)>']);
        expect($t->refresh()->body)->not->toContain('<script')->not->toContain('onerror');
    });
});

it('never publishes internal opportunity data anywhere in the public API', function () {
    $this->actingAs(admin());
    Opportunity::query()->create(['title' => 'SECRET-TENDER', 'procuring_organisation' => 'Buyer']);
    $this->seed(ProcurementSeeder::class);
    foreach (['overview', 'capabilities', 'documents', 'profile', 'compliance'] as $endpoint) {
        expect($this->getJson("/api/v1/procurement/{$endpoint}")->getContent())->not->toContain('SECRET-TENDER');
    }
    expect($this->getJson('/api/v1/site/sitemap')->getContent())->not->toContain('opportunit');
});
