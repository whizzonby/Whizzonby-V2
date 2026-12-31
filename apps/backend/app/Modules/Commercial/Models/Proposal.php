<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Concerns\HasReference;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Commercial\Enums\ProposalStatus;
use App\Modules\Commercial\Enums\ProposalType;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\NotificationCentre;
use App\Modules\Notifications\NotificationType;
use App\Modules\Notifications\Remindable;
use App\Modules\Portfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A commercial proposal (spec §22–§23). The working copy is editable only while Draft or
 * Returned; approval freezes it into an immutable ProposalVersion (snapshot + PDF). A material
 * change after approval or submission means "Revise": back to Draft, and a new version must be
 * approved. Submitted versions are never overwritten.
 *
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property ?int $commercial_opportunity_id
 * @property ProposalType $proposal_type
 * @property ?string $currency
 * @property ?Carbon $validity_on
 * @property ?int $responsible_id
 * @property ProposalStatus $status
 * @property ?string $executive_summary
 * @property ?string $client_requirements
 * @property ?string $proposed_solution
 * @property ?string $scope_of_work
 * @property ?list<string> $deliverables
 * @property ?string $methodology
 * @property ?list<array{title:string,timing:?string}> $milestones
 * @property ?string $assumptions
 * @property ?string $client_responsibilities
 * @property ?string $exclusions
 * @property ?string $commercial_terms
 * @property ?string $pricing_summary
 * @property ?string $security_quality
 * @property ?string $next_steps
 * @property ?int $quotation_id
 * @property ?string $change_summary
 * @property ?int $content_updated_by
 * @property ?int $submitted_for_review_by
 * @property ?Carbon $submitted_at
 * @property ?string $submission_evidence
 * @property ?Carbon $accepted_at
 * @property ?string $acceptance_evidence
 * @property ?string $close_reason
 * @property bool $is_fixture
 * @property-read ?Organisation $organisation
 * @property-read ?Contact $contact
 * @property-read ?CommercialOpportunity $opportunity
 * @property-read ?Quotation $quotation
 * @property-read ?ProposalVersion $currentVersion
 */
class Proposal extends Model implements Remindable
{
    use Auditable, HasReference;

    public const REFERENCE_PREFIX = 'PR';

    /** Content fields: editing any of them in Draft makes the editor an author (four-eyes). */
    public const CONTENT = ['title', 'organisation_id', 'contact_id', 'commercial_opportunity_id', 'proposal_type', 'currency',
        'validity_on', 'executive_summary', 'client_requirements', 'proposed_solution', 'scope_of_work', 'deliverables',
        'methodology', 'milestones', 'assumptions', 'client_responsibilities', 'exclusions', 'commercial_terms',
        'pricing_summary', 'security_quality', 'next_steps', 'quotation_id', 'change_summary'];

    protected $fillable = [...self::CONTENT, 'responsible_id'];

    protected function casts(): array
    {
        return [
            'proposal_type' => ProposalType::class,
            'status' => ProposalStatus::class,
            'validity_on' => 'date',
            'deliverables' => 'array',
            'milestones' => 'array',
            'submitted_at' => 'datetime',
            'accepted_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    public function auditIgnored(): array
    {
        return ['executive_summary', 'client_requirements', 'proposed_solution', 'scope_of_work', 'methodology', 'assumptions',
            'client_responsibilities', 'exclusions', 'commercial_terms', 'pricing_summary', 'security_quality', 'next_steps', 'deliverables', 'milestones'];
    }

    protected static function booted(): void
    {
        static::creating(function (Proposal $p) {
            $p->status ??= ProposalStatus::Draft;
            $p->created_by ??= auth()->id();
            $p->content_updated_by ??= auth()->id();
        });
        static::updating(function (Proposal $p) {
            if ($p->isDirty('status') && ! ProposalWorkflow::isTransitioning()) {
                throw new LogicException('Proposal status changes only through ProposalWorkflow.');
            }
            $contentChanged = array_intersect(array_keys($p->getDirty()), self::CONTENT) !== [];
            $original = ProposalStatus::tryFrom((string) $p->getRawOriginal('status'));
            if ($contentChanged && ! in_array($original, [ProposalStatus::Draft, ProposalStatus::Returned], true)) {
                throw new LogicException('This proposal is locked. Start a revision to change it; the approved version is kept.');
            }
            if ($contentChanged) {
                $p->content_updated_by = auth()->id() ?? $p->content_updated_by;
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

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /** @return BelongsToMany<Project, $this> approved engineering experience referenced */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'proposal_project');
    }

    /** @return HasMany<ProposalVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ProposalVersion::class)->orderByDesc('version_number');
    }

    /** @return HasOne<ProposalVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(ProposalVersion::class)->latestOfMany('version_number');
    }

    /** @return HasMany<ProposalEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ProposalEvent::class)->latest('created_at')->latest('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [ProposalStatus::Draft, ProposalStatus::Returned], true);
    }

    public function reminderIsActive(): bool
    {
        return in_array($this->status, [ProposalStatus::Approved, ProposalStatus::Submitted, ProposalStatus::UnderNegotiation], true);
    }

    public function reminderRecipients(): array
    {
        $r = $this->responsible;

        return $r !== null && $r->is_active ? [$r] : [];
    }

    public function reminderType(): NotificationType
    {
        return NotificationType::ProposalExpiry;
    }

    public function reminderUrl(): string
    {
        return NotificationCentre::adminUrl("commercial/proposals/{$this->id}/edit");
    }
}
