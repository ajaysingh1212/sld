<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InvoicePayment>
 */
class InvoicePaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fn (): string => 'PO-'.strtoupper(Str::random(12)), 'submission_token' => fn (): string => (string) Str::uuid(),
            'invoice_id' => Invoice::factory(), 'bank_account_id' => BankAccount::factory(), 'created_by' => User::factory(),
            'business_record_id' => BusinessRecord::factory()->state(['module' => 'payout']), 'amount_paise' => 10000, 'payment_date' => today(),
        ];
    }
}
