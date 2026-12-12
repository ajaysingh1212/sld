<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostInvoice
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, string $module, array $data, ?User $owner = null, ?int $sourceDocumentId = null): Invoice
    {
        $owner ??= $actor;

        return DB::transaction(function () use ($actor, $owner, $module, $data, $sourceDocumentId): Invoice {
            $existing = Invoice::query()->where('submission_token', $data['submission_token'])->first();
            if ($existing) {
                abort_unless($existing->created_by === $owner->id && $existing->kind === ($module === 'sales-invoice' ? 'sale' : 'purchase'), 403);

                if ($sourceDocumentId !== null && $existing->source_document_id !== $sourceDocumentId) {
                    throw ValidationException::withMessages(['document' => 'This token already belongs to another invoice.']);
                }

                return $existing;
            }
            $party = BusinessRecord::query()->visibleTo($owner)->where('module', 'parties')->whereKey($data['party_id'])->lockForUpdate()->firstOrFail();
            $retried = Invoice::query()->where('submission_token', $data['submission_token'])->first();
            if ($retried) {
                abort_unless($retried->created_by === $owner->id, 403);

                if ($sourceDocumentId !== null && $retried->source_document_id !== $sourceDocumentId) {
                    throw ValidationException::withMessages(['document' => 'This token already belongs to another invoice.']);
                }

                return $retried;
            }
            $profile = Party::query()->where('business_record_id', $party->id)->sole();
            $selfParty = Party::query()->where('user_id', $owner->id)->first();
            if ($selfParty?->business_record_id === $party->id) {
                throw ValidationException::withMessages(['party_id' => 'Choose another party for this invoice.']);
            }
            $kind = $module === 'sales-invoice' ? 'sale' : 'purchase';
            $itemIds = array_unique(array_column($data['lines'], 'item_id'));
            sort($itemIds);
            $items = BusinessRecord::query()->inventoryItemsFor($owner)->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->with('itemProfile')->get()->keyBy('id');
            if ($items->count() !== count($itemIds)) {
                throw ValidationException::withMessages(['lines' => 'Select accessible catalog items.']);
            }
            foreach (['cost_center_id' => 'cost-centers', 'sub_cost_center_id' => 'sub-cost-centers'] as $key => $area) {
                if (! empty($data[$key])) {
                    abort_unless(BusinessRecord::query()->visibleTo($owner)->where('module', $area)->whereKey($data[$key])->exists(), 403);
                }
            }
            foreach ($data['lines'] as $index => $line) {
                if (($line['discount_mode'] === 'percent') && (float) $line['discount_value'] > 100) {
                    throw ValidationException::withMessages(['lines.'.$index.'.discount_value' => 'Percentage discount cannot exceed 100.']);
                }
            }
            $calculated = app(InvoiceTotals::class)->calculate($data['lines'], InvoiceTotals::paise($data['overall_discount'] ?? 0));
            $invoice = Invoice::query()->create(Arr::only($data, ['submission_token', 'invoice_date', 'due_date', 'payment_terms', 'supplier_bill_number', 'payment_type', 'cost_center_id', 'sub_cost_center_id', 'docket', 'reference', 'e_bill', 'notes']) + Arr::except($calculated, ['lines']) + [
                'number' => ($kind === 'sale' ? 'SI-' : 'PI-').strtoupper(Str::random(12)), 'kind' => $kind, 'party_id' => $party->id,
                'source_document_id' => $sourceDocumentId, 'created_by' => $owner->id, 'user_group_id' => $party->user_group_id, 'company_snapshot' => $owner->company_profile,
            ]);
            $seen = [];
            $seenRto = [];
            $seenIds = [];
            foreach ($data['lines'] as $index => $line) {
                $item = $items[$line['item_id']];
                $amounts = $calculated['lines'][$index];
                $quantity = (int) $line['quantity'];
                $record = BusinessRecord::query()->create(['module' => $module, 'name' => $invoice->number.' · '.$item->name, 'reference' => $invoice->number, 'record_date' => $data['invoice_date'], 'status' => 'posted', 'created_by' => $owner->id, 'updated_by' => $actor->id, 'user_group_id' => $invoice->user_group_id,
                    'party_id' => $party->id, 'item_id' => $item->id, 'quantity' => $quantity, 'rate_paise' => intdiv($amounts['total_paise'], $quantity), 'tax_basis_points' => $amounts['tax_basis_points'], 'total_paise' => $amounts['total_paise']]);
                $invoiceLine = $invoice->lines()->create(Arr::only($amounts, ['discount_paise', 'taxable_paise', 'tax_paise', 'cash_paise', 'total_paise', 'tax_basis_points']) + [
                    'business_record_id' => $record->id, 'item_id' => $item->id, 'item_name' => $item->name, 'item_type' => $line['item_type'], 'quantity' => $quantity, 'description' => $line['description'] ?? null, 'unit' => $line['unit'] ?? 'pcs',
                    'gst_unit_paise' => InvoiceTotals::paise($line['gst_price']), 'cash_unit_paise' => InvoiceTotals::paise($line['cash_price']), 'discount_mode' => $line['discount_mode'], 'discount_value' => $line['discount_value'],
                ]);
                $gstAmount = $amounts['taxable_paise'] + $amounts['tax_paise'];
                if ($kind === 'purchase') {
                    $this->purchaseUnits($record, $line, $amounts, $index, $selfParty?->business_record_id);
                } else {
                    $ids = $line['stock_unit_ids'] ?? [];
                    $units = StockUnit::query()->heldBy($owner)->where('item_id', $item->id)->where('item_type', $line['item_type'])->available()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                    if (count($ids) !== $quantity || $units->count() !== $quantity) {
                        throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'Select the exact number of available serials for this item and type.']);
                    }
                    $receipt = BusinessRecord::query()->create(['module' => 'stock-transfer-in', 'name' => 'Received · '.$invoice->number.' · '.$item->name, 'reference' => $invoice->number, 'record_date' => $data['invoice_date'], 'status' => 'posted', 'created_by' => $profile->user_id ?? $owner->id, 'updated_by' => $actor->id, 'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => $quantity, 'rate_paise' => intdiv($amounts['total_paise'], $quantity), 'total_paise' => $amounts['total_paise']]);
                    foreach ($units as $position => $unit) {
                        if ($unit->activationClaim()->lockForUpdate()->first() !== null || isset($seenIds[$unit->id]) || $unit->movements()->whereDate('movement_date', '>', $data['invoice_date'])->exists()) {
                            throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'A serial cannot be repeated or sold before its latest movement.']);
                        }
                        $seenIds[$unit->id] = true;

                        $gst = $this->portion($gstAmount, $quantity, $position);
                        $cash = $this->portion($amounts['cash_paise'], $quantity, $position);
                        app(SaleStock::class)->transfer($invoice, $invoiceLine, $receipt, $unit, $gst, $cash);
                    }
                }
            }
            if ($data['payment_type'] === 'cash' && $invoice->total_paise > 0) {
                abort_unless($actor->hasModulePermission($kind === 'purchase' ? 'payout' : 'payment-in', 'create'), 403);
                app(PostInvoicePayment::class)->execute($actor, $kind === 'purchase' ? 'payout' : 'payment-in', ['invoice_id' => $invoice->id, 'party_id' => $party->id, 'bank_account_id' => $data['bank_account_id'] ?? 0,
                    'submission_token' => (string) Str::uuid(), 'payment_date' => $data['invoice_date'], 'amount' => $invoice->total_paise / 100, 'reference' => 'Paid on invoice creation']);
            }
            Activity::record($actor, 'Invoice posted', $invoice, null, ['invoice_id' => $invoice->id, 'number' => $invoice->number, 'total_paise' => $invoice->total_paise]);

            return $invoice->fresh();
        }, 3);
    }

    /** @param array<string, mixed> $line
     * @param array<string, int> $amounts */
    public function purchaseUnits(BusinessRecord $record, array $line, array $amounts, int $index, ?int $holder): void
    {
        $quantity = (int) $line['quantity'];
        $gstAmount = $amounts['taxable_paise'] + $amounts['tax_paise'];
        $serials = $line['serials'] ?? [];
        if (count($serials) !== $quantity) {
            throw ValidationException::withMessages(['lines.'.$index.'.serials' => 'Enter one serial row for each purchased unit.']);
        }
        foreach ($serials as $position => $serial) {
            $number = strtoupper(trim($serial['serial_number']));
            $rto = empty($serial['rto_serial_number']) ? null : strtoupper(trim($serial['rto_serial_number']));
            if (StockUnit::query()->where('serial_number', $number)->exists()) {
                throw ValidationException::withMessages(['lines.'.$index.'.serials' => 'Duplicate device serial: '.$number]);
            }
            if (($line['item_type'] === 'fuel' && ! $rto) || ($line['item_type'] !== 'fuel' && $rto)) {
                throw ValidationException::withMessages(['lines.'.$index.'.serials' => 'Fuel requires an RTO serial; Electric and CNG use only a device serial.']);
            }
            if ($rto && (StockUnit::query()->where('rto_serial_number', $rto)->exists())) {
                throw ValidationException::withMessages(['lines.'.$index.'.serials' => 'Duplicate RTO serial: '.$rto]);
            }
            $gst = $this->portion($gstAmount, $quantity, $position);
            $cash = $this->portion($amounts['cash_paise'], $quantity, $position);
            try {
                $unit = StockUnit::query()->create(['item_id' => $record->item_id, 'source_record_id' => $record->id, 'item_type' => $line['item_type'], 'serial_number' => $number, 'rto_serial_number' => $rto,
                    'holder_party_id' => $holder, 'status' => 'in_stock', 'purchase_gst_paise' => $gst, 'purchase_cash_paise' => $cash, 'cost_paise' => $gst + $cash, 'received_on' => $record->record_date]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['lines.'.$index.'.serials' => 'A serial was just registered by another request. Reload and check its availability.']);
            }
            $this->movement($record, $unit, 1, $unit->holder_party_id, $unit->cost_paise);
        }
    }

    private function portion(int $amount, int $quantity, int $position): int
    {
        return intdiv($amount, $quantity) + ($position < $amount % $quantity ? 1 : 0);
    }

    private function movement(BusinessRecord $record, StockUnit $unit, int $direction, ?int $holder, int $cost): void
    {
        StockMovement::query()->create(['business_record_id' => $record->id, 'stock_unit_id' => $unit->id, 'holder_party_id' => $holder, 'direction' => $direction, 'cost_paise' => $cost, 'movement_date' => $record->record_date]);
    }
}
