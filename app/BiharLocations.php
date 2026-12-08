<?php

namespace App;

use Illuminate\Support\Facades\File;

final class BiharLocations
{
    /**
     * Offline district-linked settlements, supplemented with census cities and urban local bodies.
     *
     * @see https://github.com/afnanplk/Indian_State_district_City
     * @see https://github.com/recurze/IndianCities
     * @see https://en.wikipedia.org/wiki/List_of_urban_local_bodies_in_Bihar
     */
    /** @return array<string, list<string>> */
    private static function locations(): array
    {
        return json_decode(File::get(resource_path('bihar-locations.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    public static function districts(): array
    {
        return array_keys(self::locations());
    }

    /** @return list<string> */
    public static function cities(?string $district): array
    {
        return self::locations()[$district ?? ''] ?? [];
    }
}
