<?php

namespace Database\Seeders;

use App\Actions\Inventory\PostPurchaseReturn;
use App\Models\Invoice;
use App\Models\StockUnit;

class PurchaseReturnSeeder extends SldSeeder
{
    public function run(): void
    {
        $invoice = Invoice::query()->where('reference', 'SLD-PUR-CENTRAL')->sole();
        $lines = [];
        foreach ($invoice->lines as $line) {
            $serial = 'SLD-PUR-CENTRAL-'.strtoupper($line->item_type).'-0020';
            $unit = StockUnit::query()->where('serial_number', $serial)->sole();
            $lines[] = ['line_id' => $line->id, 'quantity' => 1, 'stock_unit_ids' => [$unit->id]];
        }
        app(PostPurchaseReturn::class)->execute($this->actor(), [
            'submission_token' => $this->token('SLD-RETURN-001'), 'invoice_id' => $invoice->id,
            'party_id' => $invoice->party_id, 'return_date' => $this->date(1), 'lines' => $lines,
            'notes' => 'One unused device of each type returned to the supplier.',
        ]);
    }
}
