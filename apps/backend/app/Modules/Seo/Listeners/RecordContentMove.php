<?php

namespace App\Modules\Seo\Listeners;

use App\Modules\Insights\Events\ArticleSlugChanged;
use App\Modules\Seo\Models\Redirect;

/**
 * When a live page moves, its old address redirects permanently to the new one, and any redirect
 * that pointed at the old address is repointed straight to the new one (no chains).
 */
class RecordContentMove
{
    public function handle(ArticleSlugChanged $event): void
    {
        Redirect::query()->where('destination', $event->from)->get()->each(function (Redirect $r) use ($event) {
            if ($r->source_path === $event->to) {
                $r->delete(); // the old target is live again at that address

                return;
            }
            $r->destination = $event->to;
            $r->save();
        });
        $r = Redirect::query()->where('source_path', $event->from)->first() ?? new Redirect;
        $r->fill(['source_path' => $event->from, 'destination' => $event->to, 'status_code' => 308,
            'reason' => 'Automatic: the page moved to a new address.', 'is_active' => true]);
        $r->origin = 'automatic';
        $r->save();
    }
}
