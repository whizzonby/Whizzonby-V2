<?php

namespace App\Modules\Enquiries;

use App\Modules\Content\Models\Service;
use App\Modules\Enquiries\Events\EnquiryReceived;
use App\Modules\Enquiries\Jobs\SendEnquiryAcknowledgement;
use App\Modules\Enquiries\Jobs\SendEnquiryNotification;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\PublicPortfolio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Accepts a validated public enquiry.
 *
 * - Spam signals (honeypot filled, form submitted implausibly fast, link stuffing) don't reveal
 *   themselves to the sender. The submission gets a normal-looking response, is stored with
 *   status `spam` (pruned after ENQUIRY_SPAM_RETENTION_DAYS) and triggers no emails.
 * - Duplicates (same sender and content within the duplicate window, e.g. a double click or a
 *   retried request) return the original reference and create nothing new.
 * - The enquiry is committed before any email is queued. Email failures never lose an enquiry.
 */
class EnquiryService
{
    /**
     * Links the enquiry to the published page it came from (Sprint 3 §37). Each reference is
     * re-checked against published content; anything unpublished, archived or unknown is
     * dropped silently, so a stale link never blocks an enquiry and a draft is never referenced.
     *
     * @param  array<string,mixed>  $data
     */
    private function applyContext(Enquiry $e, array $data): void
    {
        $portfolio = app(PublicPortfolio::class);

        $service = $data['context_service'] ?? null;
        if ($e->service_slug === null && is_string($service) && Service::query()->published()->where('slug', $service)->exists()) {
            $e->service_slug = $service;
        }

        $map = [
            'context_project' => ['project', 'project_id', Project::class],
            'context_case_study' => ['case_study', 'case_study_id', CaseStudy::class],
            'context_product' => ['product', 'product_id', Product::class],
            'context_industry' => ['industry', 'industry_id', Industry::class],
        ];
        foreach ($map as $field => [$type, $column, $model]) {
            $slug = $data[$field] ?? null;
            if (is_string($slug) && $portfolio->exists($type, $slug)) {
                $e->{$column} = $model::query()->where('slug', $slug)->value('id');
            }
        }
    }

    /**
     * @param  array<string,mixed>  $data  validated input
     * @param  (callable(Enquiry): void)|null  $extend  stores module-specific details (e.g. procurement) in the same transaction
     * @return array{reference: string, duplicate: bool, enquiry: Enquiry}
     */
    public function submit(array $data, string $clientIpHash, ?string $spamReason = null, ?callable $extend = null): array
    {
        $fingerprint = hash('sha256', mb_strtolower(trim((string) $data['email'])).'|'.$data['category'].'|'.preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $data['description']))));

        $existing = Enquiry::query()
            ->where('fingerprint', $fingerprint)
            ->where('created_at', '>=', now()->subMinutes((int) config('whizzonby.enquiries.duplicate_window_minutes')))
            ->latest('id')->first();
        if ($existing !== null) {
            return ['reference' => $existing->reference, 'duplicate' => true, 'enquiry' => $existing];
        }

        $spamReason ??= $this->contentSpamReason((string) $data['description']);

        $enquiry = DB::transaction(function () use ($data, $clientIpHash, $fingerprint, $spamReason, $extend) {
            $category = EnquiryCategory::from($data['category']);

            $e = new Enquiry;
            $e->reference = $this->newReference();
            $e->full_name = $data['full_name'];
            $e->organisation = $data['organisation'] ?? null;
            $e->email = mb_strtolower(trim((string) $data['email']));
            $e->phone = $data['phone'] ?? null;
            $e->country = $data['country'];
            $e->category = $category;
            $e->service_slug = $category->serviceSlug();
            $this->applyContext($e, $data);
            $e->budget = isset($data['budget']) ? EnquiryBudget::from($data['budget']) : null;
            $e->expected_start = $data['expected_start'] ?? null;
            $e->description = $data['description'];
            $e->status = $spamReason !== null ? EnquiryStatus::Spam : EnquiryStatus::New;
            $e->spam_reason = $spamReason;
            $e->privacy_notice_version = (string) config('whizzonby.enquiries.privacy_notice_version');
            $e->source = $data['source'] ?? 'website_contact';
            $e->ip_hash = $clientIpHash;
            $e->fingerprint = $fingerprint;
            $e->save();
            if ($extend !== null) {
                $extend($e);
            }

            return $e;
        });

        if (! $enquiry->isSpam()) {
            // Queued after commit, so a rollback can never send email for a record that doesn't exist.
            SendEnquiryNotification::dispatch($enquiry->id)->afterCommit();
            if (config('whizzonby.enquiries.send_acknowledgement')) {
                SendEnquiryAcknowledgement::dispatch($enquiry->id)->afterCommit();
            }
            EnquiryReceived::dispatch($enquiry);
        } else {
            Log::info('Enquiry classified as spam', ['reference' => $enquiry->reference, 'reason' => $spamReason]);
        }

        return ['reference' => $enquiry->reference, 'duplicate' => false, 'enquiry' => $enquiry];
    }

    private function contentSpamReason(string $description): ?string
    {
        if (preg_match_all('~https?://~i', $description) > 5) {
            return 'excessive_links';
        }

        return null;
    }

    /** Random, non-sequential reference, e.g. WZ-7K3M9Q2T. Reveals nothing about volume. */
    private function newReference(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // no 0/O or 1/I confusion
        do {
            $ref = 'WZ-';
            for ($i = 0; $i < 8; $i++) {
                $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Enquiry::query()->where('reference', $ref)->exists());

        return $ref;
    }
}
