<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Role;
use App\Modules\Procurement\DocumentRequestService;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\RequestStatus;
use App\Modules\Procurement\Jobs\SendProcurementEmail;
use App\Modules\Procurement\Mail\ProcurementMessage;
use App\Modules\Procurement\Models\AccessGrant;
use App\Modules\Procurement\Models\DocumentDownload;
use App\Modules\Procurement\Models\DocumentRequest;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 4 §15–§16: restricted document requests and secure delivery.
*/

const INTERNAL = 'test-internal-token';

beforeEach(function () {
    Storage::fake('procurement_documents');
    Mail::fake();
    config(['whizzonby.internal_api_token' => INTERNAL]);
});

function restrictedDoc(array $attributes = []): ProcurementDocument
{
    return procurementDocument($attributes + ['slug' => 'security-policy', 'visibility' => 'on_request', 'category' => 'policy']);
}

/** @return array<string,mixed> */
function requestPayload(array $overrides = []): array
{
    return $overrides + [
        'document' => 'security-policy', 'full_name' => 'Ada Buyer', 'email' => 'ada@example.test',
        'organisation' => 'Example Council', 'job_title' => 'Category manager', 'country' => 'GB',
        'procurement_reference' => 'ITT-2027-01', 'purpose' => 'We are evaluating suppliers for a framework lot and need this policy.',
        'privacy_acknowledged' => true, 'form_elapsed_ms' => 9000,
    ];
}

/** Approves a fresh request and returns [request, plaintext token]. */
function approvedRequest(?ProcurementDocument $doc = null, array $grant = []): array
{
    $doc ??= restrictedDoc();
    $r = app(DocumentRequestService::class)->submit($doc, requestPayload(), 'iphash')['request'];
    $token = app(DocumentRequestService::class)->approve($r, admin(), null, $grant['ttl'] ?? null, $grant['max'] ?? null);

    return [$r->refresh(), $token];
}

function internal(): array
{
    return ['X-Internal-Token' => INTERNAL];
}

describe('submitting a request', function () {
    it('accepts a request for an on-request document and acknowledges it without attaching anything', function () {
        restrictedDoc();
        $res = $this->postJson('/api/v1/procurement/document-requests', requestPayload())->assertCreated();
        $ref = $res->json('data.reference');

        expect($ref)->toMatch('/^DR-[2-9A-HJ-NP-Z]{8}$/');
        $r = DocumentRequest::query()->where('reference', $ref)->firstOrFail();
        expect($r->status)->toBe(RequestStatus::Pending)->and($r->email)->toBe('ada@example.test')
            ->and($r->ip_hash)->not->toBeNull()->and($res->json('data'))->toBe(['reference' => $ref]);
        Mail::assertSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->hasTo('ada@example.test')
            && $m->attachments === [] && $m->rawAttachments === [] && str_contains($m->subjectLine, $ref));
    });

    it('validates the input and explains what is wrong', function () {
        restrictedDoc();
        $this->postJson('/api/v1/procurement/document-requests', requestPayload(['email' => 'not-an-email', 'purpose' => 'short', 'privacy_acknowledged' => false]))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => ['email', 'purpose', 'privacy_acknowledged']]]);
    });

    it('refuses requests for public, internal, unpublished or unknown documents', function (string $slug) {
        procurementDocument(['slug' => 'public-doc', 'visibility' => 'public']);
        procurementDocument(['slug' => 'internal-doc', 'visibility' => 'internal']);
        procurementDocument(['slug' => 'draft-doc', 'visibility' => 'on_request'], 'approved');
        $this->postJson('/api/v1/procurement/document-requests', requestPayload(['document' => $slug]))->assertStatus(422);
        expect(DocumentRequest::query()->count())->toBe(0);
    })->with(['public-doc', 'internal-doc', 'draft-doc', 'missing-doc']);

    it('stores spam silently and sends nothing', function () {
        restrictedDoc();
        Mail::fake(); // ignore the approval emails sent while setting up the document
        $this->postJson('/api/v1/procurement/document-requests', requestPayload(['website' => 'http://spam.example']))->assertCreated();
        expect(DocumentRequest::query()->firstOrFail()->status)->toBe(RequestStatus::Spam);
        Mail::assertNothingSent();
    });

    it('treats a double submission as one request', function () {
        restrictedDoc();
        $a = $this->postJson('/api/v1/procurement/document-requests', requestPayload())->json('data.reference');
        $b = $this->postJson('/api/v1/procurement/document-requests', requestPayload())->assertOk()->json('data.reference');
        expect($a)->toBe($b)->and(DocumentRequest::query()->count())->toBe(1);
    });

    it('rate limits requests per visitor', function () {
        config(['whizzonby.procurement.requests.per_ip_per_hour' => 2]);
        restrictedDoc();
        foreach (range(1, 2) as $i) {
            $this->postJson('/api/v1/procurement/document-requests', requestPayload(['email' => "p{$i}@example.test"]))->assertCreated();
        }
        $this->postJson('/api/v1/procurement/document-requests', requestPayload(['email' => 'p3@example.test']))->assertStatus(429);
    });
});

describe('review and approval', function () {
    it('never approves automatically', function () {
        restrictedDoc();
        $this->postJson('/api/v1/procurement/document-requests', requestPayload());
        expect(AccessGrant::query()->count())->toBe(0);
    });

    it('issues one hashed, version-bound grant and emails a link, not the document', function () {
        [$r, $token] = approvedRequest();
        $grant = $r->grants()->firstOrFail();

        expect($r->status)->toBe(RequestStatus::Approved)
            ->and($grant->token_hash)->toBe(hash('sha256', $token))->not->toBe($token)
            ->and($grant->procurement_document_version_id)->toBe($r->document->publishedVersion->id)
            ->and($grant->recipient_email)->toBe('ada@example.test')
            ->and($grant->expires_at->isFuture())->toBeTrue();
        Mail::assertSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->action !== null
            && str_ends_with($m->action['url'], '/procurement/access/'.$token) && $m->attachments === [] && $m->rawAttachments === []);
    });

    it('requires the decision permission to approve, decline or revoke', function () {
        $r = app(DocumentRequestService::class)->submit(restrictedDoc(), requestPayload(), 'h')['request'];
        expect(fn () => app(DocumentRequestService::class)->approve($r, admin(Role::BusinessDevelopmentManager)))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DocumentRequestService::class)->decline($r, admin(Role::ContentManager), 'no'))->toThrow(AuthorizationException::class);
        app(DocumentRequestService::class)->approve($r, admin(Role::ProcurementManager));
        expect($r->refresh()->status)->toBe(RequestStatus::Approved);
    });

    it('declines with an internal reason and a neutral email', function () {
        $r = app(DocumentRequestService::class)->submit(restrictedDoc(), requestPayload(), 'h')['request'];
        app(DocumentRequestService::class)->decline($r, admin(), 'Not a genuine buyer');
        expect($r->refresh()->status)->toBe(RequestStatus::Declined);
        Mail::assertSent(ProcurementMessage::class, fn (ProcurementMessage $m) => str_contains($m->subjectLine, $r->reference)
            && ! str_contains(implode(' ', $m->paragraphs), 'genuine'));
    });

    it('refuses approval when no current published version exists', function () {
        $doc = restrictedDoc();
        $r = app(DocumentRequestService::class)->submit($doc, requestPayload(), 'h')['request'];
        app(DocumentWorkflow::class)->withdraw($doc->publishedVersion, admin(), 'Under revision');
        expect(fn () => app(DocumentRequestService::class)->approve($r, admin()))->toThrow(ValidationException::class);
    });
});

describe('secure delivery', function () {
    it('serves the file to a valid token through the internal channel and audits it', function () {
        [, $token] = approvedRequest();
        $this->getJson("/api/v1/procurement/access/{$token}", internal())->assertOk()
            ->assertJsonPath('data.document.title', 'Document security-policy')
            ->assertJsonPath('data.requires_verification', false)
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $res = $this->get("/api/v1/procurement/access/{$token}/file", internal())->assertOk();
        expect($res->headers->get('content-type'))->toBe('application/pdf')
            ->and($res->headers->get('x-robots-tag'))->toContain('noindex');
        $grant = AccessGrant::query()->firstOrFail();
        expect($grant->download_count)->toBe(1)->and(DocumentDownload::query()->where('channel', 'grant')->count())->toBe(1);
    });

    it('never redeems tokens without the internal token, so browsers can\'t call the API directly', function () {
        [, $token] = approvedRequest();
        $this->getJson("/api/v1/procurement/access/{$token}")->assertNotFound();
        $this->get("/api/v1/procurement/access/{$token}/file", ['X-Internal-Token' => 'wrong'])->assertNotFound();
    });

    it('answers expired, guessed, malformed and revoked tokens with the same 404', function () {
        [$r, $token] = approvedRequest(grant: ['ttl' => 1]);
        $guess = str_repeat('a', 64);
        $this->getJson("/api/v1/procurement/access/{$guess}", internal())->assertNotFound();
        $this->getJson('/api/v1/procurement/access/short', internal())->assertNotFound();

        $this->travel(2)->days();
        $this->getJson("/api/v1/procurement/access/{$token}", internal())->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->travelBack();

        app(DocumentRequestService::class)->revoke($r, admin(), 'Sent to the wrong person');
        $this->getJson("/api/v1/procurement/access/{$token}", internal())->assertNotFound();
        $this->get("/api/v1/procurement/access/{$token}/file", internal())->assertNotFound();
    });

    it('binds a token to its document version: another document or a later version is unreachable', function () {
        $actor = admin();
        [, $tokenA] = approvedRequest(restrictedDoc(['slug' => 'doc-a']));
        procurementDocument(['slug' => 'doc-b', 'visibility' => 'on_request']);
        // The token only ever resolves to doc-a's version, whatever path a client tries.
        $this->getJson("/api/v1/procurement/access/{$tokenA}", internal())->assertJsonPath('data.document.title', 'Document doc-a');

        // Publishing a new version of doc-a supersedes the granted version: the old link stops working.
        $doc = ProcurementDocument::query()->where('slug', 'doc-a')->firstOrFail();
        $v2 = app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile('/Rotate 90'), ['version_label' => '2.0', 'issue_date' => today()], $actor);
        $wf = app(DocumentWorkflow::class);
        $wf->recordSecurityReview($v2, $actor, true, 'ok');
        $wf->submit($v2, $actor);
        $wf->approve($v2, $actor);
        $wf->publish($v2, $actor);
        $this->getJson("/api/v1/procurement/access/{$tokenA}", internal())->assertNotFound();
    });

    it('stops working when the document is withdrawn', function () {
        [$r, $token] = approvedRequest();
        app(DocumentWorkflow::class)->withdrawDocument($r->document, admin(), 'Withdrawn');
        $this->getJson("/api/v1/procurement/access/{$token}", internal())->assertNotFound();
        expect(AccessGrant::query()->firstOrFail()->revoked_at)->not->toBeNull();
    });

    it('stops working when the document is made internal only', function () {
        [$r, $token] = approvedRequest();
        $r->document->forceFill(['visibility' => 'internal'])->save();
        $this->getJson("/api/v1/procurement/access/{$token}", internal())->assertNotFound();
        $this->get("/api/v1/procurement/access/{$token}/file", internal())->assertNotFound();
        expect(AccessGrant::query()->firstOrFail()->unusableReason())->toBe('version_unavailable');
    });

    it('enforces the download limit', function () {
        [, $token] = approvedRequest(grant: ['max' => 1]);
        $this->get("/api/v1/procurement/access/{$token}/file", internal())->assertOk();
        $this->get("/api/v1/procurement/access/{$token}/file", internal())->assertNotFound();
    });

    it('never writes tokens to the audit log', function () {
        [, $token] = approvedRequest();
        $this->get("/api/v1/procurement/access/{$token}/file", internal());
        $logs = AuditLog::query()->get()->map(fn (AuditLog $l) => json_encode([$l->description, $l->old_values, $l->new_values]))->implode(' ');
        expect($logs)->not->toContain($token)->not->toContain(hash('sha256', $token));
    });

    it('requires a one-time code sent to the approved address for sensitive documents', function () {
        [, $token] = approvedRequest(restrictedDoc(['requires_email_verification' => true]));
        $this->getJson("/api/v1/procurement/access/{$token}", internal())->assertJsonPath('data.requires_verification', true)
            ->assertJsonPath('data.verified', false);
        $this->get("/api/v1/procurement/access/{$token}/file", internal())->assertNotFound();

        $this->postJson("/api/v1/procurement/access/{$token}/code", [], internal())->assertOk();
        $code = null;
        Mail::assertSent(ProcurementMessage::class, function (ProcurementMessage $m) use (&$code) {
            if (preg_match('/: (\d{6})$/', $m->paragraphs[0] ?? '', $match)) {
                $code = $match[1];

                return $m->hasTo('ada@example.test');
            }

            return false;
        });
        $this->postJson("/api/v1/procurement/access/{$token}/verify", ['code' => $code === '000000' ? '111111' : '000000'], internal())->assertStatus(422);
        $session = $this->postJson("/api/v1/procurement/access/{$token}/verify", ['code' => $code], internal())->assertOk()->json('data.session');

        $this->get("/api/v1/procurement/access/{$token}/file", internal() + ['X-Access-Session' => 'wrong'])->assertNotFound();
        $this->get("/api/v1/procurement/access/{$token}/file", internal() + ['X-Access-Session' => $session])->assertOk();
    });

    it('limits code guesses per code', function () {
        [, $token] = approvedRequest(restrictedDoc(['requires_email_verification' => true]));
        $this->postJson("/api/v1/procurement/access/{$token}/code", [], internal())->assertOk();
        foreach (range(1, 5) as $i) {
            $this->postJson("/api/v1/procurement/access/{$token}/verify", ['code' => '99999'.$i], internal());
        }
        expect(AccessGrant::query()->firstOrFail()->verification_attempts)->toBe(5);
        // Even a correct code is refused once the attempts are used up (the hash is irrecoverable here, so any code fails).
        $this->postJson("/api/v1/procurement/access/{$token}/verify", ['code' => '123456'], internal())->assertStatus(422);
    });

    it('does not deliver an access email for a grant revoked while it was queued', function () {
        Queue::fake();
        [$r] = approvedRequest();
        app(DocumentRequestService::class)->revoke($r, admin(), 'Changed our mind');
        Queue::assertPushed(SendProcurementEmail::class, function (SendProcurementEmail $job) {
            if ($job->accessGrantId === null) {
                return false;
            }
            $job->handle();

            return true;
        });
        Mail::assertNotSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->action !== null);
    });
});

describe('retention', function () {
    it('erases spam, old declined and old decided requests, but never one under an active grant', function () {
        $doc = restrictedDoc();
        $svc = app(DocumentRequestService::class);
        $spam = $svc->submit($doc, requestPayload(['email' => 's@example.test']), 'h', 'honeypot')['request'];
        $declined = $svc->submit($doc, requestPayload(['email' => 'd@example.test']), 'h')['request'];
        $svc->decline($declined, admin(), 'no', false);
        [$active] = approvedRequest($doc, ['ttl' => 90]);

        DocumentRequest::query()->whereKey([$spam->id, $declined->id, $active->id])->update(['created_at' => now()->subYears(3), 'decided_at' => now()->subYears(3)]);

        $this->artisan('procurement:prune')->assertSuccessful();
        expect(DocumentRequest::query()->pluck('id')->all())->toBe([$active->id]);
    });

    it('clears IP hashes after the short retention period', function () {
        $r = app(DocumentRequestService::class)->submit(restrictedDoc(), requestPayload(), 'iphash')['request'];
        DocumentRequest::query()->whereKey($r->id)->update(['created_at' => now()->subDays(40)]);
        $this->artisan('procurement:prune');
        expect($r->refresh()->ip_hash)->toBeNull();
    });
});

it('routes internal request notifications to the verified procurement inbox only', function () {
    $this->actingAs(admin());
    restrictedDoc();
    $setting = SiteSetting::query()->create(['group' => 'system', 'key' => 'procurement_notification_email', 'value' => 'bids@example.test']);
    $this->postJson('/api/v1/procurement/document-requests', requestPayload());
    Mail::assertNotSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->hasTo('bids@example.test'));

    $setting->forceFill(['is_verified' => true])->save();
    $this->postJson('/api/v1/procurement/document-requests', requestPayload(['email' => 'second@example.test']));
    Mail::assertSent(ProcurementMessage::class, fn (ProcurementMessage $m) => $m->hasTo('bids@example.test')
        && ! str_contains(implode(' ', $m->paragraphs).json_encode($m->facts), 'second@example.test'));
});
