<?php

namespace App\Modules\Marketing;

use App\Modules\BusinessDevelopment\Models\Suppression;
use App\Modules\Marketing\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Builder;

/**
 * Audience eligibility (spec §28). Only confirmed subscribers (status Subscribed) who match the
 * segment rules; the shared suppression list is checked per address, again immediately before each
 * message is sent. An empty rule means "no restriction" for that rule; subscribers who chose no
 * topics receive everything.
 */
class Audience
{
    /** @param array{topics?:list<string>, sources?:list<string>, campaign_ids?:list<int>} $rules @return Builder<NewsletterSubscriber> */
    public function query(array $rules): Builder
    {
        $topics = $rules['topics'] ?? [];
        $sources = $rules['sources'] ?? [];
        $campaigns = $rules['campaign_ids'] ?? [];

        return NewsletterSubscriber::query()->subscribed()
            ->when($topics !== [], fn (Builder $q) => $q->where(function (Builder $w) use ($topics) {
                $w->whereNull('topics')->orWhereJsonLength('topics', 0);
                foreach ($topics as $t) {
                    $w->orWhereJsonContains('topics', $t);
                }
            }))
            ->when($sources !== [], fn (Builder $q) => $q->whereIn('source', $sources))
            ->when($campaigns !== [], fn (Builder $q) => $q->whereIn('marketing_campaign_id', $campaigns));
    }

    /** @param array<string,mixed> $rules @return array{matching:int, suppressed:int, eligible:int} */
    public function preview(array $rules): array
    {
        $q = $this->query($rules);
        $matching = 0;
        $suppressed = 0;
        $q->select(['id', 'email'])->chunkById(500, function ($rows) use (&$matching, &$suppressed) {
            /** @var iterable<NewsletterSubscriber> $rows */
            foreach ($rows as $s) {
                $matching++;
                if (Suppression::blocks($s->email, 'marketing')) {
                    $suppressed++;
                }
            }
        });

        return ['matching' => $matching, 'suppressed' => $suppressed, 'eligible' => $matching - $suppressed];
    }

    /** The final check before one message is sent. */
    public function stillEligible(NewsletterSubscriber $s): ?string
    {
        $s->refresh();

        return match (true) {
            $s->status->value !== 'subscribed' => 'Subscriber status is now '.$s->status->label(),
            Suppression::blocks($s->email, 'marketing') => 'Address is suppressed',
            default => null,
        };
    }
}
