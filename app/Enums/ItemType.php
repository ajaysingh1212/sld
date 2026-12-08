<?php

namespace App\Enums;

enum ItemType: string
{
    case Fuel = 'fuel';
    case Electric = 'electric';
    case Cng = 'cng';

    public function label(): string
    {
        return match ($this) {
            self::Fuel => 'Fuel', self::Electric => 'Electric', self::Cng => 'CNG',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $type): array => ['value' => $type->value, 'label' => $type->label()], self::cases()), 'label', 'value');
    }
}
