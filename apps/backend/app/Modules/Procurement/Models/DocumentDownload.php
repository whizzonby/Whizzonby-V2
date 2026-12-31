<?php

namespace App\Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Download audit event (spec §16). Records which version was obtained, through which channel
 * (public, grant or admin) and when. No IP address, token or user agent is stored: the grant
 * already identifies the approved recipient, and public downloads are anonymous by design.
 *
 * @property int $id
 * @property int $procurement_document_version_id
 * @property ?int $procurement_access_grant_id
 * @property string $channel
 * @property ?int $user_id
 * @property Carbon $downloaded_at
 */
class DocumentDownload extends Model
{
    public $timestamps = false;

    protected $table = 'procurement_document_downloads';

    protected $fillable = ['procurement_document_version_id', 'procurement_access_grant_id', 'channel', 'user_id', 'downloaded_at'];

    protected function casts(): array
    {
        return ['downloaded_at' => 'datetime'];
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'procurement_document_version_id');
    }
}
