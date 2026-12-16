<?php

namespace App;

use Illuminate\Support\Facades\File;

class BiharTerritories
{
    /** @return array{source: string, rtoSource: string, license: string, viewBox: string, districts: list<array{code: string, name: string, path: string, x: float, y: float}>} */
    public static function map(): array
    {
        return json_decode(File::get(resource_path('bihar-districts.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function code(?string $name, ?string $reference = null): ?string
    {
        foreach ([$name, $reference] as $value) {
            if (preg_match('/\bBR[\s-]*([0-9]{1,2})\b/i', $value ?? '', $matches)) {
                return 'BR'.str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }
}
