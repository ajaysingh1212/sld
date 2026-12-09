<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fn (): string => 'PI-'.strtoupper(Str::random(12)), 'submission_token' => fn (): string => (string) Str::uuid(),
            'kind' => 'purchase', 'party_id' => BusinessRecord::factory()->state(['module' => 'parties']), 'created_by' => User::factory(), 'invoice_date' => today(),
            'taxable_paise' => 254237, 'tax_paise' => 45763, 'cash_paise' => 100000, 'discount_paise' => 0, 'total_paise' => 400000, 'paid_paise' => 0,
        ];
    }
}
