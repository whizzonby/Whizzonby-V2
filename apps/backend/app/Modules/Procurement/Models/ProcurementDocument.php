<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\DocumentCategory;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A procurement document (spec §11–§13): the stable identity (title, category, visibility) of a
 * file that exists in immutable versions. At most one version is Published at a time.
 *
 * Public exposure needs all of the following, checked server-side in PublicProcurement:
 * a Published version that hasn't expired, visibility Public or On request, not withdrawn, not
 * archived, and (outside development) not a fixture.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property ?string $description
 * @property DocumentCategory $category
 * @property DocumentVisibility $visibility
 * @property bool $requires_email_verification
 * @property ?int $owner_id
 * @property int $display_order
 * @property ?Carbon $withdrawn_at
 * @property ?string $withdrawal_reason
 * @property ?Carbon $archived_at
 * @property bool $is_fixture
 * @property Carbon $updated_at
 */
class ProcurementDocument extends Model
{
    use Auditable;

    /** Mirrors the column defaults, so a new model's in-memory state matches the database. */
    protected $attributes = [
        'visibility' => 'internal',
        'requires_email_verification' => false,
        'display_order' => 0,
        'is_fixture' => false,
    ];

    protected $fillable = ['title', 'slug', 'description', 'category', 'visibility', 'requires_email_verification', 'owner_id', 'display_order'];

    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'visibility' => DocumentVisibility::class,
            'requires_email_verification' => 'boolean',
            'withdrawn_at' => 'datetime',
            'archived_at' => 'datetime',
            'is_fixture' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProcurementDocument $d) {
            // Visibility decides who can obtain the file, so changing it is a publication decision.
            $user = auth()->user();
            if ($user !== null && $d->exists && $d->isDirty('visibility') && ! $user->can(Permission::DocumentsPublish->value)
                && ! DocumentWorkflow::isTransitioning() && ! CapabilityStatements::isTransitioning()) {
                throw new AuthorizationException('Changing who can obtain a document needs the document publication permission.');
            }
        });
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    /** @return HasOne<DocumentVersion, $this> */
    public function publishedVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->where('status', VersionStatus::Published);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<DocumentRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    public function isAvailable(): bool
    {
        return $this->withdrawn_at === null && $this->archived_at === null;
    }

    /** @param Builder<ProcurementDocument> $q */
    public function scopeListable(Builder $q): void
    {
        $q->whereIn('visibility', [DocumentVisibility::Public, DocumentVisibility::OnRequest])
            ->whereNull('withdrawn_at')->whereNull('archived_at')
            ->when(app()->isProduction(), fn (Builder $q) => $q->where('is_fixture', false))
            ->whereHas('publishedVersion', fn (Builder $v) => $v->where(fn (Builder $d) => $d->whereNull('expiry_date')->orWhere('expiry_date', '>=', today())));
    }

    public function nextVersionNumber(): int
    {
        return (int) DocumentVersion::query()->where('procurement_document_id', $this->id)->max('version_number') + 1;
    }
}
