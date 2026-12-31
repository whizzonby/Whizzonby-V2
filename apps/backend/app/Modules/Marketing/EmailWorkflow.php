<?php

namespace App\Modules\Marketing;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Insights\PublicInsights;
use App\Modules\Marketing\Enums\EmailCampaignStatus as S;
use App\Modules\Marketing\Jobs\SendCampaignEmail;
use App\Modules\Marketing\Mail\CampaignMail;
use App\Modules\Marketing\Models\EmailCampaign;
use App\Modules\Marketing\Models\EmailCampaignRecipient;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Email campaign workflow (spec §26, §28, §29):
 *   Draft ─submit→ In review ─approve (audience frozen)→ Approved ─send→ Sending → Sent
 *                    └return→ Draft                      └schedule→ Scheduled ─(due)→ Sending
 *   Draft | In review | Approved | Scheduled ─cancel→ Cancelled
 *
 * Approval (marketing.email.approve) freezes the audience definition and records the eligible
 * count; four-eyes applies (ApprovalDomain::EmailCampaigns). Sending is a separate permission
 * (marketing.email.send) and is refused unless MARKETING_SENDING_ENABLED is true for the
 * environment, so nothing reaches real subscribers during development. Every recipient is a unique
 * row (idempotent), eligibility is rechecked immediately before each message, and "queued" is
 * never reported as delivered. Test sends go only to configured internal addresses.
 */
class EmailWorkflow
{
    private static int $transitioning = 0;

    public function __construct(private readonly Audience $audience, private readonly ApprovalPolicies $policies) {}

    public static function isTransitioning(): bool
    {
        return self::$transitioning > 0;
    }

    /** @return list<string> */
    public function blockers(EmailCampaign $c): array
    {
        $out = [];
        if (blank($c->subject)) {
            $out[] = 'Add a subject line.';
        }
        if ($c->audience_segment_id === null) {
            $out[] = 'Choose the audience segment.';
        }
        $content = EmailContent::normalise($c->content);
        if ($content['intro'] === null && $content['sections'] === [] && $content['article_slugs'] === []) {
            $out[] = 'Write the email content.';
        }
        foreach ($content['article_slugs'] as $slug) {
            if (app(PublicInsights::class)->article($slug) === null) {
                $out[] = "The article \"{$slug}\" is not published.";
            }
        }

        return $out;
    }

    public function submit(EmailCampaign $c, User $actor): void
    {
        $this->authorise($actor, Permission::EmailCampaignsManage);
        $this->expect($c, [S::Draft]);
        if (($b = $this->blockers($c)) !== []) {
            throw ValidationException::withMessages(['campaign' => $b]);
        }
        $this->transition($c, S::InReview, $actor, 'submitted', ['submitted_by' => $actor->id]);
    }

    public function returnToDraft(EmailCampaign $c, User $actor, string $note): void
    {
        $this->authorise($actor, Permission::EmailCampaignsApprove);
        $this->expect($c, [S::InReview]);
        $this->transition($c, S::Draft, $actor, 'returned: '.mb_substr($note, 0, 200));
    }

    public function approve(EmailCampaign $c, User $actor): void
    {
        $this->authorise($actor, Permission::EmailCampaignsApprove);
        $this->expect($c, [S::InReview]);
        if (($b = $this->blockers($c)) !== []) {
            throw ValidationException::withMessages(['campaign' => $b]);
        }
        $selfNote = $this->policies->checkApproval(ApprovalDomain::EmailCampaigns, $actor, array_filter([$c->updated_by, $c->submitted_by]));
        $rules = $c->segment->rules ?? [];
        $preview = $this->audience->preview($rules);
        $this->transition($c, S::Approved, $actor, 'approved'.($selfNote ? " ({$selfNote})" : ''), [
            'approved_by' => $actor->id, 'approved_at' => now(),
            'audience_snapshot' => ['rules' => $rules, 'segment' => $c->segment?->name, 'eligible_at_approval' => $preview['eligible'],
                'suppressed_at_approval' => $preview['suppressed'], 'approved_at' => now()->toIso8601String()],
        ]);
    }

    /** Sends a [TEST] copy to configured internal addresses only. Returns the addresses used. @return list<string> */
    public function sendTest(EmailCampaign $c, User $actor): array
    {
        $this->authorise($actor, Permission::EmailCampaignsManage);
        $allowed = (array) config('whizzonby.marketing.test_recipients', []);
        if ($allowed === []) {
            throw ValidationException::withMessages(['test' => 'No authorised test recipients are configured (MARKETING_TEST_RECIPIENTS).']);
        }
        foreach ($allowed as $to) {
            Mail::mailer(app(Newsletter::class)->mailer('marketing'))->to($to)->send(new CampaignMail($c, $this->articles($c), null, null, true));
        }
        app(AuditLogger::class)->record('email_campaign.test_sent', $c, 'Test sent to '.count($allowed).' authorised address(es)');

        return $allowed;
    }

    public function send(EmailCampaign $c, User $actor): int
    {
        $this->authorise($actor, Permission::EmailCampaignsSend);
        $this->expect($c, [S::Approved, S::Scheduled]);
        if (! config('whizzonby.marketing.sending_enabled')) {
            throw ValidationException::withMessages(['send' => 'Sending to subscribers is disabled in this environment (MARKETING_SENDING_ENABLED). Use a test send.']);
        }
        $selfNote = $this->policies->checkPublication(ApprovalDomain::EmailCampaigns, $actor, $c->approved_by);

        return $this->dispatch($c, $actor, $selfNote);
    }

    public function cancel(EmailCampaign $c, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::EmailCampaignsManage);
        $this->expect($c, [S::Draft, S::InReview, S::Approved, S::Scheduled]);
        $this->transition($c, S::Cancelled, $actor, 'cancelled: '.mb_substr($reason, 0, 200));
    }

    /** Live article cards for the email (only published articles). @return list<array<string,mixed>> */
    public function articles(EmailCampaign $c): array
    {
        $site = rtrim((string) config('whizzonby.frontend_url'), '/');
        $out = [];
        foreach (EmailContent::normalise($c->content)['article_slugs'] as $slug) {
            $a = app(PublicInsights::class)->article($slug);
            if ($a !== null) {
                $out[] = ['title' => $a['title'], 'summary' => $a['summary'], 'topic' => $a['primary_topic']['title'] ?? null,
                    'reading_minutes' => $a['reading_minutes'], 'url' => $site.$a['href']];
            }
        }

        return $out;
    }

    /** Creates one recipient row per eligible subscriber (unique: re-running adds nobody twice) and queues them. */
    private function dispatch(EmailCampaign $c, User $actor, ?string $note): int
    {
        $rules = $c->audience_snapshot['rules'] ?? [];
        $n = 0;
        DB::transaction(function () use ($c, $actor, $note) {
            $this->transition($c, S::Sending, $actor, 'sending'.($note ? " ({$note})" : ''), ['sent_by' => $actor->id, 'sending_started_at' => now()]);
        });
        $this->audience->query($rules)->select(['id'])->chunkById(500, function ($rows) use ($c, &$n) {
            /** @var iterable<NewsletterSubscriber> $rows */
            foreach ($rows as $s) {
                $r = EmailCampaignRecipient::query()->firstOrCreate(
                    ['email_campaign_id' => $c->id, 'newsletter_subscriber_id' => $s->id],
                    ['status' => 'queued', 'queued_at' => now()],
                );
                if ($r->wasRecentlyCreated) {
                    SendCampaignEmail::dispatch($r->id)->afterCommit();
                    $n++;
                }
            }
        });
        app(AuditLogger::class)->record('email_campaign.sending', $c, "{$n} message(s) queued");

        return $n;
    }

    /** Marks the campaign Sent once no recipient is still queued. */
    public function finishIfDone(EmailCampaign $c): void
    {
        if ($c->status === S::Sending && ! $c->recipients()->where('status', 'queued')->exists()) {
            $this->transition($c, S::Sent, null, 'sent', ['sending_finished_at' => now()]);
        }
    }

    /** @param list<S> $allowed */
    private function expect(EmailCampaign $c, array $allowed): void
    {
        if (! in_array($c->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => "This can't be done while the campaign is ".strtolower($c->status->label()).'.']);
        }
    }

    private function authorise(User $actor, Permission $p): void
    {
        if (! $actor->canDo($p)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** @param array<string,mixed> $extra */
    private function transition(EmailCampaign $c, S $to, ?User $actor, string $what, array $extra = []): void
    {
        $from = $c->status;
        self::$transitioning++;
        try {
            $c->forceFill(['status' => $to] + $extra)->save();
        } finally {
            self::$transitioning--;
        }
        app(AuditLogger::class)->record('email_campaign.'.strtok($what, ' :('), $c, "Email campaign {$c->name}: {$from->label()} → {$to->label()}: {$what}");
    }
}
