<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\ExternalUrl;
use App\Modules\Portfolio\TechnologyCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A technology that projects can reference (spec §31). Not a public page of its own (no
 * keyword-stuffing landing pages); it appears only inside published project content.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property TechnologyCategory $category
 * @property ?string $description
 * @property ?int $logo_media_id
 * @property ?string $website_url
 */
class Technology extends Model
{
    use Auditable;

    protected $fillable = ['name', 'slug', 'category', 'description', 'logo_media_id', 'website_url'];

    protected function casts(): array
    {
        return ['category' => TechnologyCategory::class];
    }

    protected static function booted(): void
    {
        static::saving(function (Technology $t) {
            $t->name = trim(strip_tags($t->name));
            $t->slug = $t->slug ?: Str::slug($t->name);
            $t->description = $t->description !== null ? trim(strip_tags($t->description)) : null;
            if ($t->website_url !== null && $t->website_url !== '' && ! ExternalUrl::isSafe($t->website_url)) {
                throw ValidationException::withMessages(['website_url' => 'Enter a full https:// address.']);
            }
        });
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_technology');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_media_id');
    }
}
