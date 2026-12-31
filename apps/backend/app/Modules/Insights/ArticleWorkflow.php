<?php

namespace App\Modules\Insights;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicies;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Insights\Enums\ArticleStatus as S;
use App\Modules\Insights\Events\ArticleSlugChanged;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\ArticleVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Editorial workflow (spec §12, ADR-047):
 *
 *   Draft ─submit→ In review ─approve→ Approved ─publish→ Published
 *     ↑              │                    └─schedule→ Scheduled ─(due)→ Published
 *     └── Returned ←─┘ return                                Published ─withdraw→ Withdrawn
 *   Draft | Returned | Withdrawn ─archive→ Archived ─restore→ Draft
 *
 * Approval freezes the content into an immutable version. Publishing makes that version live;
 * readers never see the working copy. A material change to approved or scheduled content sends
 * it back to Draft; on a published article it starts a revision while the live version stays.
 * Four-eyes and separate-publisher policies apply (ApprovalDomain::Articles). Nothing is
 * published automatically except a scheduled article reaching its approved time.
 */
class ArticleWorkflow
{
    private static int $transitioning = 0;

    public function __construct(private readonly ApprovalPolicies $policies) {}

    public static function isTransitioning(): bool
    {
        return self::$transitioning > 0;
    }

    /** What still blocks submission for review. @return list<string> */
    public function blockers(Article $a): array
    {
        $out = [];
        foreach (['title' => 'Add a title.', 'summary' => 'Write the summary.', 'primary_topic_id' => 'Choose the primary topic.',
            'author_id' => 'Choose the author.'] as $field => $message) {
            if (blank($a->{$field})) {
                $out[] = $message;
            }
        }
        if (ArticleBody::plainText($a->body ?? []) === '') {
            $out[] = 'Write the article.';
        }
        if ($a->author !== null && ! $a->author->isVisible()) {
            $out[] = 'The author profile is not verified and public yet (Insights → Authors).';
        }

        return $out;
    }

    /** Called from the model when content changes outside a transition. */
    public function contentChanged(Article $a): void
    {
        $from = $a->getOriginal('status');
        $from = $from instanceof S ? $from : S::from((string) $from);
        $to = match ($from) {
            S::Approved, S::Scheduled, S::Published, S::Withdrawn => S::Draft,
            default => null,
        };
        if ($to === null) {
            return;
        }
        $a->status = $to;
        $a->scheduled_for = null;
        // The approval no longer matches the content; the live version (if any) is unaffected.
        $a->approved_version_id = null;
        DB::afterCommit(fn () => $this->event($a, $from === S::Published ? 'revision_started' : 'material_change', $from, S::Draft,
            $from === S::Published ? 'Content changed: the published version stays live until a new version is approved and published.'
                : 'Content changed after approval: needs review again.', auth()->user()));
    }

    public function submitForReview(Article $a, User $actor, ?string $note = null): void
    {
        $this->authorise($actor, Permission::InsightsEdit);
        $this->expect($a, [S::Draft, S::Returned]);
        if (($blockers = $this->blockers($a)) !== []) {
            throw ValidationException::withMessages(['article' => $blockers]);
        }
        $this->transition($a, S::InReview, $actor, 'submitted', $note, ['submitted_by' => $actor->id]);
    }

    public function returnForRevision(Article $a, User $actor, string $note): void
    {
        $this->authorise($actor, Permission::InsightsReview);
        $this->expect($a, [S::InReview]);
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Explain what needs revising.']);
        }
        $this->transition($a, S::Returned, $actor, 'returned', $note);
    }

    public function approve(Article $a, User $actor, ?string $note = null): ArticleVersion
    {
        $this->authorise($actor, Permission::InsightsApprove);
        $this->expect($a, [S::InReview]);
        $selfNote = $this->policies->checkApproval(ApprovalDomain::Articles, $actor, array_filter([$a->updated_by, $a->submitted_by, $a->created_by]));

        return DB::transaction(function () use ($a, $actor, $note, $selfNote) {
            $a->loadMissing(['topics', 'relatedServices', 'relatedIndustries', 'relatedCaseStudies', 'relatedArticles']);
            $snapshot = $this->snapshot($a);
            $v = new ArticleVersion;
            $v->forceFill([
                'article_id' => $a->id,
                'version_number' => (int) ArticleVersion::query()->where('article_id', $a->id)->max('version_number') + 1,
                'snapshot' => $snapshot,
                'content_hash' => hash('sha256', (string) json_encode($snapshot)),
                'created_by' => $a->updated_by ?? $a->created_by,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();
            $this->transition($a, S::Approved, $actor, 'approved', ApprovalPolicies::joinNotes([$note, $selfNote]),
                ['approved_version_id' => $v->id, 'approved_by' => $actor->id, 'approved_at' => now(), 'last_reviewed_on' => today()], $v->id);

            return $v;
        });
    }

    public function publish(Article $a, User $actor): void
    {
        $this->authorise($actor, Permission::InsightsPublish);
        $this->expect($a, [S::Approved]);
        $selfNote = $this->policies->checkPublication(ApprovalDomain::Articles, $actor, $a->approved_by);
        $this->goLive($a, $actor, now(), $selfNote);
    }

    public function schedule(Article $a, User $actor, Carbon $at): void
    {
        $this->authorise($actor, Permission::InsightsPublish);
        $this->expect($a, [S::Approved]);
        if ($at->lte(now()->addMinute())) {
            throw ValidationException::withMessages(['scheduled_for' => 'Choose a time at least a minute from now, or publish now.']);
        }
        $selfNote = $this->policies->checkPublication(ApprovalDomain::Articles, $actor, $a->approved_by);
        $this->transition($a, S::Scheduled, $actor, 'scheduled', ApprovalPolicies::joinNotes(['For '.$at->copy()->setTimezone('Europe/London')->format('j M Y, H:i').' (UK time)', $selfNote]),
            ['scheduled_for' => $at]);
    }

    public function unschedule(Article $a, User $actor): void
    {
        $this->authorise($actor, Permission::InsightsPublish);
        $this->expect($a, [S::Scheduled]);
        $this->transition($a, S::Approved, $actor, 'unscheduled', null, ['scheduled_for' => null]);
    }

    /** Publishes scheduled articles whose time has come (insights:publish-scheduled). */
    public function publishDue(): int
    {
        $n = 0;
        foreach (Article::query()->where('status', S::Scheduled)->where('scheduled_for', '<=', now())->get() as $a) {
            $this->goLive($a, null, $a->scheduled_for ?? now(), 'Published at its scheduled time.');
            $n++;
        }

        return $n;
    }

    public function withdraw(Article $a, User $actor, string $reason): void
    {
        $this->authorise($actor, Permission::InsightsPublish);
        if ($a->live_version_id === null && $a->status !== S::Scheduled) {
            throw ValidationException::withMessages(['article' => 'This article is not published or scheduled.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for withdrawal.']);
        }
        $this->transition($a, S::Withdrawn, $actor, 'withdrawn', $reason,
            ['live_version_id' => null, 'live_slug' => null, 'withdrawn_at' => now(), 'withdrawal_reason' => mb_substr($reason, 0, 500), 'scheduled_for' => null]);
    }

    public function archive(Article $a, User $actor): void
    {
        $this->authorise($actor, Permission::InsightsPublish);
        $this->expect($a, [S::Draft, S::Returned, S::Withdrawn]);
        if ($a->live_version_id !== null) {
            throw ValidationException::withMessages(['article' => 'Withdraw the live version first.']);
        }
        $this->transition($a, S::Archived, $actor, 'archived', null);
    }

    public function restore(Article $a, User $actor): void
    {
        $this->authorise($actor, Permission::InsightsEdit);
        $this->expect($a, [S::Archived, S::Withdrawn]);
        $this->transition($a, S::Draft, $actor, 'restored', null, ['withdrawn_at' => null, 'withdrawal_reason' => null]);
    }

    /** @return array<string,mixed> */
    public function snapshot(Article $a): array
    {
        return [
            'slug' => $a->slug,
            'title' => $a->title,
            'subtitle' => $a->subtitle,
            'summary' => $a->summary,
            'article_type' => $a->article_type->value,
            'primary_topic_id' => $a->primary_topic_id,
            'topic_ids' => $a->topics->pluck('id')->all(),
            'author_id' => $a->author_id,
            'featured_media_id' => $a->featured_media_id,
            'image_caption' => $a->image_caption,
            'body' => $a->body ?? [],
            'references' => $a->references ?? [],
            'tags' => $a->tags ?? [],
            'related' => [
                'services' => $a->relatedServices->sortBy('pivot.sort_order')->pluck('id')->values()->all(),
                'industries' => $a->relatedIndustries->sortBy('pivot.sort_order')->pluck('id')->values()->all(),
                'case_studies' => $a->relatedCaseStudies->sortBy('pivot.sort_order')->pluck('id')->values()->all(),
                'articles' => $a->relatedArticles->sortBy('pivot.sort_order')->pluck('id')->values()->all(),
            ],
            'reading_minutes' => ArticleBody::readingMinutes($a->body ?? []),
        ];
    }

    private function goLive(Article $a, ?User $actor, Carbon $at, ?string $note): void
    {
        DB::transaction(function () use ($a, $actor, $at, $note) {
            /** @var Article $locked */
            $locked = Article::query()->lockForUpdate()->findOrFail($a->id);
            $version = $locked->approvedVersion;
            if ($version === null) {
                throw ValidationException::withMessages(['article' => 'There is no approved version to publish.']);
            }
            $slug = (string) ($version->snapshot['slug'] ?? $locked->slug);
            $previousSlug = $locked->live_slug;
            if (Article::query()->whereKeyNot($locked->id)->where('live_slug', $slug)->exists()) {
                throw ValidationException::withMessages(['slug' => 'Another live article already uses this address.']);
            }
            $this->transition($a, S::Published, $actor, 'published', $note, [
                'live_version_id' => $version->id,
                'live_slug' => $slug,
                // Revisions keep the original publication date; the updated date comes from the version.
                'published_at' => $locked->published_at ?? $at,
                'scheduled_for' => null,
                'withdrawn_at' => null,
                'withdrawal_reason' => null,
            ], $version->id);
            if ($previousSlug !== null && $previousSlug !== $slug) {
                ArticleSlugChanged::dispatch('/insights/'.$previousSlug, '/insights/'.$slug);
            }
        });
    }

    /** @param list<S> $allowed */
    private function expect(Article $a, array $allowed): void
    {
        if (! in_array($a->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => "This can't be done while the article is ".strtolower($a->status->label()).'.']);
        }
    }

    private function authorise(User $actor, Permission $p): void
    {
        if (! $actor->canDo($p)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** @param array<string,mixed> $extra */
    private function transition(Article $a, S $to, ?User $actor, string $action, ?string $note, array $extra = [], ?int $versionId = null): void
    {
        $from = $a->status;
        self::$transitioning++;
        try {
            $a->forceFill(['status' => $to] + $extra)->save();
        } finally {
            self::$transitioning--;
        }
        $this->event($a, $action, $from, $to, $note, $actor, $versionId);
        app(AuditLogger::class)->record("article.{$action}", $a, "Article {$a->title}: {$from->label()} → {$to->label()}");
    }

    private function event(Article $a, string $action, S $from, S $to, ?string $note, ?User $actor, ?int $versionId = null): void
    {
        $a->events()->create(['action' => $action, 'from_status' => $from->value, 'to_status' => $to->value,
            'note' => $note, 'user_id' => $actor?->id, 'article_version_id' => $versionId]);
    }
}
