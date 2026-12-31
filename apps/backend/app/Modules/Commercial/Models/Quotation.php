<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Concerns\HasReference;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Commercial\Enums\PricingModel;
use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A priced quotation (spec §26). Totals are always recalculated from the lines by
 * QuotationWorkflow::recalculate() (decimal arithmetic); they are never typed in. Editable only
 * in Draft or Returned; approval freezes an immutable QuotationVersion with its PDF.
 *
 * @property int $id
 * @property string $reference
 * @property string $title
 * @property ?int $organisation_id
 * @property ?int $contact_id
 * @property ?int $commercial_opportunity_id
 * @property ?int $proposal_id
 * @property string $currency
 * @property PricingModel $pricing_model
 * @property ?Carbon $issue_on
 * @property ?Carbon $validity_on
 * @property ?string $payment_terms
 * @property ?string $notes
 * @property QuotationStatus $status
 * @property string $subtotal
 * @property string $discount_total
 * @property string $tax_total
 * @property string $total
 * @property ?int $content_updated_by
 * @property ?int $submitted_for_review_by
 * @property ?Carbon $issued_at
 * @property ?string $close_reason
 * @property bool $is_fixture
 * @property-read ?Organisation $organisation
 * @property-read ?Contact $contact
 */
class Quotation extends Model
{
    use Auditable, HasReference;

    public const REFERENCE_PREFIX = 'QT';

    public const CONTENT = ['title', 'organisation_id', 'contact_id', 'commercial_opportunity_id', 'proposal_id', 'currency',
        'pricing_model', 'issue_on', 'validity_on', 'payment_terms', 'notes'];

    protected $fillable = self::CONTENT;

    protected function casts(): array
    {
        return [
            'pricing_model' => PricingModel::class,
            'status' => QuotationStatus::class,
            'issue_on' => 'date',
            'validity_on' => 'date',
            'issued_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Quotation $q) {
            $q->status ??= QuotationStatus::Draft;
            $q->created_by ??= auth()->id();
            $q->content_updated_by ??= auth()->id();
        });
        static::updating(function (Quotation $q) {
            if ($q->isDirty('status') && ! QuotationWorkflow::isTransitioning()) {
                throw new LogicException('Quotation status changes only through QuotationWorkflow.');
            }
            $original = QuotationStatus::tryFrom((string) $q->getRawOriginal('status'));
            $changed = array_intersect(array_keys($q->getDirty()), [...self::CONTENT, 'subtotal', 'discount_total', 'tax_total', 'total']);
            if ($changed !== [] && ! in_array($original, [QuotationStatus::Draft, QuotationStatus::Returned], true) && ! QuotationWorkflow::isTransitioning()) {
                throw new LogicException('This quotation is locked. Start a revision to change it.');
            }
            // Workflow steps (e.g. issuing sets issue_on) don't make the actor an author.
            if (! QuotationWorkflow::isTransitioning() && array_intersect(array_keys($q->getDirty()), self::CONTENT) !== []) {
                $q->content_updated_by = auth()->id() ?? $q->content_updated_by;
            }
        });
    }

    /** @return HasMany<QuotationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<QuotationVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(QuotationVersion::class)->orderByDesc('version_number');
    }

    /** @return HasOne<QuotationVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(QuotationVersion::class)->latestOfMany('version_number');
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

    /** @return BelongsTo<User, $this> */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'content_updated_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [QuotationStatus::Draft, QuotationStatus::Returned], true);
    }
}
