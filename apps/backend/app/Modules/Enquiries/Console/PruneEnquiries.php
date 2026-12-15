<?php

namespace App\Modules\Enquiries\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Console\Command;

/**
 * Personal-data retention for enquiries (scheduled daily):
 *  1. clears `ip_hash` after ENQUIRY_IP_HASH_RETENTION_DAYS (abuse-prevention data is short-lived)
 *  2. deletes spam after ENQUIRY_SPAM_RETENTION_DAYS
 *  3. deletes closed and responded enquiries untouched for ENQUIRY_RETENTION_DAYS
 */
class PruneEnquiries extends Command
{
    protected $signature = 'enquiries:prune {--dry-run : Report what would change without changing it}';

    protected $description = 'Apply the enquiry personal-data retention rules';

    public function handle(AuditLogger $audit): int
    {
        $cfg = config('whizzonby.enquiries');
        $dry = (bool) $this->option('dry-run');

        $ipQuery = Enquiry::query()->whereNotNull('ip_hash')->where('created_at', '<', now()->subDays($cfg['ip_hash_retention_days']));
        $spamQuery = Enquiry::query()->where('status', EnquiryStatus::Spam)->where('created_at', '<', now()->subDays($cfg['spam_retention_days']));
        $oldQuery = Enquiry::query()->whereIn('status', [EnquiryStatus::Closed, EnquiryStatus::Responded])
            ->where('updated_at', '<', now()->subDays($cfg['retention_days']));

        $counts = ['ip_hashes_cleared' => $ipQuery->count(), 'spam_deleted' => $spamQuery->count(), 'expired_deleted' => $oldQuery->count()];

        if (! $dry) {
            $ipQuery->update(['ip_hash' => null]);
            // Mass deletes: individual records aren't loaded, so their personal data isn't copied into the audit log.
            $spamQuery->delete();
            $oldQuery->delete();
            if (array_sum($counts) > 0) {
                $audit->record('enquiry.retention_applied', description: 'Enquiry retention rules applied', new: $counts);
            }
        }

        foreach ($counts as $k => $v) {
            $this->components->twoColumnDetail(str_replace('_', ' ', $k), (string) $v);
        }

        return self::SUCCESS;
    }
}
