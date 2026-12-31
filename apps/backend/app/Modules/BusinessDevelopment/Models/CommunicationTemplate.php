<?php

namespace App\Modules\BusinessDevelopment\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\BusinessDevelopment\Enums\TemplatePurpose;
use Illuminate\Database\Eloquent\Model;

/**
 * An editable business development email template (spec §20). Placeholders are a fixed list
 * (TemplateRenderer::PLACEHOLDERS); values are escaped. Templates are drafts for a person to
 * review and send: nothing is sent automatically or in bulk.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property TemplatePurpose $purpose
 * @property string $subject
 * @property string $body
 * @property bool $is_active
 */
class CommunicationTemplate extends Model
{
    use Auditable;

    protected $fillable = ['name', 'purpose', 'subject', 'body', 'is_active'];

    protected function casts(): array
    {
        return ['purpose' => TemplatePurpose::class, 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (CommunicationTemplate $t) => $t->updated_by = auth()->id() ?? $t->updated_by);
    }
}
