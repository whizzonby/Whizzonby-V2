<?php

namespace App\Modules\Audit\Concerns;

use App\Modules\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Records create, update and delete events for the model in the audit log.
 *
 * Models can override:
 *   auditRedacted(): attributes recorded as changed but never stored in clear.
 *   auditIgnored():  attributes left out of diffs (noisy timestamps and the like).
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (self $m): void {
            $m->writeAudit('created', null, $m->auditableAttributes($m->getAttributes()));
        });

        static::updated(function (self $m): void {
            $changes = $m->auditableAttributes($m->getChanges());
            if ($changes === []) {
                return;
            }
            $m->writeAudit('updated', array_intersect_key($m->getOriginal(), $changes), $changes);
        });

        static::deleted(function (self $m): void {
            $m->writeAudit('deleted', $m->auditableAttributes($m->getOriginal()), null);
        });
    }

    /** @return list<string> */
    public function auditRedacted(): array
    {
        return [];
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return [];
    }

    /**
     * @param  array<string,mixed>  $attributes
     * @return array<string,mixed>
     */
    protected function auditableAttributes(array $attributes): array
    {
        return array_diff_key($attributes, array_flip(['created_at', 'updated_at', ...$this->auditIgnored()]));
    }

    /**
     * @param  array<string,mixed>|null  $old
     * @param  array<string,mixed>|null  $new
     */
    protected function writeAudit(string $action, ?array $old, ?array $new): void
    {
        app(AuditLogger::class)->record(
            event: Str::snake(class_basename($this)).'.'.$action,
            subject: $this,
            old: $old,
            new: $new,
            redact: $this->auditRedacted(),
        );
    }
}
