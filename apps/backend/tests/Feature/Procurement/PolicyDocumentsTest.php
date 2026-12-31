<?php

use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\ProcurementDocument;
use Illuminate\Support\Facades\Storage;

/* Company policy documents: drafts only, idempotent, never overwrite reviewed work. */

beforeEach(function () {
    Storage::fake('procurement_documents');
    admin();
});

it('refuses to run until the company facts are verified and published', function () {
    $this->artisan('procurement:policy-documents')->assertFailed();
    expect(ProcurementDocument::query()->count())->toBe(0);
});

it('creates every policy as an unpublished draft and changes nothing on a dry run', function () {
    verifiedCompanyFacts();
    $this->artisan('procurement:policy-documents --dry-run')->assertSuccessful();
    expect(ProcurementDocument::query()->count())->toBe(0);

    $this->artisan('procurement:policy-documents')->assertSuccessful();
    $docs = ProcurementDocument::query()->with('versions')->get();
    expect($docs)->toHaveCount(count(require resource_path('policies/manifest.php')));
    foreach ($docs as $d) {
        expect($d->versions)->toHaveCount(1)->and($d->versions->first()->status)->toBe(VersionStatus::Draft);
    }
    $this->getJson('/api/v1/procurement/documents')->assertOk()->assertJsonCount(0, 'data');
});

it('never touches a document that has been reviewed, and only regenerates untouched drafts', function () {
    verifiedCompanyFacts();
    $this->artisan('procurement:policy-documents --only=data-protection-policy')->assertSuccessful();
    $doc = ProcurementDocument::query()->where('slug', 'data-protection-policy')->firstOrFail();
    $first = $doc->versions()->value('id');

    $this->artisan('procurement:policy-documents --only=data-protection-policy')->assertSuccessful();
    expect($doc->versions()->value('id'))->toBe($first); // skipped

    $this->artisan('procurement:policy-documents --only=data-protection-policy --replace-drafts')->assertSuccessful();
    expect($doc->versions()->count())->toBe(1)->and($doc->versions()->value('id'))->not->toBe($first);

    // Once someone moves it into review, regeneration is refused.
    DB::table('procurement_document_versions')->where('procurement_document_id', $doc->id)->update(['status' => 'in_review']);
    $current = $doc->versions()->value('id');
    $this->artisan('procurement:policy-documents --only=data-protection-policy --replace-drafts')->assertSuccessful();
    expect($doc->versions()->value('id'))->toBe($current);
});

it('approves and publishes final versions on instruction, replacing untouched drafts', function () {
    verifiedCompanyFacts();
    $this->artisan('procurement:policy-documents --only=data-protection-policy')->assertSuccessful();
    $this->artisan('procurement:policy-documents --only=data-protection-policy --approve-and-publish')->assertSuccessful();
    $doc = ProcurementDocument::query()->where('slug', 'data-protection-policy')->firstOrFail();
    $v = $doc->versions()->sole();
    expect($v->status)->toBe(VersionStatus::Published)->and($v->issue_date)->not->toBeNull()->and($v->review_date)->not->toBeNull();
    $this->getJson('/api/v1/procurement/documents')->assertOk()->assertJsonPath('data.0.slug', 'data-protection-policy');
    // Published documents are never regenerated.
    $this->artisan('procurement:policy-documents --only=data-protection-policy --approve-and-publish')->assertSuccessful();
    expect($doc->versions()->sole()->id)->toBe($v->id);
});
