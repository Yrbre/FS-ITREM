<?php

namespace App\Enums;

enum ReminderType: string
{
    use HasOptions;

    case Scheduled = 'scheduled';
    case Overdue = 'overdue';
    case Manual = 'manual';
    case Test = 'test';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Overdue => 'Overdue',
            self::Manual => 'Manual',
            self::Test => 'Test',
        };
    }
}
