<?php

namespace Database\Factories;

use App\Models\BankEntry;
use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankEntry>
 */
class BankEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_payment_id' => InvoicePayment::factory(),
            'bank_account_id' => fn (array $attributes): int => InvoicePayment::query()->whereKey($attributes['invoice_payment_id'])->sole()->bank_account_id,
            'created_by' => fn (array $attributes): int => InvoicePayment::query()->whereKey($attributes['invoice_payment_id'])->sole()->created_by,
            'amount_paise' => -10000, 'balance_after_paise' => 9990000, 'entry_date' => today(),
        ];
    }
}
