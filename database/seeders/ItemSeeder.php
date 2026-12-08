<?php

namespace Database\Seeders;

use App\Models\BusinessRecord;
use App\Models\Item;
use Illuminate\Database\Seeder;

class ItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        BusinessRecord::withTrashed()->where('module', 'items')->chunkById(200, function ($records): void {
            foreach ($records as $record) {
                Item::query()->firstOrCreate(['business_record_id' => $record->id], ['code' => 'IT-'.str_pad((string) $record->id, 10, '0', STR_PAD_LEFT)]);
            }
        });
    }
}
