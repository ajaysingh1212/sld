<?php

namespace App\Actions\Inventory;

use App\Enums\ItemType;
use App\Models\BusinessRecord;
use App\Models\Item;
use App\Models\Party;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\ModuleCatalog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecordStockMovement
{
    /** @param list<array{item_type: string, serial_number: string, rto_serial_number?: string|null}> $rows
     * @param  list<int|string>  $unitIds
     */
    public function execute(BusinessRecord $entry, Item $item, array $rows = [], array $unitIds = []): void
    {
        if ($entry->status !== 'posted' || ! $item->serial_tracking) {
            return;
        }
        $direction = ModuleCatalog::stockDirections()[$entry->module];
        $newUnits = $direction > 0 && $entry->module !== 'sales-return';
        if ($newUnits) {
            $rows = array_map(fn (array $row): array => array_replace($row, [
                'serial_number' => strtoupper(trim($row['serial_number'])),
                'rto_serial_number' => empty($row['rto_serial_number']) ? null : strtoupper(trim($row['rto_serial_number'])),
            ]), $rows);
            Validator::make(['stock_units' => $rows], [
                'stock_units' => ['required', 'array', 'size:'.$entry->quantity, 'max:500'],
                'stock_units.*.item_type' => ['required', Rule::enum(ItemType::class)],
                'stock_units.*.serial_number' => ['required', 'string', 'max:100', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/', 'distinct:strict', Rule::unique('stock_units', 'serial_number')],
                'stock_units.*.rto_serial_number' => ['nullable', 'required_if:stock_units.*.item_type,fuel', 'prohibited_unless:stock_units.*.item_type,fuel', 'string', 'max:100', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/', 'distinct:strict', Rule::unique('stock_units', 'rto_serial_number')],
            ])->validate();
            $units = collect();
            foreach ($rows as $row) {
                try {
                    $units->push(StockUnit::query()->create($row + [
                        'item_id' => $entry->item_id, 'source_record_id' => $entry->id, 'status' => 'in_stock', 'holder_party_id' => Party::query()->where('user_id', $entry->created_by)->value('business_record_id'),
                        'purchase_gst_paise' => $item->purchase_gst_paise, 'purchase_cash_paise' => $item->purchase_cash_paise,
                        'cost_paise' => $item->purchase_total_paise, 'received_on' => $entry->record_date,
                    ]));
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages([$entry->module === 'opening-stock' ? 'opening_units' : 'stock_units' => 'A serial or RTO serial was just registered by another request. Check the serials and try again.']);
                }
            }
        } else {
            Validator::make(['stock_unit_ids' => $unitIds], [
                'stock_unit_ids' => ['required', 'array', 'size:'.$entry->quantity, 'max:500'],
                'stock_unit_ids.*' => ['required', 'integer', 'distinct'],
            ])->validate();
            $units = StockUnit::query()->heldBy($entry->creator)->where('item_id', $entry->item_id)->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get();
            if ($units->count() !== $entry->quantity || $units->contains(fn (StockUnit $unit): bool => $unit->status !== ($direction > 0 ? 'out' : 'in_stock') || $unit->activationClaim()->lockForUpdate()->first() !== null)) {
                throw ValidationException::withMessages(['stock_unit_ids' => 'Select the exact number of eligible serials belonging to this item. A serial cannot be issued twice.']);
            }
            foreach ($units as $unit) {
                $lastMovement = $unit->movements()->with('record')->latest('id')->first();
                if ($lastMovement && $entry->record_date->lt($lastMovement->movement_date)) {
                    throw ValidationException::withMessages(['record_date' => 'A movement cannot be dated before this serial’s last stock movement.']);
                }
                if ($direction > 0 && $lastMovement?->record?->module !== 'sales-invoice') {
                    throw ValidationException::withMessages(['stock_unit_ids' => 'Only a serial whose last movement was a sale can be received as a sales return.']);
                }
                $unit->update(['status' => $direction > 0 ? 'in_stock' : 'out']);
            }
        }
        foreach ($units as $unit) {
            StockMovement::query()->create([
                'business_record_id' => $entry->id, 'stock_unit_id' => $unit->id, 'holder_party_id' => $unit->holder_party_id,
                'direction' => $direction, 'cost_paise' => $unit->cost_paise, 'movement_date' => $entry->record_date,
            ]);
        }
    }
}
