<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Portfolio\MediaKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * An image attached to a project: screenshot, logo, photograph or architecture diagram.
 *
 * The underlying media asset stays private. It is served publicly only while this row is
 * `publish_permitted` and the project is publicly visible (see PublicPortfolio::mediaIsPublic).
 * Adding, changing or removing permitted media changes the project's approved claims, so the
 * project's approval is reconciled after every change.
 *
 * @property int $id
 * @property int $project_id
 * @property int $media_asset_id
 * @property MediaKind $kind
 * @property ?string $title
 * @property ?string $caption
 * @property ?string $description
 * @property ?string $version
 * @property bool $is_cover
 * @property bool $publish_permitted
 * @property int $sort_order
 */
class ProjectMedia extends Model
{
    use Auditable;

    protected $table = 'project_media';

    protected $fillable = ['media_asset_id', 'kind', 'title', 'caption', 'description', 'version', 'is_cover', 'publish_permitted', 'sort_order'];

    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'is_cover' => 'boolean',
            'publish_permitted' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProjectMedia $m) {
            foreach (['title', 'caption', 'description', 'version'] as $field) {
                if ($m->{$field} !== null) {
                    $m->{$field} = trim(strip_tags((string) $m->{$field})) ?: null;
                }
            }
            if ($m->publish_permitted) {
                $asset = MediaAsset::query()->find($m->media_asset_id);
                if ($asset === null || $asset->is_fixture) {
                    throw ValidationException::withMessages(['publish_permitted' => 'Development fixture images can never be published.']);
                }
                if (blank($asset->alt_text) && $m->kind !== MediaKind::Diagram) {
                    throw ValidationException::withMessages(['publish_permitted' => 'Add alternative text to the image in the Media library before permitting publication.']);
                }
                if ($m->kind === MediaKind::Diagram && (blank($m->title) || blank($m->description))) {
                    throw ValidationException::withMessages(['description' => 'Diagrams need a title and a text description before they can be published.']);
                }
            }
        });

        $reconcile = function (ProjectMedia $m) {
            $project = Project::withTrashed()->find($m->project_id);
            $project?->reconcileApproval();
        };
        static::saved($reconcile);
        static::deleted($reconcile);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
