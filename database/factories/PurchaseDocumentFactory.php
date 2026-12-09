<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PurchaseDocument> */
class PurchaseDocumentFactory extends Factory
{
    /** @return array<string,mixed> */
    public function definition(): array
    {
        return ['number' => 'PE-'.strtoupper(Str::random(12)), 'submission_token' => (string) Str::uuid(), 'module' => 'purchase-estimate', 'created_by' => User::factory(), 'party_id' => BusinessRecord::factory()->state(['module' => 'parties']), 'document_date' => today(), 'data' => fn (): array => ['invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [['item_id' => BusinessRecord::factory()->create(['module' => 'items'])->id, 'item_name' => 'Demo GPS device', 'item_type' => 'electric', 'quantity' => 1, 'gst_price' => 1180, 'cash_price' => 100, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0]]], 'total_paise' => 128000];
    }
}
