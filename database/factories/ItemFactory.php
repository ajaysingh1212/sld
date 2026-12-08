<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_record_id' => fn (): int => BusinessRecord::withoutEvents(fn (): BusinessRecord => BusinessRecord::factory()->create(['module' => 'items']))->id,
            'code' => fn (): string => Item::generateCode(), 'serial_tracking' => true,
            'purchase_gst_paise' => 300000, 'purchase_cash_paise' => 100000, 'purchase_total_paise' => 400000,
            'sales_gst_paise' => 400000, 'sales_cash_paise' => 100000, 'sales_total_paise' => 500000,
        ];
    }
}
