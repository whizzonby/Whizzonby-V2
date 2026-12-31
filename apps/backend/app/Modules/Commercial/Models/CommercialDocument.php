<?php

namespace App\Modules\Commercial\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\Commercial\Enums\CommercialDocumentType;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A private commercial document (spec §30): proposal and quotation PDFs, signed contracts, SOWs,
 * NDAs, meeting documents, correspondence, partnership agreements. Never public and never part of
 * the procurement library. Files are versions (CommercialDocumentVersion); nothing is overwritten.
 *
 * @property int $id
 * @property string $title
 * @property CommercialDocumentType $document_type
 * @property ?int $organisation_id
 * @property ?int $commercial_opportunity_id
 * @property ?int $partnership_id
 * @property ?int $proposal_id
 * @property ?int $quotation_id
 * @property ?int $contract_id
 * @property bool $is_confidential
 * @property ?int $owner_id
 * @property bool $legal_hold
 * @property ?Carbon $retention_review_on
 * @property ?Carbon $archived_at
 * @property bool $is_fixture
 * @property-read ?CommercialDocumentVersion $latestVersion
 */
class CommercialDocument extends Model
{
    use Auditable;

    protected $fillable = ['title', 'document_type', 'organisation_id', 'commercial_opportunity_id', 'partnership_id', 'proposal_id',
        'quotation_id', 'contract_id', 'is_confidential', 'owner_id', 'retention_review_on'];

    protected function casts(): array
    {
        return [
            'document_type' => CommercialDocumentType::class,
            'is_confidential' => 'boolean',
            'legal_hold' => 'boolean',
            'retention_review_on' => 'date',
            'archived_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (CommercialDocument $d) => $d->created_by ??= auth()->id());
    }

    /** @return HasMany<CommercialDocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CommercialDocumentVersion::class)->orderByDesc('version_number');
    }

    /** @return HasOne<CommercialDocumentVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(CommercialDocumentVersion::class)->latestOfMany('version_number');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<CommercialOpportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CommercialOpportunity::class, 'commercial_opportunity_id');
    }

    /** @return BelongsTo<Partnership, $this> */
    public function partnership(): BelongsTo
    {
        return $this->belongsTo(Partnership::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function nextVersionNumber(): int
    {
        return (int) $this->versions()->max('version_number') + 1;
    }
}
