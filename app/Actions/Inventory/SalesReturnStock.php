<?php

namespace App\Actions\Inventory;

use App\Models\Invoice;
use App\Models\StockUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class SalesReturnStock
{
    public function __construct(private SaleStock $sales) {}

    public function unavailableReason(stdClass $allocation, StockUnit $unit, bool $lock = false): ?string
    {
        $returned = DB::table('sales_return_units')->where('allocation_id', $allocation->id);
        if (($lock ? $returned->lockForUpdate() : $returned)->exists()) {
            return 'Already returned';
        }
        if ($unit->status !== 'in_stock' || $unit->holder_party_id !== (int) $allocation->buyer_party_id) {
            return $unit->status === 'activated' ? 'Activated' : 'Sold / transferred';
        }
        $claim = $unit->activationClaim();
        if (($lock ? $claim->lockForUpdate() : $claim)->first() !== null) {
            return 'Reserved for activation';
        }
        if ($allocation->previous_gst_paise === null || $allocation->previous_cash_paise === null) {
            return 'Historical cost unavailable';
        }
        $movement = (int) $unit->movements()->max('id');
        while ($movement !== (int) $allocation->received_movement_id) {
            $return = DB::table('sales_return_units')->where('inbound_movement_id', $movement)->first();
            if (! $return || $return->restored_movement_id >= $movement) {
                return 'Stock belongs to a different receipt';
            }
            $movement = (int) $return->restored_movement_id;
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function lines(Invoice $invoice): array
    {
        $allocations = $this->sales->allocations($invoice);
        $units = StockUnit::query()->whereIn('id', $allocations->pluck('stock_unit_id'))->get()->keyBy('id');

        return array_values($invoice->lines->map(function ($line) use ($allocations, $units): array {
            $serials = $allocations->where('invoice_line_id', $line->id)->values()->map(function ($allocation) use ($units): array {
                $unit = $units[$allocation->stock_unit_id];
                $reason = $this->unavailableReason($allocation, $unit);

                return [
                    'id' => $unit->id, 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number,
                    'available' => $reason === null, 'status' => $reason ?? 'Available',
                    'credit_paise' => (int) $allocation->buyer_gst_paise + (int) $allocation->buyer_cash_paise,
                ];
            });

            return [
                'line_id' => $line->id, 'name' => $line->item_name, 'type' => $line->item_type, 'unit' => $line->unit,
                'sold' => $line->quantity, 'returned' => $serials->where('status', 'Already returned')->count(),
                'available' => $serials->where('available', true)->count(), 'amount' => $line->total_paise,
                'quantity' => 0, 'selected' => [], 'serials' => $serials->all(),
            ];
        })->all());
    }

    /** @param Collection<int, stdClass> $allocations
     * @return array{taxable_paise:int,tax_paise:int,cash_paise:int,discount_paise:int,total_paise:int}
     */
    public function credit(stdClass $allocation, Collection $allocations, int $taxable, int $discount): array
    {
        $gstTotal = (int) $allocations->sum('buyer_gst_paise');
        $before = 0;
        $position = 0;
        foreach ($allocations->values() as $index => $entry) {
            if ($entry->id === $allocation->id) {
                $position = $index;
                break;
            }
            $before += $entry->buyer_gst_paise;
        }
        $gst = (int) $allocation->buyer_gst_paise;
        $taxableShare = $gstTotal === 0 ? 0 : (int) round($taxable * ($before + $gst) / $gstTotal) - (int) round($taxable * $before / $gstTotal);
        $cash = (int) $allocation->buyer_cash_paise;

        return ['taxable_paise' => $taxableShare, 'tax_paise' => $gst - $taxableShare, 'cash_paise' => $cash,
            'discount_paise' => $this->sales->portion($discount, $allocations->count(), $position), 'total_paise' => $gst + $cash];
    }
}
