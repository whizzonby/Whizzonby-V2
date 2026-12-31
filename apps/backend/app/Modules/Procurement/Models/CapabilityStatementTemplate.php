<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Audit\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A capability statement variant (spec §22): corporate, public sector, international
 * development, software engineering, cloud and DevOps, cybersecurity, technology partnership.
 * Templates hold only defaults (audience, suggested services and industries, a draft positioning
 * paragraph). Every statement made from one is reviewed and approved on its own.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $audience
 * @property ?string $description
 * @property ?string $focus
 * @property ?list<string> $default_service_slugs
 * @property ?list<string> $default_industry_slugs
 * @property bool $is_active
 * @property int $display_order
 * @property Carbon $updated_at
 */
class CapabilityStatementTemplate extends Model
{
    use Auditable;

    protected $fillable = ['key', 'name', 'audience', 'description', 'focus', 'default_service_slugs', 'default_industry_slugs', 'is_active', 'display_order'];

    protected function casts(): array
    {
        return ['default_service_slugs' => 'array', 'default_industry_slugs' => 'array', 'is_active' => 'boolean'];
    }
}
