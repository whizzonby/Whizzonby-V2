<?php

namespace App\Modules\Marketing;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Marketing\Enums\CampaignStatus;
use App\Modules\Marketing\Enums\LandingPageStatus as L;
use App\Modules\Marketing\Models\Campaign;
use App\Modules\Marketing\Models\LandingPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Campaign and landing-page status changes (spec §19, §25). Approving a campaign or approving and
 * publishing a landing page needs marketing.campaigns.approve; everything is audited. Campaigns are
 * internal tracking records: no status change triggers any external action.
 */
class MarketingWorkflow
{
    public function moveCampaign(Campaign $c, User $actor, CampaignStatus $to): void
    {
        if (! in_array($to, $c->status->next(), true)) {
            throw ValidationException::withMessages(['status' => "A {$c->status->label()} campaign can't move to {$to->label()}."]);
        }
        $this->authorise($actor, in_array($to, [CampaignStatus::Approved, CampaignStatus::Active], true) ? Permission::CampaignsApprove : Permission::CampaignsManage);
        $from = $c->status;
        $extra = $to === CampaignStatus::Approved ? ['approved_by' => $actor->id, 'approved_at' => now()] : [];
        $c->forceFill(['status' => $to] + $extra)->save();
        app(AuditLogger::class)->record('marketing_campaign.status', $c, "{$c->name}: {$from->label()} → {$to->label()}");
    }

    public function submitPage(LandingPage $p, User $actor): void
    {
        $this->authorise($actor, Permission::LandingPagesManage);
        $this->expect($p, [L::Draft]);
        if (($b = LandingPageContent::blockers($p->content)) !== []) {
            throw ValidationException::withMessages(['content' => $b]);
        }
        $this->page($p, L::InReview, $actor);
    }

    public function approvePage(LandingPage $p, User $actor): void
    {
        $this->authorise($actor, Permission::CampaignsApprove);
        $this->expect($p, [L::InReview]);
        $this->page($p, L::Approved, $actor, ['approved_by' => $actor->id, 'approved_at' => now()]);
    }

    public function returnPage(LandingPage $p, User $actor): void
    {
        $this->authorise($actor, Permission::CampaignsApprove);
        $this->expect($p, [L::InReview]);
        $this->page($p, L::Draft, $actor);
    }

    public function publishPage(LandingPage $p, User $actor): void
    {
        $this->authorise($actor, Permission::CampaignsApprove);
        $this->expect($p, [L::Approved]);
        $this->page($p, L::Published, $actor, ['published_at' => $p->published_at ?? now()]);
    }

    public function archivePage(LandingPage $p, User $actor): void
    {
        $this->authorise($actor, Permission::CampaignsApprove);
        $this->expect($p, [L::Draft, L::InReview, L::Approved, L::Published]);
        $this->page($p, L::Archived, $actor);
    }

    /** @param list<L> $allowed */
    private function expect(LandingPage $p, array $allowed): void
    {
        if (! in_array($p->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => "This can't be done while the page is ".strtolower($p->status->label()).'.']);
        }
    }

    /** @param array<string,mixed> $extra */
    private function page(LandingPage $p, L $to, User $actor, array $extra = []): void
    {
        $from = $p->status;
        // A status-only change: the content guard in LandingPage only resets approval on content edits.
        $p->forceFill(['status' => $to] + $extra)->save();
        app(AuditLogger::class)->record('landing_page.status', $p, "{$p->title}: {$from->label()} → {$to->label()}");
    }

    private function authorise(User $actor, Permission $p): void
    {
        if (! $actor->canDo($p)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }
}
