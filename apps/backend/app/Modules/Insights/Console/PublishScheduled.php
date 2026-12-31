<?php

namespace App\Modules\Insights\Console;

use App\Modules\Insights\ArticleWorkflow;
use Illuminate\Console\Command;

/** Publishes approved, scheduled articles whose time has come. Runs every minute; idempotent. */
class PublishScheduled extends Command
{
    protected $signature = 'insights:publish-scheduled';

    protected $description = 'Publish approved articles whose scheduled time has passed';

    public function handle(ArticleWorkflow $workflow): int
    {
        $n = $workflow->publishDue();
        if ($n > 0) {
            $this->info("Published {$n} scheduled article(s).");
        }

        return self::SUCCESS;
    }
}
