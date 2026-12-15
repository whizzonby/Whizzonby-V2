<?php

namespace App\Modules\Portfolio\Concerns;

use App\Modules\Portfolio\Models\ContentApproval;
use App\Modules\Portfolio\Models\PortfolioRecord;
use App\Modules\Portfolio\PublicationStatus;
use App\Modules\Portfolio\PublicationWorkflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Shared publication workflow for portfolio records (projects, case studies, products).
 *
 * Safeguards (spec §32):
 * - `publication_status` can only change through PublicationWorkflow. A direct save that
 *   changes it is refused, even for Super Administrators.
 * - Approval stores a SHA-256 fingerprint of the record's material claims. If the claims change
 *   afterwards, `reconcileApproval()` resets the record to Draft (safely unpublishing it).
 * - The public read model shows a record only while the fingerprint still matches, so even a
 *   direct database edit of a claim hides the record instead of publishing unapproved text.
 *
 * @property PublicationStatus $publication_status
 * @property ?Carbon $approved_at
 * @property ?int $approved_by
 * @property ?string $approved_fingerprint
 * @property ?Carbon $approval_reset_at
 * @property ?Carbon $published_at
 * @property ?Carbon $submitted_at
 * @property ?int $submitted_by
 *
 * @mixin PortfolioRecord
 */
trait HasPublicationWorkflow
{
    /**
     * The claims an approval covers. Any change to these values requires re-approval.
     *
     * @return array<string,mixed>
     */
    abstract public function materialClaims(): array;

    /**
     * Conditions that must hold before the claims can be approved (empty = ready).
     *
     * @return list<string>
     */
    abstract public function approvalBlockers(): array;

    /**
     * Conditions that must hold before publication (empty = ready).
     *
     * @return list<string>
     */
    public function publicationBlockers(): array
    {
        return [];
    }

    public static function bootHasPublicationWorkflow(): void
    {
        static::creating(function (PortfolioRecord $m) {
            if (! PublicationWorkflow::isTransitioning()) {
                $m->publication_status = PublicationStatus::Draft;
                $m->approved_at = $m->approved_fingerprint = $m->approved_by = $m->published_at = null;
            }
        });

        static::updating(function (PortfolioRecord $m) {
            $guarded = ['publication_status', 'approved_at', 'approved_by', 'approved_fingerprint', 'published_at'];
            if (! PublicationWorkflow::isTransitioning() && $m->isDirty($guarded)) {
                throw new AuthorizationException('Publication status can only be changed through the review and approval actions.');
            }
        });

        // Field changes are checked here; relationship changes (technologies, media) call
        // reconcileApproval() explicitly after they are saved.
        static::saved(function (PortfolioRecord $m) {
            if (! PublicationWorkflow::isTransitioning()) {
                $m->reconcileApproval();
            }
        });
    }

    public function initializeHasPublicationWorkflow(): void
    {
        $this->mergeCasts([
            'publication_status' => PublicationStatus::class,
            'approved_at' => 'datetime',
            'approval_reset_at' => 'datetime',
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
        ]);
    }

    public function claimsFingerprint(): string
    {
        return hash('sha256', (string) json_encode($this->materialClaims(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Approved claims still match the record as it is now. */
    public function approvalIsCurrent(): bool
    {
        return $this->approved_at !== null && $this->approved_fingerprint !== null
            && hash_equals($this->approved_fingerprint, $this->claimsFingerprint());
    }

    /** Final, in-PHP check used by the public read model (defence in depth). */
    public function isPubliclyVisible(): bool
    {
        return $this->publication_status === PublicationStatus::Published
            && $this->published_at !== null && $this->published_at->lte(now())
            && ! $this->trashed()
            && $this->approvalIsCurrent();
    }

    /** If approved claims have changed, reset to Draft (and so unpublish). Returns true if reset. */
    public function reconcileApproval(): bool
    {
        if (! in_array($this->publication_status, [PublicationStatus::Approved, PublicationStatus::Published], true)) {
            return false;
        }
        if ($this->approvalIsCurrent()) {
            return false;
        }
        app(PublicationWorkflow::class)->resetApproval($this);

        return true;
    }

    /** Database-level filter. Callers must still apply isPubliclyVisible() to each record. @param Builder<static> $q */
    public function scopeCandidatesForPublic(Builder $q): void
    {
        $q->where('publication_status', PublicationStatus::Published->value)
            ->whereNotNull('approved_at')->whereNotNull('approved_fingerprint')
            ->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** @return MorphMany<ContentApproval, $this> */
    public function approvalHistory(): MorphMany
    {
        return $this->morphMany(ContentApproval::class, 'approvable')->latest('id');
    }
}
