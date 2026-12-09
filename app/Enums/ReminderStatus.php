<?php

namespace App\Enums;

enum ReminderStatus: string
{
    use HasOptions;

    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'info',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}
