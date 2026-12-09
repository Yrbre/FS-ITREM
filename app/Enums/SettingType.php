<?php

namespace App\Enums;

enum SettingType: string
{
    case String = 'string';
    case Int = 'int';
    case Bool = 'bool';
    case Time = 'time';

    public function label(): string
    {
        return match ($this) {
            self::String => 'Text',
            self::Int => 'Number',
            self::Bool => 'Yes/No',
            self::Time => 'Time',
        };
    }

    public function cast(?string $value): string|int|bool|null
    {
        if ($value === null) {
            return null;
        }

        return match ($this) {
            self::Int => (int) $value,
            self::Bool => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            self::String, self::Time => $value,
        };
    }
}
