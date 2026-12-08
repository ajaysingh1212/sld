<?php

namespace Database\Factories;

use App\Models\StockMovement;
use App\Models\StockUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_unit_id' => StockUnit::factory(),
            'business_record_id' => fn (array $attributes): int => StockUnit::query()->whereKey($attributes['stock_unit_id'])->sole()->source_record_id,
            'direction' => 1, 'cost_paise' => 400000, 'movement_date' => today(),
        ];
    }
}
