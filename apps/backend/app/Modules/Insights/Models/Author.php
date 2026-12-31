<?php

namespace App\Modules\Insights\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A byline (spec §13): a real, verified person or an approved organisational byline such as
 * "Whizzonby Engineering". Never invented; a stock photo is never used as a person's photo.
 *
 * @property int $id
 * @property string $slug
 * @property string $display_name
 * @property ?string $professional_title
 * @property ?string $biography
 * @property list<string>|null $expertise
 * @property array<int, mixed>|null $links verified https links [{label, url}]
 * @property ?int $photo_media_id
 * @property bool $is_organisation
 * @property bool $is_public
 * @property ?Carbon $verified_at
 * @property ?int $verified_by
 * @property ?int $user_id
 * @property bool $is_fixture
 * @property-read ?MediaAsset $photo
 */
class Author extends Model
{
    use Auditable;

    protected $fillable = ['slug', 'display_name', 'professional_title', 'biography', 'expertise', 'links', 'photo_media_id', 'is_organisation', 'user_id'];

    protected function casts(): array
    {
        return ['expertise' => 'array', 'links' => 'array', 'is_organisation' => 'boolean', 'is_public' => 'boolean',
            'is_fixture' => 'boolean', 'verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Author $a) {
            $a->slug = Str::slug($a->slug ?: $a->display_name);
            // Only https links with a label; anything else is dropped.
            $a->links = array_values(array_filter(array_map(fn ($l) => is_array($l) && str_starts_with((string) ($l['url'] ?? ''), 'https://') && trim((string) ($l['label'] ?? '')) !== ''
                ? ['label' => Str::limit(trim(strip_tags((string) $l['label'])), 60, ''), 'url' => (string) $l['url']] : null, $a->links ?? [])));
            // Changing who the byline describes needs re-verification before it can be public.
            if ($a->exists && $a->isDirty(['display_name', 'professional_title', 'biography', 'expertise', 'links', 'photo_media_id'])) {
                $a->verified_at = null;
                $a->is_public = false;
            }
        });
    }

    public function publicPath(): string
    {
        return '/insights/authors/'.$this->slug;
    }

    /** @param Builder<Author> $q */
    public function scopeVisible(Builder $q): void
    {
        $q->where('is_public', true)->whereNotNull('verified_at');
    }

    public function isVisible(): bool
    {
        return $this->is_public && $this->verified_at !== null;
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'photo_media_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Article, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
