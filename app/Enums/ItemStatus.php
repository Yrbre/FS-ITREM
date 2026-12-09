<?php

namespace App\Enums;

enum ItemStatus: string
{
    use HasOptions;

    case Active = 'active';
    case DueSoon = 'due_soon';
    case InProgress = 'in_progress';
    case Overdue = 'overdue';
    case Stopped = 'stopped';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::DueSoon => 'Due Soon',
            self::InProgress => 'In Progress',
            self::Overdue => 'Overdue',
            self::Stopped => 'Stopped',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::DueSoon => 'warning',
            self::InProgress => 'info',
            self::Overdue => 'danger',
            self::Stopped => 'neutral',
        };
    }
}
