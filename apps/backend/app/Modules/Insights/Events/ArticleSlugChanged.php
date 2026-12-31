<?php

namespace App\Modules\Insights\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A live article's address changed; the SEO module records a permanent redirect. */
class ArticleSlugChanged
{
    use Dispatchable;

    public function __construct(public readonly string $from, public readonly string $to) {}
}
