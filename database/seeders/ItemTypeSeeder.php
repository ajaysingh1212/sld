<?php

namespace Database\Seeders;

use App\Enums\ItemType;

class ItemTypeSeeder extends SldSeeder
{
    public function run(): void
    {
        foreach (ItemType::cases() as $type) {
            $this->record('item-types', 'SLD-TYPE-'.strtoupper($type->value), $type->label(), [
                'notes' => $type === ItemType::Fuel ? 'Fuel units require both device and RTO serial numbers.' : 'Each unit requires a unique device serial number.',
            ]);
        }
    }
}
