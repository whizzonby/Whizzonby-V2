<?php

namespace App\Modules\Portfolio\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Portfolio\Concerns\HasPublicationWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base class for portfolio records that carry public claims and go through the publication
 * workflow: projects, case studies and products. See HasPublicationWorkflow and
 * PublicationWorkflow.
 */
abstract class PortfolioRecord extends Model
{
    use HasPublicationWorkflow, SoftDeletes;

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
