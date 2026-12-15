<?php

namespace App\Modules\Enquiries\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Internal note on an enquiry. Notes are append-only (no edits or deletion through the
 * application). They're never exposed outside the admin panel, and the note text is redacted
 * from the audit log.
 *
 * @property int $id
 * @property int $enquiry_id
 * @property ?int $user_id
 * @property string $body
 */
class EnquiryNote extends Model
{
    use Auditable;

    public const UPDATED_AT = null;

    protected $fillable = ['body'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function auditRedacted(): array
    {
        return ['body'];
    }

    protected static function booted(): void
    {
        static::creating(function (EnquiryNote $n) {
            $n->user_id ??= auth()->id();
            $n->body = trim(strip_tags($n->body));
        });
        static::updating(fn () => throw new LogicException('Enquiry notes cannot be edited.'));
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
