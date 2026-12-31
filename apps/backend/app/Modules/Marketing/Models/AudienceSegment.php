<?php

namespace App\Modules\Marketing\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * A simple, transparent audience definition (spec §28): topic preferences, subscription source
 * and campaign participation. No behavioural profiling and no sensitive characteristics.
 *
 * @property int $id
 * @property string $name
 * @property ?string $description
 * @property array<string, mixed> $rules topics, sources, campaign_ids
 * @property bool $is_fixture
 */
class AudienceSegment extends Model
{
    use Auditable;

    protected $fillable = ['name', 'description', 'rules'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'is_fixture' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (AudienceSegment $s) {
            $r = $s->rules ?? [];
            $s->rules = [
                'topics' => array_values(array_filter(array_map('strval', (array) ($r['topics'] ?? [])), fn ($v) => preg_match('/^[a-z0-9-]{1,120}$/', $v) === 1)),
                'sources' => array_values(array_filter(array_map('strval', (array) ($r['sources'] ?? [])), fn ($v) => preg_match('/^[a-z0-9:_-]{1,40}$/', $v) === 1)),
                'campaign_ids' => array_map('intval', array_values((array) ($r['campaign_ids'] ?? []))),
            ];
            $s->created_by ??= auth()->id();
        });
    }
}
