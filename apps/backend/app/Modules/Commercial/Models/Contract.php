<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Concerns\HasReference;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Enums\ContractStatus;
use App\Modules\Commercial\Enums\ContractType;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use App\Modules\Notifications\Remindable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The internal contract register (spec §28). Not an e-signature or drafting tool: it records
 * agreements made elsewhere. Executed needs an authorised confirmation with evidence (and the
 * signed document where one exists). Dates drive reminders; nothing renews, terminates or amends
 * automatically.
 *
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property ?int $commercial_opportunity_id
 * @property ?int $proposal_id
 * @property ?int $quotation_id
 * @property ContractType $contract_type
 * @property ?string $agreed_value
 * @property ?string $currency
 * @property ?Carbon $start_on
 * @property ?Carbon $end_on
 * @property ?Carbon $renewal_on
 * @property ?int $notice_period_days
 * @property ?Carbon $review_on
 * @property ?int $responsible_id
 * @property ContractStatus $status
 * @property ?Carbon $executed_at
 * @property ?int $execution_confirmed_by
 * @property ?string $execution_evidence
 * @property ?int $signed_document_id
 * @property ?string $close_reason
 * @property ?string $notes
 * @property bool $is_fixture
 * @property-read ?Organisation $organisation
 */
class Contract extends Model implements Remindable
{
    use Auditable, HasReference;

    public const REFERENCE_PREFIX = 'CT';

    protected $fillable = ['title', 'organisation_id', 'contact_id', 'commercial_opportunity_id', 'proposal_id', 'quotation_id',
        'contract_type', 'agreed_value', 'currency', 'start_on', 'end_on', 'renewal_on', 'notice_period_days', 'review_on',
        'responsible_id', 'notes'];

    protected function casts(): array
    {
        return [
            'contract_type' => ContractType::class,
            'status' => ContractStatus::class,
            'agreed_value' => 'decimal:2',
            'start_on' => 'date',
            'end_on' => 'date',
            'renewal_on' => 'date',
            'review_on' => 'date',
            'notice_period_days' => 'integer',
            'executed_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Contract $c) {
            $c->status ??= ContractStatus::Draft;
            $c->created_by ??= auth()->id();
        });
        static::updating(function (Contract $c) {
            if ($c->isDirty(['status', 'executed_at', 'execution_confirmed_by', 'execution_evidence']) && ! ContractWorkflow::isTransitioning()) {
                throw new LogicException('Contract status and execution change only through ContractWorkflow.');
            }
            $original = ContractStatus::tryFrom((string) $c->getRawOriginal('status'));
            $executed = [ContractStatus::Executed, ContractStatus::Active, ContractStatus::Completed, ContractStatus::Expired, ContractStatus::Terminated, ContractStatus::Archived];
            if (in_array($original, $executed, true) && $c->isDirty(['agreed_value', 'currency', 'contract_type', 'organisation_id', 'start_on']) && ! ContractWorkflow::isTransitioning()) {
                throw new LogicException('The agreed terms of an executed contract are kept as recorded. Register a variation as a new contract.');
            }
        });
    }

    /** Last day to give notice before the end date, when a notice period is recorded. */
    public function noticeDeadline(): ?Carbon
    {
        return $this->end_on !== null && $this->notice_period_days !== null ? $this->end_on->copy()->subDays($this->notice_period_days) : null;
    }

    /** @param Builder<Contract> $q confirmed (executed, active or completed) contracts */
    public function scopeConfirmed(Builder $q): void
    {
        $q->whereIn('status', [ContractStatus::Executed->value, ContractStatus::Active->value, ContractStatus::Completed->value]);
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

    /** @return BelongsTo<Proposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<CommercialDocument, $this> */
    public function signedDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'signed_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /** @return HasMany<ContractMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(ContractMilestone::class)->orderBy('due_on');
    }

    /** @return HasMany<ContractEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ContractEvent::class)->latest('created_at')->latest('id');
    }

    public function reminderIsActive(): bool
    {
        return in_array($this->status, [ContractStatus::AwaitingSignature, ContractStatus::Executed, ContractStatus::Active], true);
    }

    public function reminderRecipients(): array
    {
        $r = $this->responsible;

        return $r !== null && $r->is_active ? [$r] : [];
    }

    public function reminderType(): NotificationType
    {
        return NotificationType::ContractDeadline;
    }

    public function reminderUrl(): string
    {
        return NotificationCentre::adminUrl("commercial/contracts/{$this->id}/edit");
    }
}
