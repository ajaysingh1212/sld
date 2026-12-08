<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_record_id' => fn (): int => BusinessRecord::withoutEvents(fn (): BusinessRecord => BusinessRecord::factory()->create(['module' => 'parties']))->id,
            'name' => fn (array $attributes): string => BusinessRecord::query()->whereKey($attributes['business_record_id'])->sole()->name,
            'type' => 'buyer', 'state' => 'Bihar', 'district' => 'Patna', 'city' => 'Patna',
            'gst_registration' => 'unregistered', 'opening_balance_type' => 'receivable',
            'opening_balance_paise' => 0, 'credit_limit_paise' => 0, 'credit_days' => 0,
        ];
    }
}
