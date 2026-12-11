<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateSale
{
    public function __construct(private SaleStock $stock) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $data): Invoice {
            $invoice = Invoice::query()->visibleTo($actor)->where('kind', 'sale')->lockForUpdate()->findOrFail($invoice->id);
            if ((int) ($data['revision'] ?? 0) !== $invoice->revision) {
                throw ValidationException::withMessages(['revision' => 'This invoice changed. Reload before editing.']);
            }
            if ($invoice->party_id !== (int) $data['party_id'] || $invoice->invoice_date->toDateString() !== $data['invoice_date']) {
                throw ValidationException::withMessages(['party_id' => 'Posted invoices retain their original party and date.']);
            }
            $this->stock->ensure($invoice);
            $allocations = $this->stock->allocations($invoice)->keyBy('stock_unit_id');
            $before = $invoice->load('lines')->toArray() + ['serial_ids' => $allocations->keys()->all()];
            $seller = $invoice->creator;
            $existing = $invoice->lines()->lockForUpdate()->get()->keyBy('id');
            $itemIds = array_unique(array_column($data['lines'], 'item_id'));
            sort($itemIds);
            $items = BusinessRecord::query()->where('module', 'items')->whereIn('id', $itemIds)
                ->where(fn ($query) => $query->inventoryItemsFor($seller)->orWhereIn('id', $existing->pluck('item_id')))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== count($itemIds)) {
                throw ValidationException::withMessages(['lines' => 'Choose items from the original seller inventory.']);
            }
            foreach (['cost_center_id' => 'cost-centers', 'sub_cost_center_id' => 'sub-cost-centers'] as $key => $area) {
                if (! empty($data[$key])) {
                    abort_unless(BusinessRecord::query()->visibleTo($actor)->where('module', $area)->whereKey($data[$key])->exists(), 403);
                }
            }
            $selected = [];
            $lineIds = [];
            foreach ($data['lines'] as $index => $input) {
                $ids = array_map('intval', $input['stock_unit_ids'] ?? []);
                if (count($ids) !== (int) $input['quantity'] || count(array_unique($ids)) !== count($ids) || array_intersect($selected, $ids)) {
                    throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'Select exactly one unique available serial per unit.']);
                }
                if ($input['discount_mode'] === 'percent' && (float) $input['discount_value'] > 100) {
                    throw ValidationException::withMessages(['lines' => 'Discount cannot exceed 100%.']);
                }
                $line = empty($input['id']) ? null : $existing->get((int) $input['id']);
                if (! empty($input['id']) && (! $line || in_array($line->id, $lineIds, true))) {
                    throw ValidationException::withMessages(['lines' => 'Invalid or repeated invoice line.']);
                }
                if ($line && ($line->item_id !== (int) $input['item_id'] || $line->item_type !== $input['item_type'])) {
                    throw ValidationException::withMessages(['lines' => 'Keep the existing item and type. Add a new line for a different item.']);
                }
                foreach ($ids as $id) {
                    if ($allocations->has($id) && $allocations[$id]->invoice_line_id !== $line?->id) {
                        throw ValidationException::withMessages(['lines' => 'Keep an existing serial on its original invoice line.']);
                    }
                }
                if ($line) {
                    $lineIds[] = $line->id;
                }
                $selected = array_merge($selected, $ids);
            }
            $totals = app(InvoiceTotals::class)->calculate($data['lines'], InvoiceTotals::paise($data['overall_discount'] ?? 0));
            if ($totals['total_paise'] < min($invoice->total_paise, $invoice->paid_paise + $invoice->returned_paise)) {
                throw ValidationException::withMessages(['lines' => 'The revised total cannot be below payments or credits already allocated.']);
            }
            $returnedLines = DB::table('sales_return_units')->join('invoice_stock_allocations', 'invoice_stock_allocations.id', '=', 'sales_return_units.allocation_id')
                ->where('invoice_stock_allocations.invoice_id', $invoice->id)->distinct()->pluck('invoice_stock_allocations.invoice_line_id')->all();
            foreach ($returnedLines as $returnedLineId) {
                $index = array_search((int) $returnedLineId, array_map(fn ($input) => (int) ($input['id'] ?? 0), $data['lines']), true);
                if ($index === false) {
                    throw ValidationException::withMessages(['lines' => 'An item with posted sales returns must remain on its original invoice.']);
                }
                $input = $data['lines'][$index];
                $original = $existing[$returnedLineId];
                $originalIds = $allocations->where('invoice_line_id', $returnedLineId)->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
                $inputIds = array_map('intval', $input['stock_unit_ids']);
                sort($inputIds);
                $unchanged = (int) $input['quantity'] === $original->quantity
                    && InvoiceTotals::paise($input['gst_price']) === $original->gst_unit_paise
                    && InvoiceTotals::paise($input['cash_price']) === $original->cash_unit_paise
                    && $input['discount_mode'] === $original->discount_mode
                    && (float) $input['discount_value'] === (float) $original->discount_value
                    && $originalIds === $inputIds;
                foreach (['discount_paise', 'taxable_paise', 'tax_paise', 'cash_paise', 'total_paise', 'tax_basis_points'] as $field) {
                    $unchanged = $unchanged && ($totals['lines'][$index][$field] ?? null) === $original->$field;
                }
                if (! $unchanged) {
                    throw ValidationException::withMessages(['lines' => 'Quantity, serials and prices of items with posted sales returns cannot be changed. Their return credit is retained separately.']);
                }
            }
            $unitIds = array_unique(array_merge($selected, $allocations->keys()->all()));
            sort($unitIds);
            $units = StockUnit::query()->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $available = StockUnit::query()->heldBy($seller)->available()->whereIn('id', $selected)->pluck('id')->all();
            foreach ($allocations as $id => $allocation) {
                if (! in_array($id, $selected, true)) {
                    $this->stock->restore($invoice, $allocation, $units[$id], $actor);
                }
            }
            foreach ($data['lines'] as $index => $input) {
                $line = empty($input['id']) ? null : $existing->get((int) $input['id']);
                $amounts = $totals['lines'][$index];
                $quantity = (int) $input['quantity'];
                $values = Arr::only($amounts, ['discount_paise', 'taxable_paise', 'tax_paise', 'cash_paise', 'total_paise', 'tax_basis_points']) + [
                    'item_id' => (int) $input['item_id'], 'item_name' => $items[$input['item_id']]->name, 'item_type' => $input['item_type'],
                    'quantity' => $quantity, 'description' => $input['description'] ?? null, 'unit' => $input['unit'] ?? 'pcs',
                    'gst_unit_paise' => InvoiceTotals::paise($input['gst_price']), 'cash_unit_paise' => InvoiceTotals::paise($input['cash_price']),
                    'discount_mode' => $input['discount_mode'], 'discount_value' => $input['discount_value'],
                ];
                $recordValues = ['quantity' => $quantity, 'rate_paise' => intdiv($amounts['total_paise'], $quantity),
                    'total_paise' => $amounts['total_paise'], 'tax_basis_points' => $amounts['tax_basis_points'], 'updated_by' => $actor->id];
                if ($line) {
                    $line->record->update($recordValues);
                    $line->update($values);
                } else {
                    $record = BusinessRecord::query()->create($recordValues + [
                        'module' => 'sales-invoice', 'name' => $invoice->number.' · '.$values['item_name'], 'reference' => $invoice->number,
                        'record_date' => $invoice->invoice_date, 'status' => 'posted', 'created_by' => $seller->id,
                        'user_group_id' => $invoice->user_group_id, 'party_id' => $invoice->party_id, 'item_id' => $input['item_id'],
                    ]);
                    $line = $invoice->lines()->create($values + ['business_record_id' => $record->id]);
                }
                $receipt = null;
                $ids = array_map('intval', $input['stock_unit_ids']);
                sort($ids);
                foreach ($ids as $position => $id) {
                    $unit = $units->get($id);
                    if (! $unit || $unit->item_id !== (int) $input['item_id'] || $unit->item_type->value !== $input['item_type']) {
                        throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'Choose serials for the selected item and type.']);
                    }
                    $gst = $this->stock->portion($amounts['taxable_paise'] + $amounts['tax_paise'], $quantity, $position);
                    $cash = $this->stock->portion($amounts['cash_paise'], $quantity, $position);
                    if ($allocations->has($id)) {
                        $this->stock->reprice($allocations[$id], $unit, $gst, $cash);
                    } else {
                        if ($unit->activationClaim()->lockForUpdate()->first() !== null || ! in_array($id, $available, true) || $unit->movements()->whereDate('movement_date', '>', today())->exists()) {
                            throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'A selected serial is unavailable in the original seller stock or has a future stock movement.']);
                        }
                        $receipt ??= $this->stock->receipt($invoice, $line, $actor);
                        $receipt->update(['record_date' => today()]);
                        $this->stock->transfer($invoice, $line, $receipt, $unit, $gst, $cash, true);
                    }
                }
                if ($receipt) {
                    $count = $receipt->stockMovements()->count();
                    $value = (int) $receipt->stockMovements()->sum('cost_paise');
                    $receipt->update(['quantity' => $count, 'total_paise' => $value, 'rate_paise' => intdiv($value, max(1, $count))]);
                }
                $lineIds[] = $line->id;
            }
            foreach ($existing as $line) {
                if (! in_array($line->id, $lineIds, true)) {
                    $line->record->update(['quantity' => 0, 'total_paise' => 0, 'rate_paise' => 0, 'updated_by' => $actor->id]);
                    $line->update(['quantity' => 0, 'total_paise' => 0, 'taxable_paise' => 0, 'tax_paise' => 0, 'cash_paise' => 0, 'discount_paise' => 0]);
                }
            }
            $invoice->update(Arr::except($totals, ['lines']) + Arr::only($data, ['due_date', 'payment_terms', 'supplier_bill_number', 'cost_center_id', 'sub_cost_center_id', 'docket', 'reference', 'e_bill', 'notes']) + ['revision' => $invoice->revision + 1]);
            $after = $invoice->fresh('lines')->toArray() + ['serial_ids' => $selected];
            Activity::record($actor, 'Sales invoice revised', $invoice, $before, $after);

            return $invoice->fresh();
        }, 3);
    }
}
