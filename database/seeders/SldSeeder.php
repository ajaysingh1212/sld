<?php

namespace Database\Seeders;

use App\Actions\Inventory\InvoiceTotals;
use App\Actions\Inventory\PostInvoice;
use App\Actions\Inventory\PostInvoicePayment;
use App\Models\Activity;
use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\PurchaseDocument;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\Seeder;

abstract class SldSeeder extends Seeder
{
    public const PASSWORD = 'Sld@Demo123!';

    public const GROUP = 'SLD Bihar Distribution Network';

    protected function actor(string $role = 'super-admin'): User
    {
        return User::query()->where('email', $role.'@sld.test')->sole();
    }

    protected function group(): UserGroup
    {
        return UserGroup::query()->where('name', self::GROUP)->sole();
    }

    protected function date(int $daysAgo = 0): string
    {
        return today()->subDays($daysAgo)->toDateString();
    }

    protected function token(string $key): string
    {
        $hash = hash('sha256', 'sld-fresh-seed/'.$key);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-8'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }

    /** @param array<string, mixed> $attributes */
    protected function record(string $module, string $reference, string $name, array $attributes = [], ?User $creator = null): BusinessRecord
    {
        $creator ??= $this->actor();
        $record = BusinessRecord::withTrashed()->firstOrCreate(['module' => $module, 'reference' => $reference], array_replace([
            'name' => $name, 'record_date' => $this->date(7), 'status' => 'posted',
            'created_by' => $creator->id, 'updated_by' => $creator->id, 'user_group_id' => $this->group()->id,
            'quantity' => 1, 'rate_paise' => 0, 'total_paise' => 0, 'notes' => 'Fresh SLD sample data.',
        ], $attributes));
        if ($record->wasRecentlyCreated) {
            Activity::record($creator, 'Seeded record', $record, null, $record->toArray());
        }

        return $record;
    }

    protected function party(string $reference): BusinessRecord
    {
        return BusinessRecord::query()->where('module', 'parties')->where('reference', $reference)->sole();
    }

    protected function item(string $type): Item
    {
        return Item::query()->where('code', 'SLD-'.strtoupper($type).'-001')->sole();
    }

    /** @return array<string, mixed> */
    protected function line(string $type, int $quantity, bool $sale = false): array
    {
        $item = $this->item($type);

        return [
            'item_id' => $item->business_record_id, 'item_name' => $item->record->name, 'item_type' => $type,
            'description' => $item->brand.' '.$item->model_number, 'quantity' => $quantity, 'unit' => 'pcs',
            'gst_price' => ($sale ? $item->sales_gst_paise : $item->purchase_gst_paise) / 100,
            'cash_price' => ($sale ? $item->sales_cash_paise : $item->purchase_cash_paise) / 100,
            'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0,
        ];
    }

    protected function purchase(string $key, string $owner, int $quantity, int $daysAgo): Invoice
    {
        $lines = [];
        foreach (['fuel', 'electric', 'cng'] as $type) {
            $line = $this->line($type, $quantity);
            $line['serials'] = [];
            for ($index = 1; $index <= $quantity; $index++) {
                $serial = strtoupper($key.'-'.$type.'-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT));
                $line['serials'][] = ['serial_number' => $serial, 'rto_serial_number' => $type === 'fuel' ? 'RTO-'.$serial : null];
            }
            $lines[] = $line;
        }

        return app(PostInvoice::class)->execute($this->actor($owner), 'purchase', [
            'submission_token' => $this->token($key), 'party_id' => $this->party('SLD-PARTY-SUPPLIER')->id,
            'invoice_date' => $this->date($daysAgo), 'due_date' => today()->addDays(15)->toDateString(),
            'payment_terms' => '15 days credit', 'payment_type' => 'credit',
            'supplier_bill_number' => 'BILL-'.$key, 'reference' => $key,
            'cost_center_id' => BusinessRecord::query()->where('reference', 'SLD-COST-BIHAR')->sole()->id,
            'sub_cost_center_id' => BusinessRecord::query()->where('reference', 'SLD-COST-PATNA')->sole()->id,
            'notes' => 'Fresh purchase with complete device serials.', 'lines' => $lines,
        ]);
    }

    protected function sale(string $key, string $owner, string $customer, int $quantity, int $daysAgo): Invoice
    {
        $existing = Invoice::query()->where('submission_token', $this->token($key))->first();
        if ($existing) {
            return $existing;
        }
        $actor = $this->actor($owner);
        $lines = [];
        foreach (['fuel', 'electric', 'cng'] as $type) {
            $line = $this->line($type, $quantity, true);
            $line['stock_unit_ids'] = StockUnit::query()->heldBy($actor)->where('item_id', $line['item_id'])
                ->where('item_type', $type)->where('status', 'in_stock')->orderBy('id')->limit($quantity)->pluck('id')->all();
            $lines[] = $line;
        }

        return app(PostInvoice::class)->execute($actor, 'sales-invoice', [
            'submission_token' => $this->token($key), 'party_id' => $this->party($customer)->id,
            'invoice_date' => $this->date($daysAgo), 'due_date' => today()->addDays(7)->toDateString(),
            'payment_terms' => '7 days credit', 'payment_type' => 'credit', 'reference' => $key,
            'notes' => 'Fresh channel sale with serial ownership transfer.', 'lines' => $lines,
        ]);
    }

    protected function plan(string $module, string $key, int $quantity, int $daysAgo, bool $convert = false): PurchaseDocument
    {
        $lines = array_map(fn (string $type): array => $this->line($type, $quantity), ['fuel', 'electric', 'cng']);
        $data = [
            'party_id' => $this->party('SLD-PARTY-SUPPLIER')->id, 'invoice_date' => $this->date($daysAgo),
            'payment_type' => 'credit', 'payment_terms' => '15 days credit', 'overall_discount' => 0,
            'reference' => $key, 'lines' => $lines, 'files' => [], 'notes' => 'Fresh purchase planning sample.',
        ];
        $document = PurchaseDocument::query()->firstOrCreate(['submission_token' => $this->token($key)], [
            'module' => $module, 'number' => $key, 'created_by' => $this->actor()->id,
            'user_group_id' => $this->group()->id, 'party_id' => $data['party_id'],
            'document_date' => $this->date($daysAgo), 'data' => $data, 'company_snapshot' => $this->actor()->company_profile,
            'total_paise' => app(InvoiceTotals::class)->calculate($lines, 0)['total_paise'], 'status' => 'draft',
        ]);
        if ($document->wasRecentlyCreated) {
            Activity::record($this->actor(), 'Saved purchase draft', $document, null, $document->toArray());
            if ($convert) {
                $invoice = $this->purchase($key, 'super-admin', $quantity, $daysAgo);
                $invoice->update(['source_document_id' => $document->id, 'company_snapshot' => $document->company_snapshot]);
                $document->update(['invoice_id' => $invoice->id, 'status' => 'converted', 'revision' => 2]);
                Activity::record($this->actor(), 'Converted purchase draft', $document, null, ['invoice_id' => $invoice->id]);
            }
        }

        return $document;
    }

    protected function payment(string $module, string $key, string $invoiceReference, int $amountRupees, string $bankReference = 'SLD-BANK-OPERATIONS'): void
    {
        $invoice = Invoice::query()->where('reference', $invoiceReference)->sole();
        $bank = BankAccount::query()->whereHas('record', fn ($query) => $query->where('reference', $bankReference))->sole();
        app(PostInvoicePayment::class)->execute($invoice->creator, $module, [
            'submission_token' => $this->token($key), 'invoice_id' => $invoice->id, 'party_id' => $invoice->party_id,
            'bank_account_id' => $bank->id, 'amount' => $amountRupees, 'payment_date' => $this->date(),
            'reference' => $key, 'notes' => 'Fresh sample settlement against '.$invoiceReference,
        ]);
    }
}
