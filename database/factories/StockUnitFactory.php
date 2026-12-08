<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\Item;
use App\Models\StockUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockUnit>
 */
class StockUnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => fn (): int => Item::factory()->create()->business_record_id,
            'source_record_id' => fn (array $attributes): int => BusinessRecord::factory()->posted()->create(['module' => 'opening-stock', 'item_id' => $attributes['item_id']])->id,
            'item_type' => 'electric', 'serial_number' => fn (): string => strtoupper(fake()->unique()->bothify('SN-????-########')),
            'status' => 'in_stock', 'purchase_gst_paise' => 300000, 'purchase_cash_paise' => 100000,
            'cost_paise' => 400000, 'received_on' => today(),
        ];
    }
}
