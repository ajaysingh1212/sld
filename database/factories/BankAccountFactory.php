<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\BusinessRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankAccount>
 */
class BankAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_record_id' => fn (): int => BusinessRecord::withoutEvents(fn (): BusinessRecord => BusinessRecord::factory()->create(['module' => 'bank-accounts']))->id,
            'opening_balance_paise' => 10000000, 'balance_paise' => 10000000, 'allow_overdraft' => false,
        ];
    }
}
