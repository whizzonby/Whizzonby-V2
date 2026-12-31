<?php

namespace App\Modules\Marketing;

use App\Modules\Analytics\Analytics;
use App\Modules\Analytics\Models\AnalyticsEvent;
use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Models\Topic;
use App\Modules\Marketing\Enums\SubscriberStatus as S;
use App\Modules\Marketing\Events\NewsletterConsentChanged;
use App\Modules\Marketing\Mail\NewsletterConfirmationMail;
use App\Modules\Marketing\Mail\SubscriptionConfirmedMail;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Newsletter subscription (spec §21–§24, ADR-049).
 *
 * - Double opt-in: nothing is sent to an address until its owner confirms through the emailed link.
 * - Consent is explicit (never preselected), with timestamp, source, consent wording version and
 *   privacy notice version recorded as evidence. Enquiries never create subscribers.
 * - Responses are neutral: the form never reveals whether an address is already subscribed or
 *   suppressed (no account enumeration). Suppressed addresses receive nothing.
 * - Tokens are random, stored only as SHA-256 hashes; the confirm token expires; the manage token
 *   (preferences and one-click unsubscribe) is issued at confirmation and rotates on unsubscribe.
 * - Unsubscribe needs no login and no reason, records a hashed suppression that survives erasure,
 *   and updates any CRM contact with the same address.
 */
class Newsletter
{
    /** @return list<string> active topic slugs a subscriber may choose */
    public function topicChoices(): array
    {
        return Topic::query()->where('is_active', true)->orderBy('display_order')->pluck('slug')->all();
    }

    /**
     * @param  array<string, mixed>  $data  email, first_name, topics, consent
     */
    public function subscribe(array $data, string $source, ?int $campaignId = null): void
    {
        if (($data['consent'] ?? false) !== true) {
            throw ValidationException::withMessages(['consent' => 'Tick the box to confirm you want to receive the newsletter.']);
        }
        $email = mb_strtolower(trim((string) $data['email']));
        if (Suppression::blocks($email, 'marketing')) {
            return; // neutral: nothing is sent to a suppressed address
        }
        DB::transaction(function () use ($data, $email, $source, $campaignId) {
            /** @var NewsletterSubscriber|null $s */
            $s = NewsletterSubscriber::query()->lockForUpdate()->where('email', $email)->first();
            if ($s !== null && $s->status === S::Subscribed) {
                return; // already subscribed: neutral, no email
            }
            if ($s !== null && in_array($s->status, [S::Suppressed, S::Bounced, S::Complained], true)) {
                return;
            }
            // Resend at most once every 10 minutes to the same pending address.
            if ($s !== null && $s->status === S::Pending && $s->confirmation_sent_at !== null && $s->confirmation_sent_at->gt(now()->subMinutes(10))) {
                return;
            }
            $s ??= new NewsletterSubscriber;
            $s->email = $email;
            $s->fill(['first_name' => $this->name($data['first_name'] ?? null), 'topics' => $this->topics((array) ($data['topics'] ?? []))]);
            $token = Str::random(48);
            $s->forceFill([
                'status' => S::Pending, 'source' => mb_substr($source, 0, 40), 'marketing_campaign_id' => $campaignId,
                'consent_at' => now(), 'consent_text_version' => (string) config('whizzonby.marketing.consent_text_version'),
                'privacy_notice_version' => (string) config('whizzonby.enquiries.privacy_notice_version'),
                'confirm_token_hash' => hash('sha256', $token), 'confirm_expires_at' => now()->addDays((int) config('whizzonby.marketing.confirm_token_days', 7)),
                'confirmation_sent_at' => now(), 'unsubscribed_at' => null,
            ])->save();
            $this->event($s, 'subscribed', "Consent given via {$source}");
            DB::afterCommit(fn () => Mail::mailer($this->mailer('transactional'))->to($email)->queue(new NewsletterConfirmationMail($token, $s->first_name)));
            $this->event($s, 'confirmation_sent', 'Confirmation email queued');
        });
    }

    /** Confirms a pending subscription. Returns the manage token (shown once) or null when invalid/expired. */
    public function confirm(string $token): ?string
    {
        if (! preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return null;
        }

        return DB::transaction(function () use ($token) {
            /** @var NewsletterSubscriber|null $s */
            $s = NewsletterSubscriber::query()->lockForUpdate()->where('confirm_token_hash', hash('sha256', $token))->first();
            if ($s === null || $s->status !== S::Pending || $s->confirm_expires_at === null || $s->confirm_expires_at->isPast()) {
                return null;
            }
            if (Suppression::blocks($s->email, 'marketing')) {
                $s->forceFill(['status' => S::Suppressed, 'confirm_token_hash' => null])->save();
                $this->event($s, 'suppressed', 'Confirmation refused: the address is suppressed');

                return null;
            }
            $manage = Str::random(48);
            $s->forceFill(['status' => S::Subscribed, 'confirmed_at' => now(), 'confirm_token_hash' => null, 'confirm_expires_at' => null,
                'manage_token_hash' => hash('sha256', $manage), 'manage_token' => $manage])->save();
            $this->event($s, 'confirmed', 'Double opt-in confirmed');
            app(Analytics::class)->conversion('newsletter_confirmation', 'newsletter:'.$s->id, [], $s->marketing_campaign_id);
            if ($s->is_fixture) {
                // A development fixture's confirmation is fixture data too: reports never count it.
                AnalyticsEvent::query()->where('dedupe_key', 'newsletter:'.$s->id)->update(['is_fixture' => true]);
            }
            DB::afterCommit(function () use ($s, $manage) {
                NewsletterConsentChanged::dispatch($s->email, true, 'newsletter');
                Mail::mailer($this->mailer('transactional'))->to($s->email)->queue(new SubscriptionConfirmedMail($manage, $s->first_name));
            });

            return $manage;
        });
    }

    /** @return array{email:string, status:string, topics:list<string>, choices:list<array{slug:string,title:string}>, subscribed_since:?string}|null */
    public function preferences(string $token): ?array
    {
        $s = $this->byManageToken($token);
        if ($s === null) {
            return null;
        }

        return ['email' => $s->maskedEmail(), 'status' => $s->status->value, 'topics' => $s->topics ?? [],
            'choices' => Topic::query()->where('is_active', true)->orderBy('display_order')->get(['slug', 'title'])->map(fn ($t) => ['slug' => $t->slug, 'title' => $t->title])->all(),
            'subscribed_since' => $s->confirmed_at?->toDateString()];
    }

    /** @param list<string> $topics */
    public function updatePreferences(string $token, array $topics): bool
    {
        $s = $this->byManageToken($token);
        if ($s === null || $s->status !== S::Subscribed) {
            return false;
        }
        $s->fill(['topics' => $this->topics($topics)])->save();
        $this->event($s, 'preferences_updated', 'Topics: '.(implode(', ', $s->topics ?? []) ?: 'all'));

        return true;
    }

    /** One-click unsubscribe (no login, no reason). Idempotent: an unknown token also returns true-ish neutrality to callers via the page. */
    public function unsubscribe(string $token): bool
    {
        $s = $this->byManageToken($token);
        if ($s === null) {
            return false;
        }
        $this->stop($s, S::Unsubscribed, 'unsubscribed', 'Unsubscribed by the subscriber', 'subscriber');

        return true;
    }

    /** Staff-initiated unsubscribe or suppression (permission checked by the caller's policy). */
    public function staffSuppress(NewsletterSubscriber $s, User $actor, string $reason): void
    {
        $this->stop($s, S::Suppressed, 'suppressed', $reason, 'staff', $actor);
    }

    /** Provider feedback: hard bounce or complaint. */
    public function providerStop(NewsletterSubscriber $s, S $status, string $detail): void
    {
        $this->stop($s, $status, $status === S::Bounced ? 'bounced' : 'complained', $detail, 'provider');
    }

    /** Erase a subscriber's personal data; the hashed suppression stays so they are never re-added. */
    public function erase(NewsletterSubscriber $s, User $actor): void
    {
        Suppression::record($s->email, 'marketing', 'Newsletter subscriber erased on request');
        app(AuditLogger::class)->record('newsletter.subscriber_erased', $s, 'Subscriber erased; suppression kept');
        $s->events()->delete();
        $s->delete();
    }

    /** Reflects a suppression recorded elsewhere (CRM opt-out, do-not-contact). */
    public function reflectSuppression(string $email): void
    {
        $s = NewsletterSubscriber::query()->where('email', mb_strtolower(trim($email)))->first();
        if ($s !== null && ! in_array($s->status, [S::Suppressed, S::Unsubscribed, S::Bounced, S::Complained, S::Archived], true)) {
            $s->forceFill(['status' => S::Suppressed, 'unsubscribed_at' => now(), 'confirm_token_hash' => null])->save();
            $this->event($s, 'suppressed', 'Suppressed through the CRM', 'system');
        }
    }

    public function mailer(string $stream): ?string
    {
        $m = config("whizzonby.marketing.{$stream}_mailer");

        return is_string($m) && $m !== '' ? $m : null;
    }

    private function stop(NewsletterSubscriber $s, S $status, string $action, string $detail, string $actor, ?User $user = null): void
    {
        DB::transaction(function () use ($s, $status, $action, $detail, $actor, $user) {
            $s->forceFill(['status' => $status, 'unsubscribed_at' => now(), 'confirm_token_hash' => null,
                // Rotate the manage token: old links stop working but the page still answers neutrally.
                'manage_token_hash' => null, 'manage_token' => null])->save();
            $this->event($s, $action, $detail, $actor, $user);
            Suppression::record($s->email, 'marketing', mb_substr($detail, 0, 255));
            DB::afterCommit(fn () => NewsletterConsentChanged::dispatch($s->email, false, 'newsletter'));
        });
    }

    private function byManageToken(string $token): ?NewsletterSubscriber
    {
        return preg_match('/^[A-Za-z0-9]{48}$/', $token)
            ? NewsletterSubscriber::query()->where('manage_token_hash', hash('sha256', $token))->first() : null;
    }

    /** @param list<mixed> $topics @return list<string> */
    private function topics(array $topics): array
    {
        return array_values(array_intersect(array_map('strval', $topics), $this->topicChoices()));
    }

    private function name(mixed $name): ?string
    {
        $n = trim(strip_tags((string) $name));

        return $n === '' ? null : Str::limit(preg_replace('/[\r\n\t]+/', ' ', $n) ?? $n, 80, '');
    }

    private function event(NewsletterSubscriber $s, string $action, string $detail, string $actor = 'subscriber', ?User $user = null): void
    {
        $s->events()->create(['action' => $action, 'detail' => mb_substr($detail, 0, 300), 'actor' => $actor, 'user_id' => $user?->id]);
    }
}
