<?php

namespace App\Modules\Insights\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\SeoMetadata;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Str;

/**
 * A content pillar (spec §14). A topic page exists only while it has live articles, and is
 * indexable only with enough of them to be useful (config whizzonby.insights.indexable_topic_min).
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property ?string $description
 * @property int $display_order
 * @property bool $is_active
 */
class Topic extends Model
{
    use Auditable;

    protected $fillable = ['slug', 'title', 'description', 'display_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (Topic $t) => $t->slug = Str::slug($t->slug ?: $t->title));
    }

    public function publicPath(): string
    {
        return '/insights/topics/'.$this->slug;
    }

    /** @return BelongsToMany<Article, $this> */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_topic');
    }

    /** @return MorphOne<SeoMetadata, $this> */
    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}
