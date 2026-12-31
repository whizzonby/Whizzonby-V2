<?php

use App\Modules\Analytics\Models\AnalyticsEvent;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\BusinessDevelopment\CrmPrivacy;
use App\Modules\BusinessDevelopment\Enums\MarketingStatus;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Marketing\Enums\SubscriberStatus;
use App\Modules\Marketing\Mail\NewsletterConfirmationMail;
use App\Modules\Marketing\Mail\SubscriptionConfirmedMail;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use App\Modules\Marketing\Newsletter;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/*
| Sprint 6 §21–§24 (ADR-049): double opt-in, neutral responses, token pages, one-click
| unsubscribe, suppression that survives erasure, and consent kept consistent with the CRM.
*/

beforeEach(function () {
    Mail::fake();
    insightsTopic('cloud-and-devops', 'Cloud and DevOps');
    insightsTopic('cybersecurity', 'Cybersecurity');
});

function subscribeVia($test, array $overrides = []): TestResponse
{
    return $test->postJson('/api/v1/newsletter/subscribe', $overrides + ['email' => 'reader@example.test', 'consent' => true,
        'source' => 'newsletter_page', 'topics' => ['cloud-and-devops', 'not-a-topic'], 'form_elapsed_ms' => 5000]);
}

function confirmationToken(): string
{
    $token = null;
    Mail::assertQueued(NewsletterConfirmationMail::class, function ($m) use (&$token) {
        $token = (fn () => $this->token)->call($m);

        return true;
    });

    return $token;
}

it('requires explicit consent and records consent evidence on a pending subscriber', function () {
    subscribeVia($this, ['consent' => false])->assertUnprocessable();
    subscribeVia($this)->assertStatus(202)->assertJsonPath('data.status', 'check_your_email');
    $s = NewsletterSubscriber::query()->firstOrFail();
    expect($s->status)->toBe(SubscriberStatus::Pending)->and($s->topics)->toBe(['cloud-and-devops'])
        ->and($s->consent_at)->not->toBeNull()->and($s->consent_text_version)->not->toBeEmpty()->and($s->privacy_notice_version)->not->toBeEmpty()
        ->and($s->source)->toBe('newsletter_page')->and($s->events()->pluck('action')->all())->toContain('subscribed', 'confirmation_sent');
    Mail::assertQueued(NewsletterConfirmationMail::class, 1);
});

it('confirms with the emailed token once, then the token is spent; expired tokens fail', function () {
    subscribeVia($this);
    $token = confirmationToken();
    $res = $this->postJson('/api/v1/newsletter/confirm', ['token' => $token])->assertOk()->assertJsonPath('data.confirmed', true);
    expect($res->json('data.manage_token'))->toHaveLength(48)
        ->and(NewsletterSubscriber::query()->first()->status)->toBe(SubscriberStatus::Subscribed);
    Mail::assertQueued(SubscriptionConfirmedMail::class);
    $this->postJson('/api/v1/newsletter/confirm', ['token' => $token])->assertJsonPath('data.confirmed', false);
    expect(AnalyticsEvent::query()->where('event', 'newsletter_confirmation')->count())->toBe(1);

    subscribeVia($this, ['email' => 'late@example.test']);
    $late = null;
    Mail::assertQueued(NewsletterConfirmationMail::class, function ($m) use (&$late) {
        $late = (fn () => $this->token)->call($m);

        return true;
    });
    $this->travel(8)->days();
    $this->postJson('/api/v1/newsletter/confirm', ['token' => $late])->assertJsonPath('data.confirmed', false);
});

it('answers neutrally for existing, suppressed and honeypot submissions and sends nothing to them', function () {
    Suppression::record('blocked@example.test', 'marketing', 'Test');
    subscribeVia($this, ['email' => 'blocked@example.test'])->assertStatus(202);
    subscribeVia($this, ['email' => 'bot@example.test', 'website' => 'http://spam'])->assertStatus(202);
    Mail::assertNothingQueued();
    expect(NewsletterSubscriber::query()->count())->toBe(0);
});

it('never subscribes someone who only sent an enquiry', function () {
    $this->postJson('/api/v1/enquiries', ['full_name' => 'Pat Example', 'email' => 'pat@example.test', 'country' => 'GB', 'category' => 'general',
        'description' => 'A genuine question about cloud migration.', 'privacy_acknowledged' => true, 'form_elapsed_ms' => 9000])->assertSuccessful();
    expect(NewsletterSubscriber::query()->count())->toBe(0);
});

it('manages preferences and unsubscribes with one click, without login or reason, and suppresses the address', function () {
    subscribeVia($this);
    $manage = $this->postJson('/api/v1/newsletter/confirm', ['token' => confirmationToken()])->json('data.manage_token');
    $this->getJson("/api/v1/newsletter/preferences/{$manage}")->assertOk()->assertJsonPath('data.email', 'r***@example.test')
        ->assertJsonMissingPath('data.id');
    $this->postJson("/api/v1/newsletter/preferences/{$manage}", ['topics' => ['cybersecurity']])->assertOk();
    expect(NewsletterSubscriber::query()->first()->topics)->toBe(['cybersecurity']);
    $this->postJson("/api/v1/newsletter/unsubscribe/{$manage}")->assertOk();
    $this->postJson("/api/v1/newsletter/unsubscribe/{$manage}")->assertOk(); // idempotent, neutral
    expect(NewsletterSubscriber::query()->first()->status)->toBe(SubscriberStatus::Unsubscribed)
        ->and(Suppression::blocks('reader@example.test', 'marketing'))->toBeTrue();
    $this->getJson("/api/v1/newsletter/preferences/{$manage}")->assertNotFound();
    // Resubscribing through the form can't silently undo the opt-out.
    subscribeVia($this);
    Mail::assertQueued(NewsletterConfirmationMail::class, 1);
});

it('keeps the suppression after erasure so the address is never re-added', function () {
    subscribeVia($this);
    $s = NewsletterSubscriber::query()->firstOrFail();
    app(Newsletter::class)->erase($s, admin());
    expect(NewsletterSubscriber::query()->count())->toBe(0)->and(Suppression::blocks('reader@example.test', 'marketing'))->toBeTrue();
});

it('synchronises consent with CRM contacts in both directions, with restrictions winning', function () {
    $contact = crmContact(['email' => 'reader@example.test']);
    subscribeVia($this);
    $manage = $this->postJson('/api/v1/newsletter/confirm', ['token' => confirmationToken()])->json('data.manage_token');
    expect($contact->refresh()->marketing_status)->toBe(MarketingStatus::OptedIn);
    $this->postJson("/api/v1/newsletter/unsubscribe/{$manage}");
    expect($contact->refresh()->marketing_status)->toBe(MarketingStatus::OptedOut);

    // A CRM opt-out suppresses the newsletter subscriber.
    $other = crmContact(['email' => 'second@example.test']);
    subscribeVia($this, ['email' => 'second@example.test']);
    $token = null;
    Mail::assertQueued(NewsletterConfirmationMail::class, function ($m) use (&$token) {
        $token = (fn () => $this->token)->call($m);

        return true;
    });
    $this->postJson('/api/v1/newsletter/confirm', ['token' => $token]);
    app(CrmPrivacy::class)->optOutOfMarketing($other, admin());
    expect(NewsletterSubscriber::query()->where('email', 'second@example.test')->first()->status)->toBe(SubscriberStatus::Suppressed);
});

it('stores token hashes only and keeps personal data out of the audit log', function () {
    subscribeVia($this);
    $s = NewsletterSubscriber::query()->firstOrFail();
    expect($s->confirm_token_hash)->toHaveLength(64)->and($s->toArray())->not->toHaveKey('confirm_token_hash');
    $logged = AuditLog::query()->where('auditable_type', $s->getMorphClass())->get(['old_values', 'new_values'])->toJson();
    expect($logged)->not->toContain('reader@example.test')->and(AuditLog::query()->where('auditable_type', $s->getMorphClass())->exists())->toBeTrue();
});
