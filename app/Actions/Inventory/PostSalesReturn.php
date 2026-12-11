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

class PostSalesReturn
{
    public function __construct(private SaleStock $sales, private SalesReturnStock $stock) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data): PurchaseDocument
    {
        abort_unless($actor->hasModulePermission('sales-return', 'create'), 403);

        return DB::transaction(function () use ($actor, $data): PurchaseDocument {
            $invoice = Invoice::query()->visibleTo($actor)->where('kind', 'sale')->lockForUpdate()->whereKey($data['invoice_id'])->firstOrFail();
            $previous = PurchaseDocument::query()->where('submission_token', $data['submission_token'])->first();
            if ($previous) {
                abort_unless($previous->module === 'sales-return' && $previous->invoice_id === $invoice->id
                    && (int) ($previous->data['posted_by'] ?? 0) === $actor->id, 403);

                app(PostSalesReturnCreditNote::class)->execute($actor, $previous);

                return $previous->refresh();
            }
            if ($invoice->party_id !== (int) $data['party_id']) {
                throw ValidationException::withMessages(['invoice_id' => 'Choose a sales invoice belonging to the selected party.']);
            }
            if ($invoice->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This invoice changed. Select it again to refresh available serials and credit.']);
            }
            if ($data['return_date'] < $invoice->invoice_date->toDateString()) {
                throw ValidationException::withMessages(['return_date' => 'Return date cannot be before the sales invoice date.']);
            }
            $this->sales->ensure($invoice);
            $lines = $invoice->lines()->lockForUpdate()->get()->keyBy('id');
            BusinessRecord::query()->whereIn('id', $lines->pluck('item_id'))->orderBy('id')->lockForUpdate()->get();
            $allocations = $this->sales->allocations($invoice)->keyBy('stock_unit_id');
            $ids = array_map('intval', array_merge(...array_column($data['lines'], 'stock_unit_ids')));
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['lines' => 'Select each serial only once.']);
            }
            sort($ids);
            $units = StockUnit::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $number = 'SRT-'.strtoupper(Str::random(12));
            $document = PurchaseDocument::query()->create([
                'module' => 'sales-return', 'number' => $number, 'submission_token' => $data['submission_token'],
                'created_by' => $invoice->created_by, 'user_group_id' => $invoice->user_group_id,
                'party_id' => $invoice->party_id, 'invoice_id' => $invoice->id, 'document_date' => $data['return_date'],
                'status' => 'posted', 'data' => [], 'company_snapshot' => $invoice->company_snapshot, 'total_paise' => 0,
            ]);
            $entries = [];
            $totals = ['taxable_paise' => 0, 'tax_paise' => 0, 'cash_paise' => 0, 'discount_paise' => 0, 'total_paise' => 0];
            $seen = [];
            foreach ($data['lines'] as $entry) {
                $line = $lines->get((int) $entry['line_id']);
                $selected = array_map('intval', $entry['stock_unit_ids']);
                if (! $line || isset($seen[$line->id]) || count($selected) !== (int) $entry['quantity'] || count($selected) < 1 || count($selected) > $line->quantity) {
                    throw ValidationException::withMessages(['lines' => 'Choose each invoice item once and select exactly the return quantity in serials.']);
                }
                $seen[$line->id] = true;
                $lineAllocations = $allocations->where('invoice_line_id', $line->id)->values();
                $amounts = array_fill_keys(array_keys($totals), 0);
                $serials = [];
                $out = null;
                $in = null;
                foreach ($selected as $id) {
                    $allocation = $allocations->get($id);
                    $unit = $units->get($id);
                    if (! $allocation || ! $unit || (int) $allocation->invoice_line_id !== $line->id
                        || $unit->item_id !== $line->item_id || $unit->item_type->value !== $line->item_type) {
                        throw ValidationException::withMessages(['lines' => 'Every selected serial must belong to this invoice and item.']);
                    }
                    $reason = $this->stock->unavailableReason($allocation, $unit, true);
                    if ($reason !== null) {
                        throw ValidationException::withMessages(['lines' => 'Serial '.$unit->serial_number.' cannot be returned: '.$reason.'.']);
                    }
                    if ($unit->movements()->whereDate('movement_date', '>', $data['return_date'])->exists()) {
                        throw ValidationException::withMessages(['return_date' => 'Return date cannot be before the latest selected serial movement.']);
                    }
                    $restored = $unit->movements()->where('id', '<', $allocation->issued_movement_id)->orderByDesc('id')->firstOrFail();
                    $credit = $this->stock->credit($allocation, $lineAllocations, $line->taxable_paise, $line->discount_paise);
                    if ($out === null) {
                        $common = ['name' => $number.' · '.$line->item_name, 'reference' => $number, 'record_date' => $data['return_date'],
                            'status' => 'posted', 'updated_by' => $actor->id, 'item_id' => $line->item_id, 'quantity' => count($selected),
                            'total_paise' => 0, 'rate_paise' => 0];
                        $out = BusinessRecord::query()->create($common + ['module' => 'sales-return-out', 'party_id' => $invoice->party_id,
                            'created_by' => Party::query()->where('business_record_id', $invoice->party_id)->value('user_id') ?? $invoice->created_by]);
                        $in = BusinessRecord::query()->create($common + ['module' => 'sales-return', 'party_id' => $invoice->party_id,
                            'created_by' => $invoice->created_by, 'user_group_id' => $invoice->user_group_id]);
                    }
                    $issued = StockMovement::query()->create(['business_record_id' => $out->id, 'stock_unit_id' => $id,
                        'holder_party_id' => $invoice->party_id, 'direction' => -1, 'cost_paise' => $unit->cost_paise, 'movement_date' => $data['return_date']]);
                    $received = StockMovement::query()->create(['business_record_id' => $in->id, 'stock_unit_id' => $id,
                        'holder_party_id' => $allocation->seller_party_id, 'direction' => 1, 'cost_paise' => $allocation->previous_cost_paise, 'movement_date' => $data['return_date']]);
                    DB::table('sales_return_units')->insert($credit + [
                        'purchase_document_id' => $document->id, 'allocation_id' => $allocation->id, 'stock_unit_id' => $id,
                        'outbound_movement_id' => $issued->id, 'inbound_movement_id' => $received->id, 'restored_movement_id' => $restored->id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $unit->update(['holder_party_id' => $allocation->seller_party_id, 'purchase_gst_paise' => $allocation->previous_gst_paise,
                        'purchase_cash_paise' => $allocation->previous_cash_paise, 'cost_paise' => $allocation->previous_cost_paise,
                        'received_on' => $data['return_date']]);
                    foreach ($credit as $key => $value) {
                        $amounts[$key] += $value;
                    }
                    $serials[] = ['serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number];
                }
                $in->update(['total_paise' => $amounts['total_paise'], 'rate_paise' => intdiv($amounts['total_paise'], count($selected)), 'tax_basis_points' => $line->tax_basis_points]);
                $outCost = (int) $out->stockMovements()->sum('cost_paise');
                $out->update(['total_paise' => $outCost, 'rate_paise' => intdiv($outCost, count($selected))]);
                $entries[] = $amounts + ['line_id' => $line->id, 'item_id' => $line->item_id, 'item_name' => $line->item_name,
                    'item_type' => $line->item_type, 'sold_quantity' => $line->quantity, 'quantity' => count($selected),
                    'unit' => $line->unit, 'tax_basis_points' => $line->tax_basis_points, 'serials' => $serials, 'stock_unit_ids' => $selected];
                foreach ($amounts as $key => $value) {
                    $totals[$key] += $value;
                }
            }
            $document->update(['total_paise' => $totals['total_paise'], 'data' => $totals + ['lines' => $entries,
                'notes' => $data['notes'] ?? null, 'reference' => $data['reference'] ?? null,
                'posted_by' => $actor->id, 'posted_by_name' => $actor->name]]);
            app(PostSalesReturnCreditNote::class)->execute($actor, $document);
            $document->refresh();
            $invoice->increment('returned_paise', $totals['total_paise']);
            $invoice->increment('revision');
            Activity::record($actor, 'Sales return posted', $document, null, ['invoice_id' => $invoice->id, 'credit_paise' => $totals['total_paise'], 'lines' => $entries]);

            return $document;
        }, 3);
    }
}
