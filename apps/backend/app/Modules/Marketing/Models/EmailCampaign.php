<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Marketing\EmailContent;
use App\Modules\Marketing\EmailWorkflow;
use App\Modules\Marketing\Enums\EmailCampaignStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A marketing email (spec §26). Approval freezes the audience definition; sending needs a separate
 * permission and rechecks eligibility per recipient immediately before each message.
 *
 * @property int $id
 * @property string $name
 * @property string $kind
 * @property string $template
 * @property string $subject
 * @property ?string $preview_text
 * @property string $sender_name
 * @property ?string $reply_to
 * @property ?int $audience_segment_id
 * @property ?int $marketing_campaign_id
 * @property array<string,mixed> $content
 * @property EmailCampaignStatus $status
 * @property array<string,mixed>|null $audience_snapshot
 * @property ?Carbon $scheduled_for
 * @property ?int $submitted_by
 * @property ?int $approved_by
 * @property ?Carbon $approved_at
 * @property ?int $sent_by
 * @property ?Carbon $sending_started_at
 * @property ?Carbon $sending_finished_at
 * @property bool $is_fixture
 * @property ?int $created_by
 * @property ?int $updated_by
 * @property-read ?AudienceSegment $segment
 * @property-read ?Campaign $campaign
 */
class EmailCampaign extends Model
{
    use Auditable;

    public const KINDS = ['newsletter' => 'Newsletter', 'announcement' => 'Approved company announcement', 'insights_digest' => 'Engineering insights digest',
        'event' => 'Event announcement', 'service_announcement' => 'Service announcement', 'marketing' => 'Approved marketing communication'];

    public const CONTENT = ['name', 'kind', 'template', 'subject', 'preview_text', 'sender_name', 'reply_to', 'audience_segment_id', 'marketing_campaign_id', 'content'];

    protected $fillable = self::CONTENT;

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['content' => 'array', 'audience_snapshot' => 'array', 'status' => EmailCampaignStatus::class, 'scheduled_for' => 'datetime',
            'approved_at' => 'datetime', 'sending_started_at' => 'datetime', 'sending_finished_at' => 'datetime', 'is_fixture' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (EmailCampaign $c) {
            $c->content = EmailContent::normalise($c->content);
            // Header injection: subjects, names and preview text are single lines.
            foreach (['subject', 'preview_text', 'sender_name', 'name'] as $f) {
                if ($c->{$f} !== null) {
                    $c->{$f} = trim((string) preg_replace('/[\r\n\t\x00-\x1F\x7F]+/', ' ', strip_tags((string) $c->{$f})));
                }
            }
            if ($c->reply_to !== null && $c->reply_to !== '' && filter_var($c->reply_to, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(['reply_to' => 'Enter a valid reply-to address.']);
            }
            if ($c->isDirty(self::CONTENT)) {
                $c->updated_by = auth()->id() ?? $c->updated_by;
                // Changing an approved campaign withdraws the approval.
                if ($c->exists && ! EmailWorkflow::isTransitioning() && in_array($c->status, [EmailCampaignStatus::Approved, EmailCampaignStatus::Scheduled], true)) {
                    $c->status = EmailCampaignStatus::Draft;
                    $c->approved_by = null;
                    $c->approved_at = null;
                    $c->audience_snapshot = null;
                    $c->scheduled_for = null;
                }
            }
            $c->created_by ??= auth()->id();
        });
    }

    /** @return BelongsTo<AudienceSegment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(AudienceSegment::class, 'audience_segment_id');
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'marketing_campaign_id');
    }

    /** @return HasMany<EmailCampaignRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(EmailCampaignRecipient::class);
    }
}
