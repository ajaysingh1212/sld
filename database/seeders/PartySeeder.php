<?php

namespace Database\Seeders;

use App\Models\BusinessRecord;
use App\Models\Party;
use Illuminate\Database\Seeder;

class PartySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        BusinessRecord::withTrashed()->where('module', 'parties')->chunkById(200, function ($records): void {
            foreach ($records as $record) {
                Party::withTrashed()->firstOrCreate(['business_record_id' => $record->id], [
                    'name' => $record->name, 'reference' => $record->reference, 'notes' => $record->notes,
                    'deleted_at' => $record->deleted_at,
                ]);
            }
        });
    }
}
