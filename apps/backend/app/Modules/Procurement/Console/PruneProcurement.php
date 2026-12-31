<?php

namespace App\Modules\Procurement\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Procurement\DocumentRequestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Procurement personal-data retention (spec §43), scheduled daily. Periods are configurable and
 * are proposals pending owner and legal review (config/whizzonby.php → procurement.retention).
 *
 * Erased: spam and declined requests, decided requests past the retention period (with their
 * grants), IP hashes, old download events and the email idempotency ledger. Kept: corporate
 * records (documents, versions, approval history, opportunities, registrations, credentials,
 * insurance), which are business records rather than personal data. Requests still covered by
 * an active grant are never erased.
 */
class PruneProcurement extends Command
{
    protected $signature = 'procurement:prune';

    protected $description = 'Apply the procurement personal-data retention rules';

    public function handle(DocumentRequestService $requests, AuditLogger $audit): int
    {
        $cfg = (array) config('whizzonby.procurement.retention');
        $counts = $requests->prune();
        $counts['download_events'] = DB::table('procurement_document_downloads')
            ->where('downloaded_at', '<', now()->subDays((int) $cfg['download_log_days']))->delete();
        $counts['mail_log'] = DB::table('procurement_mail_log')
            ->where('sent_at', '<', now()->subDays((int) $cfg['mail_log_days']))->delete();

        if (array_sum($counts) > 0) {
            $audit->record('procurement.retention_applied', description: 'Procurement retention rules applied', new: $counts);
        }
        $this->info(json_encode($counts) ?: '');

        return self::SUCCESS;
    }
}
