<?php

namespace Database\Seeders;

use App\Models\BusinessRecord;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PurchaseDocumentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $actor = User::query()->whereHas('role', fn ($roles) => $roles->where('system_key', 'super-admin'))->first();
        if (! $actor || PurchaseDocument::query()->where('created_by', $actor->id)->exists()) {
            return;
        }
        $party = BusinessRecord::query()->visibleTo($actor)->where('module', 'parties')->first();
        $item = BusinessRecord::query()->inventoryItemsFor($actor)->with('itemProfile')->first();
        if (! $party || ! $item) {
            return;
        }
        $line = ['item_id' => $item->id, 'item_name' => $item->name, 'item_type' => 'electric', 'quantity' => 1, 'gst_price' => $item->itemProfile?->purchase_gst_paise / 100, 'cash_price' => $item->itemProfile?->purchase_cash_paise / 100, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0];
        PurchaseDocument::query()->create(['number' => 'PE-DEMO-'.strtoupper(Str::random(8)), 'submission_token' => (string) Str::uuid(), 'module' => 'purchase-estimate', 'created_by' => $actor->id, 'party_id' => $party->id, 'user_group_id' => $party->user_group_id, 'document_date' => today(), 'data' => ['invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'notes' => 'Demonstration draft. Not a posted purchase.', 'lines' => [$line]], 'company_snapshot' => $actor->company_profile, 'total_paise' => ($item->itemProfile->purchase_gst_paise ?? 0) + ($item->itemProfile->purchase_cash_paise ?? 0)]);
    }
}
