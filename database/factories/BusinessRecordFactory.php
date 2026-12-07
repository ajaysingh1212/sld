<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BusinessRecord> */
class BusinessRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'module' => 'items', 'name' => fake()->words(3, true), 'reference' => fake()->unique()->bothify('SLD-####??'),
            'record_date' => '2026-12-07', 'status' => 'draft', 'created_by' => User::factory(),
            'updated_by' => fn (array $attributes): int => $attributes['created_by'],
            'quantity' => 1, 'rate_paise' => 0, 'total_paise' => 0,
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (): array => ['status' => 'posted']);
    }
}
