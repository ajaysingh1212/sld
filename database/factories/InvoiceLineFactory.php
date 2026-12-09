<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceLine>
 */
class InvoiceLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(), 'item_id' => BusinessRecord::factory(),
            'business_record_id' => fn (array $attributes): int => BusinessRecord::factory()->posted()->create(['module' => 'purchase', 'item_id' => $attributes['item_id']])->id,
            'item_name' => 'Factory device', 'item_type' => 'electric', 'quantity' => 1,
            'gst_unit_paise' => 300000, 'cash_unit_paise' => 100000, 'tax_basis_points' => 1800, 'discount_paise' => 0,
            'taxable_paise' => 254237, 'tax_paise' => 45763, 'cash_paise' => 100000, 'total_paise' => 400000,
        ];
    }
}
