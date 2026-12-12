<?php

namespace Database\Factories;

use App\Actions\Inventory\ReplacementSource;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Replacement;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Replacement> */
class ReplacementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => 'RPL-'.strtoupper(Str::random(12)), 'submission_token' => (string) Str::uuid(),
            'created_by' => User::factory(), 'party_id' => BusinessRecord::factory()->state(['module' => 'parties']),
            'invoice_id' => fn (array $a): int => Invoice::factory()->create(['kind' => 'sale', 'party_id' => $a['party_id'], 'created_by' => $a['created_by']])->id,
            'item_type' => 'electric',
            'old_stock_unit_id' => StockUnit::factory()->state(['item_type' => 'electric', 'status' => 'replacement']),
            'new_stock_unit_id' => fn (array $a): int => StockUnit::factory()->create(['item_type' => $a['item_type'], 'holder_party_id' => $a['party_id']])->id,
            'record_id' => fn (array $a): int => BusinessRecord::factory()->posted()->create(['module' => 'replacement', 'created_by' => $a['created_by'], 'updated_by' => $a['created_by'], 'quantity' => 1, 'total_paise' => 0])->id,
            'new_received_movement_id' => fn (array $a): int => StockMovement::factory()->create(['stock_unit_id' => $a['new_stock_unit_id'], 'direction' => 1, 'holder_party_id' => $a['party_id']])->id,
            'old_received_movement_id' => fn (array $a): int => StockMovement::factory()->create(['stock_unit_id' => $a['old_stock_unit_id'], 'direction' => 1, 'holder_party_id' => null])->id,
            'replacement_date' => today(), 'reason' => 'Device stopped responding.', 'status' => 'posted', 'sale_amount_paise' => 250000,
            'image' => ['path' => 'replacement-images/factory.png', 'name' => 'device.png', 'mime' => 'image/png', 'size' => 70, 'sha256' => hash('sha256', 'factory')],
            'old_snapshot' => fn (array $a): array => app(ReplacementSource::class)->device(StockUnit::query()->whereKey($a['old_stock_unit_id'])->firstOrFail()),
            'new_snapshot' => fn (array $a): array => app(ReplacementSource::class)->device(StockUnit::query()->whereKey($a['new_stock_unit_id'])->firstOrFail()),
            'party_snapshot' => fn (array $a): array => ['id' => $a['party_id'], 'name' => BusinessRecord::query()->whereKey($a['party_id'])->firstOrFail()->name],
        ];
    }
}
