<?php

namespace App\Actions\Inventory;

use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Party;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class SaleStock
{
    /** @return Collection<int, stdClass> */
    public function allocations(Invoice $invoice): Collection
    {
        return DB::table('invoice_stock_allocations')->where('invoice_id', $invoice->id)->where('active', true)->orderBy('stock_unit_id')->get();
    }

    public function receipt(Invoice $invoice, InvoiceLine $line, User $actor): BusinessRecord
    {
        return BusinessRecord::query()->create([
            'module' => 'stock-transfer-in', 'name' => 'Received · '.$invoice->number.' · '.$line->item_name,
            'reference' => $invoice->number, 'record_date' => $invoice->invoice_date, 'status' => 'posted',
            'created_by' => Party::query()->where('business_record_id', $invoice->party_id)->value('user_id') ?? $invoice->created_by,
            'updated_by' => $actor->id, 'item_id' => $line->item_id, 'party_id' => $invoice->party_id,
            'quantity' => $line->quantity, 'total_paise' => $line->total_paise,
            'rate_paise' => intdiv($line->total_paise, max(1, $line->quantity)),
        ]);
    }

    public function transfer(Invoice $invoice, InvoiceLine $line, BusinessRecord $receipt, StockUnit $unit, int $gst, int $cash, bool $revision = false): void
    {
        $snapshot = [
            'seller_party_id' => $unit->holder_party_id, 'previous_gst_paise' => $unit->purchase_gst_paise,
            'previous_cash_paise' => $unit->purchase_cash_paise, 'previous_cost_paise' => $unit->cost_paise,
            'previous_received_on' => $unit->received_on->toDateString(),
        ];
        $date = $revision ? today() : $invoice->invoice_date;
        $record = $line->record;
        if ($revision || $record->stockMovements()->where('stock_unit_id', $unit->id)->exists()) {
            $record = $record->replicate();
            $record->fill(['module' => 'sales-stock-out', 'name' => 'Sales revision · '.$invoice->number.' · '.$unit->serial_number,
                'record_date' => $date, 'quantity' => 1, 'rate_paise' => $unit->cost_paise, 'total_paise' => $unit->cost_paise]);
            $record->save();
        }
        if ($receipt->stockMovements()->where('stock_unit_id', $unit->id)->exists()) {
            $receipt = $receipt->replicate();
            $receipt->save();
        }
        $issued = $this->movement($record, $unit, -1, $unit->holder_party_id, $unit->cost_paise);
        $unit->update(['holder_party_id' => $invoice->party_id, 'purchase_gst_paise' => $gst, 'purchase_cash_paise' => $cash, 'cost_paise' => $gst + $cash, 'received_on' => $date]);
        $received = $this->movement($receipt, $unit, 1, $invoice->party_id, $gst + $cash);
        DB::table('invoice_stock_allocations')->insert($snapshot + [
            'invoice_id' => $invoice->id, 'invoice_line_id' => $line->id, 'stock_unit_id' => $unit->id,
            'buyer_party_id' => $invoice->party_id, 'receipt_record_id' => $receipt->id,
            'issued_movement_id' => $issued->id, 'received_movement_id' => $received->id,
            'buyer_gst_paise' => $gst, 'buyer_cash_paise' => $cash, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function canReverse(stdClass $allocation, StockUnit $unit): bool
    {
        return $unit->status === 'in_stock' && $unit->activationClaim()->lockForUpdate()->first() === null
            && $unit->holder_party_id === (int) $allocation->buyer_party_id
            && (int) ($unit->getAttribute('movements_max_id') ?? $unit->movements()->max('id')) === (int) $allocation->received_movement_id;
    }

    public function restore(Invoice $invoice, stdClass $allocation, StockUnit $unit, User $actor): void
    {
        if (! $this->canReverse($allocation, $unit)) {
            throw ValidationException::withMessages(['lines' => 'Serial '.$unit->serial_number.' has moved after this sale and cannot be removed or repriced.']);
        }
        if ($allocation->previous_gst_paise === null || $allocation->previous_cash_paise === null) {
            throw ValidationException::withMessages(['lines' => 'The original GST/cash cost of serial '.$unit->serial_number.' is unavailable. Its historical allocation cannot be reversed.']);
        }
        foreach ([-1, 1] as $direction) {
            $holder = $direction === -1 ? $allocation->buyer_party_id : $allocation->seller_party_id;
            $cost = $direction === -1 ? $unit->cost_paise : $allocation->previous_cost_paise;
            $record = BusinessRecord::query()->create([
                'module' => $direction === -1 ? 'stock-adjustment-out' : 'stock-adjustment-in',
                'name' => 'Sales revision · '.$invoice->number.' · '.$unit->serial_number,
                'reference' => $invoice->number, 'record_date' => today(), 'status' => 'posted',
                'created_by' => $direction === -1 ? (Party::query()->where('business_record_id', $holder)->value('user_id') ?? $invoice->created_by) : $invoice->created_by,
                'updated_by' => $actor->id, 'item_id' => $unit->item_id, 'party_id' => $holder,
                'quantity' => 1, 'rate_paise' => $cost, 'total_paise' => $cost,
            ]);
            $this->movement($record, $unit, $direction, $holder === null ? null : (int) $holder, (int) $cost);
        }
        $unit->update(['holder_party_id' => $allocation->seller_party_id, 'purchase_gst_paise' => $allocation->previous_gst_paise,
            'purchase_cash_paise' => $allocation->previous_cash_paise, 'cost_paise' => $allocation->previous_cost_paise,
            'received_on' => $allocation->previous_received_on]);
        DB::table('invoice_stock_allocations')->where('id', $allocation->id)->update(['active' => false, 'updated_at' => now()]);
    }

    public function reprice(stdClass $allocation, StockUnit $unit, int $gst, int $cash): void
    {
        if ((int) $allocation->buyer_gst_paise === $gst && (int) $allocation->buyer_cash_paise === $cash) {
            return;
        }
        if (! $this->canReverse($allocation, $unit)) {
            throw ValidationException::withMessages(['lines' => 'Serial '.$unit->serial_number.' has moved after this sale and cannot be repriced.']);
        }
        $unit->update(['purchase_gst_paise' => $gst, 'purchase_cash_paise' => $cash, 'cost_paise' => $gst + $cash]);
        StockMovement::query()->whereKey($allocation->received_movement_id)->update(['cost_paise' => $gst + $cash]);
        DB::table('invoice_stock_allocations')->where('id', $allocation->id)->update(['buyer_gst_paise' => $gst, 'buyer_cash_paise' => $cash, 'updated_at' => now()]);
    }

    /** Backfill posted sales created before allocation snapshots were introduced. Caller holds the invoice lock. */
    public function ensure(Invoice $invoice): void
    {
        if (DB::table('invoice_stock_allocations')->where('invoice_id', $invoice->id)->exists()) {
            return;
        }
        foreach ($invoice->lines as $line) {
            $issued = $line->record->stockMovements()->where('direction', -1)->orderBy('stock_unit_id')->get();
            foreach ($issued as $position => $movement) {
                if (DB::table('invoice_stock_allocations')->where('issued_movement_id', $movement->id)->exists()) {
                    continue;
                }
                $received = StockMovement::query()->where('stock_unit_id', $movement->stock_unit_id)->where('id', '>', $movement->id)->where('direction', 1)->orderBy('id')->first();
                $previous = StockMovement::query()->where('stock_unit_id', $movement->stock_unit_id)->where('id', '<', $movement->id)->where('direction', 1)->orderByDesc('id')->first();
                if (! $received || ! $previous || $received->holder_party_id !== $invoice->party_id) {
                    throw ValidationException::withMessages(['lines' => 'This historical sale has incomplete stock movement history.']);
                }
                $sourceLine = InvoiceLine::query()->where('business_record_id', $previous->business_record_id)->first();
                $sourceMovement = $previous;
                if (! $sourceLine) {
                    $sourceMovement = StockMovement::query()->where('stock_unit_id', $movement->stock_unit_id)->where('id', '<', $previous->id)->where('direction', -1)->orderByDesc('id')->first();
                    $sourceLine = $sourceMovement ? InvoiceLine::query()->where('business_record_id', $sourceMovement->business_record_id)->first() : null;
                }
                $gst = null;
                $cash = null;
                if ($sourceLine) {
                    $sourceIds = array_values(StockMovement::query()->where('business_record_id', $sourceMovement->business_record_id)->orderBy('stock_unit_id')->pluck('stock_unit_id')->all());
                    $offset = array_search($movement->stock_unit_id, $sourceIds, true);
                    if ($offset !== false) {
                        $gst = $this->portion($sourceLine->taxable_paise + $sourceLine->tax_paise, $sourceLine->quantity, $offset);
                        $cash = $this->portion($sourceLine->cash_paise, $sourceLine->quantity, $offset);
                        if ($gst + $cash !== $movement->cost_paise) {
                            $gst = $cash = null;
                        }
                    }
                }
                DB::table('invoice_stock_allocations')->insert([
                    'invoice_id' => $invoice->id, 'invoice_line_id' => $line->id, 'stock_unit_id' => $movement->stock_unit_id,
                    'seller_party_id' => $movement->holder_party_id, 'buyer_party_id' => $invoice->party_id,
                    'receipt_record_id' => $received->business_record_id, 'issued_movement_id' => $movement->id, 'received_movement_id' => $received->id,
                    'previous_gst_paise' => $gst, 'previous_cash_paise' => $cash, 'previous_cost_paise' => $movement->cost_paise,
                    'previous_received_on' => $previous->movement_date,
                    'buyer_gst_paise' => $this->portion($line->taxable_paise + $line->tax_paise, $line->quantity, $position),
                    'buyer_cash_paise' => $this->portion($line->cash_paise, $line->quantity, $position),
                    'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function portion(int $amount, int $quantity, int $position): int
    {
        return intdiv($amount, $quantity) + ($position < $amount % $quantity ? 1 : 0);
    }

    private function movement(BusinessRecord $record, StockUnit $unit, int $direction, ?int $holder, int $cost): StockMovement
    {
        return StockMovement::query()->create(['business_record_id' => $record->id, 'stock_unit_id' => $unit->id, 'holder_party_id' => $holder, 'direction' => $direction, 'cost_paise' => $cost, 'movement_date' => $record->record_date]);
    }
}
