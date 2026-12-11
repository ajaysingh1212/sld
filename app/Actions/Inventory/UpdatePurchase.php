<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdatePurchase
{
    /** @param array<string,mixed> $data */
    public function execute(User $actor, Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $data): Invoice {
            $invoice = Invoice::query()->visibleTo($actor)->where('kind', 'purchase')->lockForUpdate()->findOrFail($invoice->id);
            if ((int) ($data['revision'] ?? 0) !== $invoice->revision) {
                throw ValidationException::withMessages(['revision' => 'This invoice changed. Reload before editing.']);
            }
            if ($invoice->party_id !== (int) $data['party_id'] || $invoice->invoice_date->format('Y-m-d') !== $data['invoice_date']) {
                throw ValidationException::withMessages(['party_id' => 'Posted invoices retain their original party and date.']);
            }
            $before = $invoice->load('lines')->toArray();
            $ids = array_unique(array_column($data['lines'], 'item_id'));
            sort($ids);
            $items = BusinessRecord::query()->inventoryItemsFor($actor)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== count($ids)) {
                throw ValidationException::withMessages(['lines' => 'Choose accessible catalog items.']);
            }
            foreach (['cost_center_id' => 'cost-centers', 'sub_cost_center_id' => 'sub-cost-centers'] as $key => $area) {
                if (! empty($data[$key])) {
                    abort_unless(BusinessRecord::query()->visibleTo($actor)->where('module', $area)->whereKey($data[$key])->exists(), 403);
                }
            }
            foreach ($data['lines'] as $line) {
                if ($line['discount_mode'] === 'percent' && $line['discount_value'] > 100) {
                    throw ValidationException::withMessages(['lines' => 'Discount cannot exceed 100%.']);
                }
            }
            $totals = app(InvoiceTotals::class)->calculate($data['lines'], InvoiceTotals::paise($data['overall_discount'] ?? 0));
            if ($totals['total_paise'] < $invoice->paid_paise) {
                throw ValidationException::withMessages(['lines' => 'The revised total cannot be below payments already allocated.']);
            }
            $existing = $invoice->lines()->lockForUpdate()->get()->keyBy('id');
            $kept = [];
            $holder = Party::query()->where('user_id', $invoice->created_by)->value('business_record_id');
            foreach ($data['lines'] as $index => $input) {
                $line = empty($input['id']) ? null : $existing->get((int) $input['id']);
                if (! empty($input['id']) && (! $line || in_array($line->id, $kept, true))) {
                    throw ValidationException::withMessages(['lines' => 'Invalid or repeated invoice line.']);
                }
                if ($line && ($line->item_id !== (int) $input['item_id'] || $line->item_type !== $input['item_type'])) {
                    throw ValidationException::withMessages(['lines' => 'Keep existing item/type unchanged. Remove an unused line and add a new one instead.']);
                }
                $amounts = $totals['lines'][$index];
                $quantity = (int) $input['quantity'];
                if ($line && StockUnit::query()->where('source_record_id', $line->business_record_id)->where('status', 'returned')->exists() && ($quantity !== $line->quantity || $amounts['total_paise'] !== $line->total_paise || InvoiceTotals::paise($input['gst_price']) !== $line->gst_unit_paise || InvoiceTotals::paise($input['cash_price']) !== $line->cash_unit_paise || $amounts['tax_basis_points'] !== $line->tax_basis_points)) {
                    throw ValidationException::withMessages(['lines' => 'Returned lines retain their credited quantity and pricing. Add a new line for additional units.']);
                }
                $oldUnitIds = $line ? StockUnit::query()->where('source_record_id', $line->business_record_id)->pluck('id')->all() : [];
                if (! $line) {
                    $record = BusinessRecord::query()->create(['module' => 'purchase', 'name' => $invoice->number.' ? '.$items[$input['item_id']]->name, 'reference' => $invoice->number, 'record_date' => $invoice->invoice_date, 'status' => 'posted', 'created_by' => $invoice->created_by, 'updated_by' => $actor->id, 'user_group_id' => $invoice->user_group_id, 'party_id' => $invoice->party_id, 'item_id' => $input['item_id'], 'quantity' => $quantity, 'total_paise' => $amounts['total_paise'], 'rate_paise' => intdiv($amounts['total_paise'], $quantity)]);
                    app(PostInvoice::class)->purchaseUnits($record, $input, $amounts, $index, $holder);
                    $line = $invoice->lines()->create(['business_record_id' => $record->id, 'item_id' => $input['item_id'], 'item_name' => $items[$input['item_id']]->name, 'item_type' => $input['item_type'], 'quantity' => $quantity, 'gst_unit_paise' => 0, 'cash_unit_paise' => 0] + $amounts);
                } else {
                    $record = $line->record;
                    $units = StockUnit::query()->where('source_record_id', $record->id)->where('status', '!=', 'void')->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($unit) => strtoupper($unit->serial_number));
                    $serials = $input['serials'] ?? [];
                    if (count($serials) !== $quantity) {
                        throw ValidationException::withMessages(['lines.'.$index.'.serials' => 'Provide one serial row per revised quantity.']);
                    }
                    $seen = [];
                    $new = [];
                    foreach ($serials as $serial) {
                        $number = strtoupper(trim($serial['serial_number']));
                        if (isset($seen[$number])) {
                            throw ValidationException::withMessages(['lines' => 'Duplicate serial in revised line.']);
                        }
                        $seen[$number] = true;
                        $unit = $units->get($number);
                        if (! $unit) {
                            $new[] = $serial;

                            continue;
                        }
                        $rto = empty($serial['rto_serial_number']) ? null : strtoupper(trim($serial['rto_serial_number']));
                        if ($rto !== $unit->rto_serial_number) {
                            throw ValidationException::withMessages(['lines' => 'Existing serial identities cannot be changed.']);
                        }
                    }
                    foreach ($units as $number => $unit) {
                        if (! isset($seen[$number])) {
                            $this->removeUnit($actor, $record, $unit, $holder);
                        }
                    }
                    if (count($new)) {
                        $newAmount = ['taxable_paise' => 0, 'tax_paise' => 0, 'cash_paise' => 0];
                        app(PostInvoice::class)->purchaseUnits($record, array_replace($input, ['quantity' => count($new), 'serials' => $new]), $newAmount, $index, $holder);
                    }
                }
                $kept[] = $line->id;
                $line->update(Arr::only($amounts, ['taxable_paise', 'tax_paise', 'cash_paise', 'discount_paise', 'total_paise', 'tax_basis_points']) + ['quantity' => $quantity, 'description' => $input['description'] ?? null, 'unit' => $input['unit'] ?? 'pcs', 'gst_unit_paise' => InvoiceTotals::paise($input['gst_price']), 'cash_unit_paise' => InvoiceTotals::paise($input['cash_price']), 'discount_mode' => $input['discount_mode'], 'discount_value' => $input['discount_value']]);
                $record->update(['quantity' => $quantity, 'total_paise' => $amounts['total_paise'], 'rate_paise' => intdiv($amounts['total_paise'], $quantity), 'tax_basis_points' => $amounts['tax_basis_points'], 'updated_by' => $actor->id]);
                $all = StockUnit::query()->where('source_record_id', $record->id)->where('status', '!=', 'void')->orderBy('id')->lockForUpdate()->get();
                foreach ($all as $pos => $unit) {
                    if ($unit->status === 'in_stock' && $unit->holder_party_id === $holder) {
                        $gst = $this->portion($amounts['taxable_paise'] + $amounts['tax_paise'], $quantity, $pos);
                        $cash = $this->portion($amounts['cash_paise'], $quantity, $pos);
                        $unit->update(['purchase_gst_paise' => $gst, 'purchase_cash_paise' => $cash, 'cost_paise' => $gst + $cash]);
                        if (! in_array($unit->id, $oldUnitIds, true)) {
                            $unit->movements()->where('business_record_id', $record->id)->where('direction', 1)->update(['cost_paise' => $gst + $cash]);
                        }
                    }
                }
            }
            foreach ($existing as $line) {
                if (! in_array($line->id, $kept, true)) {
                    foreach (StockUnit::query()->where('source_record_id', $line->business_record_id)->where('status', '!=', 'void')->lockForUpdate()->get() as $unit) {
                        $this->removeUnit($actor, $line->record, $unit, $holder);
                    }
                    $line->record->update(['quantity' => 0, 'total_paise' => 0, 'status' => 'posted', 'updated_by' => $actor->id]);
                    $line->delete();
                }
            }
            $invoice->update(Arr::except($totals, ['lines']) + Arr::only($data, ['cost_center_id', 'sub_cost_center_id', 'due_date', 'payment_terms', 'supplier_bill_number', 'reference', 'docket', 'e_bill', 'notes']) + ['revision' => $invoice->revision + 1]);
            Activity::record($actor, 'Purchase invoice revised', $invoice, $before, $invoice->fresh()->load('lines')->toArray());

            return $invoice->fresh();
        }, 3);
    }

    private function portion(int $amount, int $qty, int $position): int
    {
        return intdiv($amount, $qty) + ($position < $amount % $qty ? 1 : 0);
    }

    private function removeUnit(User $actor, BusinessRecord $record, StockUnit $unit, ?int $holder): void
    {
        if ($unit->status !== 'in_stock' || $unit->activationClaim()->lockForUpdate()->first() !== null || $unit->holder_party_id !== $holder || $unit->movements()->where('direction', -1)->exists()) {
            throw ValidationException::withMessages(['lines' => 'Sold, transferred or returned serial '.$unit->serial_number.' cannot be removed.']);
        }
        $adjustment = BusinessRecord::query()->create(['module' => 'stock-adjustment-out', 'name' => 'Purchase revision - '.$record->reference, 'reference' => $record->reference, 'record_date' => today(), 'status' => 'posted', 'created_by' => $actor->id, 'updated_by' => $actor->id, 'user_group_id' => $record->user_group_id, 'party_id' => $record->party_id, 'item_id' => $record->item_id, 'quantity' => 1, 'total_paise' => 0]);
        StockMovement::query()->create(['business_record_id' => $adjustment->id, 'stock_unit_id' => $unit->id, 'direction' => -1, 'holder_party_id' => $holder, 'cost_paise' => $unit->cost_paise, 'movement_date' => today()]);
        $unit->update(['status' => 'void']);
    }
}
