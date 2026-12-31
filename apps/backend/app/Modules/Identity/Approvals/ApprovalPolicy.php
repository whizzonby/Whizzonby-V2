<?php

namespace App\Modules\Identity\Approvals;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Approval separation settings for one domain. Changes are audited.
 *
 * @property int $id
 * @property ApprovalDomain $domain
 * @property bool $four_eyes the author may not approve (or security-review) their own work
 * @property bool $separate_publisher the approver may not also publish or record the submission
 * @property ?int $updated_by
 */
class ApprovalPolicy extends Model
{
    use Auditable;

    protected $fillable = ['four_eyes', 'separate_publisher'];

    protected function casts(): array
    {
        return ['domain' => ApprovalDomain::class, 'four_eyes' => 'boolean', 'separate_publisher' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
