<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PurchaseDocument;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostPurchaseReturn
{
    /** @param array<string,mixed> $data */
    public function execute(User $actor, array $data): PurchaseDocument
    {
        return DB::transaction(function () use ($actor, $data): PurchaseDocument {
            $invoice = Invoice::query()->visibleTo($actor)->where('kind', 'purchase')->lockForUpdate()->whereKey($data['invoice_id'])->firstOrFail();
            $previous = PurchaseDocument::query()->where('submission_token', $data['submission_token'])->first();
            if ($previous) {
                abort_unless($previous->created_by === $actor->id && $previous->module === 'purchase-return' && $previous->invoice_id === $invoice->id, 403);

                return $previous;
            }
            if ($invoice->party_id !== (int) $data['party_id'] || $data['return_date'] < $invoice->invoice_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['invoice_id' => 'Select the party purchase invoice and a return date on or after its purchase date.']);
            }
            $holder = Party::query()->where('user_id', $invoice->created_by)->value('business_record_id');
            $lines = $invoice->lines()->lockForUpdate()->get()->keyBy('id');
            $total = 0;
            $entries = [];
            $seen = [];
            $number = 'PRT-'.strtoupper(Str::random(12));
            foreach ($data['lines'] as $entry) {
                $line = $lines->get((int) $entry['line_id']);
                $ids = $entry['stock_unit_ids'];
                if (! $line || count($ids) !== (int) $entry['quantity'] || isset($seen[$line->id])) {
                    throw ValidationException::withMessages(['lines' => 'Choose each invoice line once and select exactly the requested return quantity.']);
                } $seen[$line->id] = true;
                $units = StockUnit::query()->where('source_record_id', $line->business_record_id)->available()->where('holder_party_id', $holder)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                if ($units->count() !== count($ids)) {
                    throw ValidationException::withMessages(['lines' => 'Some selected serials were sold, returned or are no longer in your stock.']);
                }
                $already = StockUnit::query()->where('source_record_id', $line->business_record_id)->where('status', 'returned')->count();
                $amount = (int) round($line->total_paise * ($already + count($ids)) / $line->quantity) - (int) round($line->total_paise * $already / $line->quantity);
                $record = BusinessRecord::query()->create(['module' => 'purchase-return', 'name' => $number.' ? '.$line->item_name, 'reference' => $number, 'record_date' => $data['return_date'], 'created_by' => $actor->id, 'updated_by' => $actor->id, 'user_group_id' => $invoice->user_group_id, 'status' => 'posted', 'party_id' => $invoice->party_id, 'item_id' => $line->item_id, 'quantity' => count($ids), 'rate_paise' => intdiv($amount, count($ids)), 'total_paise' => $amount]);
                $serials = [];
                foreach ($units as $unit) {
                    if ($unit->activationClaim()->lockForUpdate()->first() !== null || $unit->movements()->whereDate('movement_date', '>', $data['return_date'])->exists()) {
                        throw ValidationException::withMessages(['return_date' => 'Return cannot be dated before the latest serial movement.']);
                    }
                    StockMovement::query()->create(['business_record_id' => $record->id, 'stock_unit_id' => $unit->id, 'direction' => -1, 'holder_party_id' => $holder, 'cost_paise' => $unit->cost_paise, 'movement_date' => $data['return_date']]);
                    $unit->update(['status' => 'returned']);
                    $serials[] = ['serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number];
                }
                $entries[] = ['line_id' => $line->id, 'item_id' => $line->item_id, 'item_name' => $line->item_name, 'item_type' => $line->item_type, 'quantity' => count($ids), 'unit' => $line->unit, 'total_paise' => $amount, 'serials' => $serials, 'stock_unit_ids' => $ids];
                $total += $amount;
            }
            $document = PurchaseDocument::query()->create(['module' => 'purchase-return', 'number' => $number, 'submission_token' => $data['submission_token'], 'created_by' => $actor->id, 'user_group_id' => $invoice->user_group_id, 'party_id' => $invoice->party_id, 'invoice_id' => $invoice->id, 'document_date' => $data['return_date'], 'status' => 'posted', 'data' => ['lines' => $entries, 'notes' => $data['notes'] ?? null], 'company_snapshot' => $invoice->company_snapshot, 'total_paise' => $total]);
            $invoice->increment('returned_paise', $total);
            $invoice->increment('revision');
            Activity::record($actor, 'Purchase return posted', $document, null, ['invoice_id' => $invoice->id, 'credit_paise' => $total, 'lines' => $entries]);

            return $document;
        }, 3);
    }
}
