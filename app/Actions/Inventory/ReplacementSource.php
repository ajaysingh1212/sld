<?php

namespace App\Actions\Inventory;

use App\Models\Activation;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Replacement;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReplacementSource
{
    /** @return array{invoice:Invoice,activation:?Activation,previous:?Replacement,details:array<string,mixed>} */
    public function resolve(User $actor, StockUnit $unit, bool $lock = false): array
    {
        $movement = $unit->movements()->where('direction', 1)->latest('id')->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        $receiptId = $movement->id;
        while ($returned = DB::table('sales_return_units')->where('inbound_movement_id', $receiptId)->when($lock, fn ($q) => $q->lockForUpdate())->first()) {
            if ($returned->restored_movement_id >= $receiptId) {
                abort(404);
            }
            $receiptId = (int) $returned->restored_movement_id;
        }
        $previous = Replacement::query()->where('new_stock_unit_id', $unit->id)->where('new_received_movement_id', $receiptId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $allocation = DB::table('invoice_stock_allocations')->where('stock_unit_id', $unit->id)->where('received_movement_id', $receiptId)->where('active', true)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $invoiceId = $previous->invoice_id ?? $allocation?->invoice_id;
        if ($invoiceId === null) {
            $issued = StockMovement::query()->where('stock_unit_id', $unit->id)->where('id', '<', $receiptId)->where('direction', -1)->latest('id')->first();
            $invoiceId = $issued ? InvoiceLine::query()->where('business_record_id', $issued->business_record_id)->value('invoice_id') : null;
        }
        $invoice = Invoice::query()->visibleTo($actor)->where('kind', 'sale')->where('party_id', $unit->holder_party_id)
            ->with(['party.partyProfile.user.role', 'creator'])->whereKey($invoiceId)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        if (! in_array($unit->status, ['in_stock', 'activated'], true) || Replacement::query()->where('old_stock_unit_id', $unit->id)->exists()) {
            throw ValidationException::withMessages(['old_stock_unit_id' => 'This serial is not with a customer party or has already been received for replacement.']);
        }

        $claims = $unit->activationClaim();
        $activation = ($lock ? $claims->lockForUpdate() : $claims)->first();
        if ($activation && ($activation->status !== 'active' || $activation->party_id !== $unit->holder_party_id || $unit->status !== 'activated')) {
            throw ValidationException::withMessages(['old_stock_unit_id' => 'Resolve the pending activation or changed ownership before replacing this serial.']);
        }
        if ($unit->status === 'activated' && $activation === null) {
            throw ValidationException::withMessages(['old_stock_unit_id' => 'The active device has incomplete activation history.']);
        }
        $unit->loadMissing('item.itemProfile');
        $profile = $invoice->party->partyProfile;
        $saleAmount = $previous->sale_amount_paise ?? ($allocation ? (int) $allocation->buyer_gst_paise + (int) $allocation->buyer_cash_paise : $unit->cost_paise);
        $details = [
            'unit' => $this->device($unit), 'sale' => ['invoice_id' => $invoice->id, 'number' => $invoice->number,
                'date' => $invoice->invoice_date->toDateString(), 'amount_paise' => $saleAmount, 'seller' => $invoice->creator->name],
            'party' => ['id' => $invoice->party_id, 'name' => $invoice->party->name, 'role' => $profile?->user?->role->name ?? 'Buyer',
                'phone' => $profile?->phone, 'email' => $profile?->contact_email,
                'address' => trim(implode(', ', array_filter([$profile?->address_line_1, $profile?->city, $profile?->district, $profile?->state, $profile?->pincode])))],
            'activation' => $activation ? Arr::only($activation->toArray(), ['id', 'number', 'status', 'customer_name', 'customer_phone',
                'vehicle_registration', 'state', 'district', 'city', 'full_address', 'pincode']) + [
                    'activation_date' => $activation->activation_date->toDateString(), 'expires_on' => $activation->expires_on->toDateString(), 'validity' => $activation->validity(),
                ] : ($previous?->activation_snapshot ? $previous->activation_snapshot + ['history_only' => true] : null),
            'previous_replacement' => $previous?->number,
        ];
        $details['fingerprint'] = hash('sha256', json_encode([$unit->id, $unit->status, $unit->holder_party_id,
            $unit->movements()->latest('id')->when($lock, fn ($q) => $q->lockForUpdate())->value('id'), $invoice->id, $invoice->revision, $activation?->id, $activation?->revision, $previous?->id], JSON_THROW_ON_ERROR));

        return ['invoice' => $invoice, 'activation' => $activation, 'previous' => $previous, 'details' => $details];
    }

    /** @return array<string, mixed> */
    public function device(StockUnit $unit): array
    {
        $unit->loadMissing('item.itemProfile');

        return ['id' => $unit->id, 'name' => $unit->item->name, 'code' => $unit->item->itemProfile?->code,
            'brand' => $unit->item->itemProfile?->brand, 'model' => $unit->item->itemProfile?->model_number,
            'item_type' => $unit->item_type->value, 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number,
            'gst_paise' => $unit->purchase_gst_paise, 'cash_paise' => $unit->purchase_cash_paise, 'cost_paise' => $unit->cost_paise];
    }
}
