<?php

namespace App\Modules\BusinessDevelopment\Enums;

/** Task status. "Overdue" is calculated, never stored (spec §18). */
enum TaskStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Filament badge colour. The label always carries the meaning; colour is secondary. */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::InProgress => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'gray',
        };
    }
}
