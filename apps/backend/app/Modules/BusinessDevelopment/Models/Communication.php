<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\CommunicationChannel;
use App\Modules\BusinessDevelopment\Enums\CommunicationDirection;
use App\Modules\BusinessDevelopment\Enums\CommunicationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Procurement\Concerns\StoresInstantsInAppTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A business communication (spec §19): recorded manually (incoming or outgoing email, call,
 * meeting summary) or drafted from a template. "Sent" is set only by CommunicationService after a
 * real mail transport accepted the message; a message handled by the log mailer stays "Queued"
 * with transport "log" and is never described as delivered.
 *
 * @property int $id
 * @property CommunicationDirection $direction
 * @property CommunicationChannel $channel
 * @property CommunicationStatus $status
 * @property string $subject
 * @property ?string $body
 * @property ?Carbon $occurred_at
 * @property ?string $from_address
 * @property ?array<int,string> $to_addresses
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property ?int $lead_id
 * @property ?int $commercial_opportunity_id
 * @property ?int $communication_template_id
 * @property ?int $user_id
 * @property ?int $reviewed_by
 * @property ?Carbon $reviewed_at
 * @property ?string $mail_transport
 * @property ?string $external_message_id
 * @property ?string $failure_reason
 * @property bool $is_confidential
 * @property bool $is_fixture
 */
class Communication extends Model
{
    // Times are stored as UTC instants whatever timezone they were entered in (Sprint 4 concern).
    use Auditable, StoresInstantsInAppTimezone;

    protected $fillable = ['direction', 'channel', 'subject', 'body', 'occurred_at', 'from_address', 'to_addresses', 'organisation_id',
        'contact_id', 'lead_id', 'commercial_opportunity_id', 'communication_template_id', 'is_confidential'];

    protected function casts(): array
    {
        return [
            'direction' => CommunicationDirection::class,
            'channel' => CommunicationChannel::class,
            'status' => CommunicationStatus::class,
            'occurred_at' => 'datetime',
            'to_addresses' => 'array',
            'reviewed_at' => 'datetime',
            'is_confidential' => 'boolean',
            'is_fixture' => 'boolean',
        ];
    }

    public function auditRedacted(): array
    {
        return ['body', 'from_address', 'to_addresses'];
    }

    protected static function booted(): void
    {
        static::creating(function (Communication $c) {
            $c->user_id ??= auth()->id();
            $c->status ??= CommunicationStatus::Recorded;
        });
        static::updating(function (Communication $c) {
            // Once queued, sent or failed, the content is the record of what went out.
            $locked = [CommunicationStatus::Queued, CommunicationStatus::Sent, CommunicationStatus::Failed];
            $original = CommunicationStatus::tryFrom((string) $c->getRawOriginal('status'));
            if (in_array($original, $locked, true) && $c->isDirty(['subject', 'body', 'to_addresses'])) {
                throw new LogicException('A communication that has been queued or sent cannot be edited.');
            }
        });
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<CommercialOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CommercialOpportunity::class, 'commercial_opportunity_id');
    }

    /** @return BelongsTo<CommunicationTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CommunicationTemplate::class, 'communication_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
