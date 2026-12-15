<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Jobs\SendEnquiryAcknowledgement;
use App\Modules\Enquiries\Jobs\SendEnquiryNotification;
use App\Modules\Enquiries\Mail\EnquiryAcknowledgement;
use App\Modules\Enquiries\Mail\EnquiryReceived;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function validEnquiry(array $overrides = []): array
{
    return array_merge([
        'full_name' => 'Ada Example',
        'organisation' => 'Example Council',
        'email' => 'ada@example.test',
        'phone' => '+44 20 7946 0000',
        'country' => 'GB',
        'category' => 'cloud-devops',
        'budget' => '15k_50k',
        'expected_start' => now()->addMonth()->toDateString(),
        'description' => 'We would like to move two internal applications to AWS and automate deployments.',
        'privacy_acknowledged' => true,
        'website' => '',
        'form_elapsed_ms' => 25000,
    ], $overrides);
}

beforeEach(fn () => Queue::fake());

describe('POST /api/v1/enquiries', function () {
    it('stores a valid enquiry and returns only a safe reference', function () {
        $res = $this->postJson('/api/v1/enquiries', validEnquiry())->assertCreated();

        $ref = $res->json('data.reference');
        expect($ref)->toMatch('/^WZ-[2-9A-HJ-NP-Z]{8}$/')
            ->and(array_keys($res->json('data')))->toBe(['reference'])
            ->and($res->headers->get('Cache-Control'))->toContain('no-store');

        $e = Enquiry::query()->where('reference', $ref)->firstOrFail();
        expect($e->status)->toBe(EnquiryStatus::New)
            ->and($e->service_slug)->toBe('cloud-devops')
            ->and($e->privacy_notice_version)->toBe(config('whizzonby.enquiries.privacy_notice_version'))
            ->and($e->ip_hash)->toHaveLength(64)
            ->and($e->ip_hash)->not->toContain('127.0.0.1');
    });

    it('queues the team notification and acknowledgement after commit', function () {
        $this->postJson('/api/v1/enquiries', validEnquiry())->assertCreated();

        Queue::assertPushed(SendEnquiryNotification::class, 1);
        Queue::assertPushed(SendEnquiryAcknowledgement::class, 1);
    });

    it('allows personal email addresses and minimal optional fields', function () {
        $this->postJson('/api/v1/enquiries', validEnquiry([
            'email' => 'founder@gmail.com', 'organisation' => null, 'phone' => null, 'budget' => null, 'expected_start' => null,
        ]))->assertCreated();
    });

    it('rejects invalid submissions with field errors', function () {
        $this->postJson('/api/v1/enquiries', validEnquiry([
            'full_name' => '', 'email' => 'not-an-email', 'country' => 'XX', 'category' => 'astrology',
            'budget' => '1m', 'expected_start' => '2000-01-01', 'description' => 'short', 'privacy_acknowledged' => false,
        ]))->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => ['full_name', 'email', 'country', 'category', 'budget', 'expected_start', 'description', 'privacy_acknowledged']]]);

        expect(Enquiry::count())->toBe(0);
    });

    it('ignores attempts to set internal fields (mass assignment)', function () {
        $ref = $this->postJson('/api/v1/enquiries', validEnquiry([
            'status' => 'closed', 'assigned_to' => 1, 'reference' => 'WZ-HACKED00', 'id' => 999, 'spam_reason' => null,
        ]))->assertCreated()->json('data.reference');

        $e = Enquiry::query()->where('reference', $ref)->firstOrFail();
        expect($ref)->not->toBe('WZ-HACKED00')->and($e->status)->toBe(EnquiryStatus::New)->and($e->assigned_to)->toBeNull()->and($e->id)->not->toBe(999);
    });

    it('silently classifies honeypot submissions as spam without sending email', function () {
        $res = $this->postJson('/api/v1/enquiries', validEnquiry(['website' => 'https://spam.example']))->assertCreated();

        $e = Enquiry::query()->where('reference', $res->json('data.reference'))->firstOrFail();
        expect($e->status)->toBe(EnquiryStatus::Spam)->and($e->spam_reason)->toBe('honeypot');
        Queue::assertNothingPushed();
    });

    it('classifies implausibly fast submissions as spam', function () {
        $res = $this->postJson('/api/v1/enquiries', validEnquiry(['form_elapsed_ms' => 400]))->assertCreated();
        expect(Enquiry::where('reference', $res->json('data.reference'))->first()->spam_reason)->toBe('too_fast');
    });

    it('treats an identical resubmission as a duplicate (no second record or email)', function () {
        $first = $this->postJson('/api/v1/enquiries', validEnquiry())->assertCreated()->json('data.reference');
        $second = $this->postJson('/api/v1/enquiries', validEnquiry())->assertOk()->json('data.reference');

        expect($second)->toBe($first)->and(Enquiry::count())->toBe(1);
        Queue::assertPushed(SendEnquiryNotification::class, 1);
    });

    it('rate limits submissions per visitor', function () {
        config(['whizzonby.enquiries.per_ip_per_hour' => 2]);
        foreach (range(1, 2) as $i) {
            $this->postJson('/api/v1/enquiries', validEnquiry(['description' => "Distinct enquiry number $i about a cloud migration project."]))->assertCreated();
        }
        $this->postJson('/api/v1/enquiries', validEnquiry(['description' => 'A third distinct enquiry about something else entirely.']))
            ->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
    });

    it('trusts the forwarded client IP only with the internal token', function () {
        config(['whizzonby.internal_api_token' => 'test-internal-token-123', 'whizzonby.enquiries.per_ip_per_hour' => 1]);

        // Two different forwarded visitors, each within their own limit.
        $this->postJson('/api/v1/enquiries', validEnquiry(['description' => 'First visitor enquiry about cloud work.']), ['X-Internal-Token' => 'test-internal-token-123', 'X-Client-IP' => '203.0.113.10'])->assertCreated();
        $this->postJson('/api/v1/enquiries', validEnquiry(['description' => 'Second visitor enquiry about cloud work.']), ['X-Internal-Token' => 'test-internal-token-123', 'X-Client-IP' => '203.0.113.11'])->assertCreated();

        // A spoofed header without the token falls back to the socket IP (same as no header).
        $this->postJson('/api/v1/enquiries', validEnquiry(['description' => 'Direct caller one with spoofed header.']), ['X-Client-IP' => '198.51.100.1'])->assertCreated();
        $this->postJson('/api/v1/enquiries', validEnquiry(['description' => 'Direct caller two with another spoofed header.']), ['X-Client-IP' => '198.51.100.2'])->assertStatus(429);
    });

    it('never records the submitter IP in the audit log', function () {
        $this->postJson('/api/v1/enquiries', validEnquiry())->assertCreated();

        $log = AuditLog::where('event', 'enquiry.created')->firstOrFail();
        expect($log->ip_address)->toBeNull()->and($log->user_agent)->toBeNull()
            ->and($log->new_values['email'])->toBe('[redacted]')
            ->and($log->new_values['description'])->toBe('[redacted]');
    });
});

describe('enquiry notifications', function () {
    it('emails the verified recipient once and is idempotent', function () {
        Mail::fake();
        SiteSetting::create(['group' => 'system', 'key' => 'enquiry_notification_email', 'value' => 'team@example.test', 'is_verified' => true]);
        $e = Enquiry::factory()->create();

        (new SendEnquiryNotification($e->id))->handle();
        (new SendEnquiryNotification($e->id))->handle();

        Mail::assertSent(EnquiryReceived::class, 1);
        Mail::assertSent(EnquiryReceived::class, fn (EnquiryReceived $m) => $m->hasTo('team@example.test'));
        expect($e->fresh()->internal_notified_at)->not->toBeNull();
    });

    it('does not email an unverified recipient', function () {
        Mail::fake();
        SiteSetting::create(['group' => 'system', 'key' => 'enquiry_notification_email', 'value' => 'team@example.test', 'is_verified' => false]);
        $e = Enquiry::factory()->create();

        (new SendEnquiryNotification($e->id))->handle();

        Mail::assertNothingSent();
        expect($e->fresh()->internal_notified_at)->toBeNull();
    });

    it('sends the acknowledgement once, without repeating the message or promising a response time', function () {
        Mail::fake();
        $e = Enquiry::factory()->create();

        (new SendEnquiryAcknowledgement($e->id))->handle();
        (new SendEnquiryAcknowledgement($e->id))->handle();

        Mail::assertSent(EnquiryAcknowledgement::class, 1);
        $html = (new EnquiryAcknowledgement($e))->render();
        expect($html)->toContain($e->reference)->not->toContain($e->description)
            ->not->toMatch('/within \d+ (hours|days)/i');
    });

    it('keeps the enquiry when email delivery fails, and audits the permanent failure', function () {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP unavailable'));
        $e = Enquiry::factory()->create();

        expect(fn () => (new SendEnquiryAcknowledgement($e->id))->handle())->toThrow(RuntimeException::class);
        (new SendEnquiryAcknowledgement($e->id))->failed(new RuntimeException('SMTP unavailable'));

        expect(Enquiry::find($e->id))->not->toBeNull()->and($e->fresh()->acknowledged_at)->toBeNull()
            ->and(AuditLog::where('event', 'enquiry.acknowledgement_failed')->exists())->toBeTrue();
    });

    it('configures retries with backoff', function () {
        $job = new SendEnquiryNotification(1);
        expect($job->tries)->toBe(5)->and($job->backoff)->toBe([60, 300, 900, 3600]);
    });

    it('escapes submitted content in the internal email', function () {
        $e = Enquiry::factory()->create(['full_name' => '<script>alert(1)</script>', 'description' => 'Hello <img src=x onerror=alert(1)> world, please call.']);
        $html = (new EnquiryReceived($e))->render();

        expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<img src=x')
            ->toContain('&lt;script&gt;');
    });

    it('never notifies for spam', function () {
        Mail::fake();
        SiteSetting::create(['group' => 'system', 'key' => 'enquiry_notification_email', 'value' => 'team@example.test', 'is_verified' => true]);
        $e = Enquiry::factory()->status(EnquiryStatus::Spam)->create();

        (new SendEnquiryNotification($e->id))->handle();
        (new SendEnquiryAcknowledgement($e->id))->handle();

        Mail::assertNothingSent();
    });
});

describe('enquiry retention', function () {
    it('clears IP hashes and deletes old spam and expired enquiries', function () {
        $recent = Enquiry::factory()->create(['ip_hash' => str_repeat('a', 64)]);
        $old = Enquiry::factory()->create(['ip_hash' => str_repeat('b', 64)]);
        $old->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();
        $spam = Enquiry::factory()->status(EnquiryStatus::Spam)->create();
        $spam->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();
        $closed = Enquiry::factory()->status(EnquiryStatus::Closed)->create();
        Enquiry::query()->whereKey($closed->id)->update(['updated_at' => now()->subDays(800)]);

        $this->artisan('enquiries:prune')->assertSuccessful();

        expect($recent->fresh()->ip_hash)->not->toBeNull()
            ->and($old->fresh()->ip_hash)->toBeNull()
            ->and(Enquiry::find($spam->id))->toBeNull()
            ->and(Enquiry::find($closed->id))->toBeNull();
    });
});
