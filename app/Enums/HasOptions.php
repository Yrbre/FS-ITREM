<?php

namespace App\Enums;

trait HasOptions
{
    /** @return list<array{value: string, label: string, color?: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => array_filter([
            'value' => $case->value,
            'label' => $case->label(),
            'color' => method_exists($case, 'color') ? $case->color() : null,
        ], fn ($v) => $v !== null), self::cases());
    }
}
