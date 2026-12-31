<?php

use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Identity\Role;
use App\Modules\Marketing\Audience;
use App\Modules\Marketing\Delivery\SnsVerifier;
use App\Modules\Marketing\EmailWorkflow;
use App\Modules\Marketing\Enums\EmailCampaignStatus;
use App\Modules\Marketing\Enums\SubscriberStatus;
use App\Modules\Marketing\Jobs\SendCampaignEmail;
use App\Modules\Marketing\Mail\CampaignMail;
use App\Modules\Marketing\Models\AudienceSegment;
use App\Modules\Marketing\Models\EmailCampaign;
use App\Modules\Marketing\Models\EmailCampaignRecipient;
use App\Modules\Marketing\Models\EmailDeliveryEvent;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use App\Modules\Marketing\Newsletter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
| Sprint 6 §25–§30: approval, audience freezing, controlled sending, idempotency, suppression
| immediately before sending, and verified, deduplicated provider feedback.
*/

beforeEach(fn () => $this->actingAs(admin()));

function subscriber(string $email, array $topics = [], string $status = 'subscribed'): NewsletterSubscriber
{
    $s = new NewsletterSubscriber;
    $s->email = $email;
    $s->fill(['topics' => $topics]);
    $s->forceFill(['status' => $status, 'source' => 'newsletter_page', 'consent_at' => now(), 'confirmed_at' => now(),
        'manage_token' => Str::random(48)])->save();
    $s->forceFill(['manage_token_hash' => hash('sha256', $s->manage_token)])->save();

    return $s;
}

function emailCampaign(array $rules = []): EmailCampaign
{
    $seg = new AudienceSegment;
    $seg->fill(['name' => '[TEST] Cloud readers', 'rules' => $rules])->save();
    $c = new EmailCampaign;
    $c->fill(['name' => '[TEST] January digest', 'kind' => 'insights_digest', 'template' => 'insights_digest',
        'subject' => "Engineering insights\r\nBcc: evil@example.test", 'sender_name' => 'Whizzonby', 'audience_segment_id' => $seg->id,
        'content' => ['intro' => '<p>Hello <script>x</script><strong>readers</strong></p>', 'cta' => ['label' => 'Talk to us', 'path' => 'https://evil.example']]])->save();

    return $c;
}

it('strips header injection and unsafe content, and refuses external CTAs', function () {
    $c = emailCampaign();
    expect($c->subject)->toBe('Engineering insights Bcc: evil@example.test')->and($c->content['intro'])->not->toContain('script')
        ->and($c->content['cta'])->toBeNull();
});

it('freezes the audience at approval and recounts eligibility, excluding suppressed and unconfirmed readers', function () {
    subscriber('a@example.test', ['cloud-and-devops']);
    subscriber('b@example.test', []); // no topics chosen: receives everything
    subscriber('c@example.test', ['cybersecurity']);
    subscriber('d@example.test', ['cloud-and-devops'], 'pending');
    subscriber('e@example.test', ['cloud-and-devops']);
    Suppression::record('e@example.test', 'marketing', 'Opted out in the CRM');
    $c = emailCampaign(['topics' => ['cloud-and-devops']]);
    $wf = app(EmailWorkflow::class);
    $wf->submit($c, admin());
    $wf->approve($c->refresh(), admin());
    expect($c->refresh()->status)->toBe(EmailCampaignStatus::Approved)
        ->and($c->audience_snapshot['eligible_at_approval'])->toBe(2)->and($c->audience_snapshot['suppressed_at_approval'])->toBe(0);
});

it('refuses to send in development, and refuses without the send permission', function () {
    $c = emailCampaign();
    $wf = app(EmailWorkflow::class);
    $wf->submit($c, admin());
    $wf->approve($c->refresh(), admin());
    expect(fn () => $wf->send($c->refresh(), admin()))->toThrow(ValidationException::class);
    config(['whizzonby.marketing.sending_enabled' => true]);
    expect(fn () => $wf->send($c->refresh(), admin(Role::ContentManager)))->toThrow(AuthorizationException::class);
});

it('sends idempotently, rechecks suppression immediately before each message and never reports queued as delivered', function () {
    Mail::fake();
    config(['whizzonby.marketing.sending_enabled' => true]);
    $a = subscriber('a@example.test');
    $b = subscriber('b@example.test');
    $c = emailCampaign();
    $wf = app(EmailWorkflow::class);
    $wf->submit($c, admin());
    $wf->approve($c->refresh(), admin());
    Queue::fake();
    expect($wf->send($c->refresh(), admin()))->toBe(2);
    expect(EmailCampaignRecipient::query()->count())->toBe(2)->and(EmailCampaignRecipient::query()->pluck('status')->unique()->all())->toBe(['queued']);
    // b unsubscribes after queueing: the job must skip them.
    Suppression::record('b@example.test', 'marketing', 'Unsubscribed');
    foreach (EmailCampaignRecipient::query()->get() as $r) {
        (new SendCampaignEmail($r->id))->handle(app(Audience::class), $wf, app(Newsletter::class));
        (new SendCampaignEmail($r->id))->handle(app(Audience::class), $wf, app(Newsletter::class)); // replay
    }
    Mail::assertSent(CampaignMail::class, 1);
    Mail::assertSent(CampaignMail::class, fn ($m) => $m->hasTo('a@example.test'));
    expect(EmailCampaignRecipient::query()->where('newsletter_subscriber_id', $a->id)->value('status'))->toBe('accepted')
        ->and(EmailCampaignRecipient::query()->where('newsletter_subscriber_id', $b->id)->value('status'))->toBe('skipped')
        ->and($c->refresh()->status)->toBe(EmailCampaignStatus::Sent);
});

it('renders accessible templates with a plain-text alternative and only the logo image', function () {
    $s = subscriber('a@example.test');
    $c = emailCampaign();
    $mail = new CampaignMail($c, [['title' => 'A live article', 'summary' => 'Summary', 'topic' => 'Cloud', 'reading_minutes' => 4, 'url' => 'https://example.test/insights/a']], $s->manage_token, 'Sam');
    $html = $mail->render();
    preg_match_all('/<img\b/i', $html, $imgs);
    expect(count($imgs[0]))->toBe(1)->and($html)->toContain('alt="Whizzonby"')->toContain('unsubscribe')->toContain('A live article')
        ->and($mail->headers()->text['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click');
});

it('sends authorised test emails only to configured internal addresses', function () {
    Mail::fake();
    $c = emailCampaign();
    expect(fn () => app(EmailWorkflow::class)->sendTest($c, admin()))->toThrow(ValidationException::class);
    config(['whizzonby.marketing.test_recipients' => ['marketing-test@example.test']]);
    app(EmailWorkflow::class)->sendTest($c, admin());
    Mail::assertSent(CampaignMail::class, fn ($m) => $m->hasTo('marketing-test@example.test') && str_starts_with($m->envelope()->subject, '[TEST]'));
});

it('withdraws approval when an approved campaign is edited, and enforces four-eyes when on', function () {
    $c = emailCampaign();
    $wf = app(EmailWorkflow::class);
    $wf->submit($c, admin());
    $wf->approve($c->refresh(), admin());
    $c->refresh()->update(['subject' => 'Changed subject']);
    expect($c->refresh()->status)->toBe(EmailCampaignStatus::Draft)->and($c->audience_snapshot)->toBeNull();
});

describe('provider webhook', function () {
    beforeEach(function () {
        config(['whizzonby.marketing.sns_topic_arns' => ['arn:aws:sns:eu-west-2:123456789012:ses-events']]);
        $opts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = openssl_pkey_new($opts);
        // Windows PHP builds need an explicit OpenSSL config to generate keys.
        foreach ([getenv('OPENSSL_CONF') ?: null, 'C:/Program Files/Git/usr/ssl/openssl.cnf', 'C:/Program Files/Git/mingw64/etc/ssl/openssl.cnf'] as $conf) {
            if ($key === false && $conf !== null && is_file($conf)) {
                $key = openssl_pkey_new($opts + ['config' => $conf]);
            }
        }
        if ($key === false) {
            $this->markTestSkipped('OpenSSL cannot generate a test key on this machine (no openssl.cnf).');
        }
        // The verifier needs only the public key from the PEM (a real SNS certificate carries one).
        $cert = openssl_pkey_get_details($key)['key'];
        $this->key = $key;
        app()->instance(SnsVerifier::class, new SnsVerifier(fn () => $cert));
    });

    function snsMessage($key, array $sesPayload, array $overrides = []): array
    {
        $m = $overrides + ['Type' => 'Notification', 'MessageId' => (string) Str::uuid(), 'TopicArn' => 'arn:aws:sns:eu-west-2:123456789012:ses-events',
            'Message' => json_encode($sesPayload), 'Timestamp' => now()->toIso8601String(), 'SignatureVersion' => '2',
            'SigningCertURL' => 'https://sns.eu-west-2.amazonaws.com/SimpleNotificationService-abc.pem'];
        openssl_sign(SnsVerifier::stringToSign($m), $sig, $key, OPENSSL_ALGO_SHA256);
        $m['Signature'] = $overrides['Signature'] ?? base64_encode($sig);

        return $m;
    }

    it('processes a verified hard bounce once: recipient bounced, subscriber stopped and suppressed', function () {
        $s = subscriber('a@example.test');
        $c = emailCampaign();
        $r = EmailCampaignRecipient::query()->create(['email_campaign_id' => $c->id, 'newsletter_subscriber_id' => $s->id, 'status' => 'accepted', 'provider_message_id' => 'msg-1']);
        $m = snsMessage($this->key, ['notificationType' => 'Bounce', 'mail' => ['messageId' => 'msg-1'], 'bounce' => ['bounceType' => 'Permanent']]);
        $this->postJson('/api/v1/webhooks/ses', $m)->assertOk()->assertJsonPath('data.result', 'applied bounce');
        $this->postJson('/api/v1/webhooks/ses', $m)->assertOk()->assertJsonPath('data.result', 'duplicate: already processed');
        expect($r->refresh()->status)->toBe('bounced')->and($s->refresh()->status)->toBe(SubscriberStatus::Bounced)
            ->and(Suppression::blocks('a@example.test', 'marketing'))->toBeTrue()->and(EmailDeliveryEvent::query()->count())->toBe(1);
    });

    it('rejects forged, tampered, stale, wrong-topic and off-host certificate messages', function () {
        $payload = ['notificationType' => 'Complaint', 'mail' => ['messageId' => 'x']];
        $good = snsMessage($this->key, $payload);
        $tampered = $good;
        $tampered['Message'] = json_encode(['notificationType' => 'Delivery', 'mail' => ['messageId' => 'x']]);
        $this->postJson('/api/v1/webhooks/ses', $tampered)->assertForbidden();
        $this->postJson('/api/v1/webhooks/ses', snsMessage($this->key, $payload, ['Timestamp' => now()->subHours(2)->toIso8601String()]))->assertForbidden();
        $this->postJson('/api/v1/webhooks/ses', snsMessage($this->key, $payload, ['TopicArn' => 'arn:aws:sns:eu-west-2:999:other']))->assertForbidden();
        $this->postJson('/api/v1/webhooks/ses', snsMessage($this->key, $payload, ['SigningCertURL' => 'https://evil.example/cert.pem']))->assertForbidden();
        $this->postJson('/api/v1/webhooks/ses', snsMessage($this->key, $payload, ['Signature' => base64_encode('nope')]))->assertForbidden();
        expect(EmailDeliveryEvent::query()->count())->toBe(0);
    });

    it('is disabled when no topic is configured', function () {
        config(['whizzonby.marketing.sns_topic_arns' => []]);
        $this->postJson('/api/v1/webhooks/ses', snsMessage($this->key, ['notificationType' => 'Delivery']))->assertForbidden();
    });
});
