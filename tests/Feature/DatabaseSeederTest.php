<?php

use App\Models\Activity;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoicePayment;
use App\Models\Item;
use App\Models\Party;
use App\Models\PurchaseDocument;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Database\Seeders\BankingSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ItemSeeder;
use Database\Seeders\ItemTypeSeeder;
use Database\Seeders\PartySeeder;
use Database\Seeders\PartyTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserGroupSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Validation\ValidationException;

test('fresh masters follow the actual party and item structures with linked channel logins', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('parties', 7);
    $this->assertDatabaseCount('items', 3);
    $this->assertDatabaseCount('permissions', 4);
    $this->assertDatabaseHas('permissions', ['name' => 'Activation requests and reports']);
    expect(Party::query()->where('type', 'party')->count())->toBe(4);
    expect(Party::query()->where('type', 'buyer')->count())->toBe(3);
    expect(Party::query()->whereNotNull('user_id')->count())->toBe(4);
    expect(BusinessRecord::query()->where('module', 'party-groups')->pluck('name')->sort()->values()->all())->toBe(['Buyers', 'Channel partners']);
    expect(BusinessRecord::query()->where('module', 'item-types')->pluck('name')->sort()->values()->all())->toBe(['CNG', 'Electric', 'Fuel']);
    expect(Item::query()->where('serial_tracking', true)->count())->toBe(3);
    foreach (Item::query()->get() as $item) {
        expect($item->purchase_total_paise)->toBe($item->purchase_gst_paise + $item->purchase_cash_paise);
        expect($item->sales_total_paise)->toBe($item->sales_gst_paise + $item->sales_cash_paise);
    }
});

test('fresh invoices have real lines component totals stock references and company snapshots', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('invoices', 9);
    $this->assertDatabaseCount('invoice_lines', 27);
    expect(Invoice::query()->where('kind', 'purchase')->count())->toBe(4);
    expect(Invoice::query()->where('kind', 'sale')->count())->toBe(5);
    expect(Invoice::query()->where('kind', 'purchase')->sum('total_paise'))->toBe(27500000);
    expect(Invoice::query()->where('kind', 'sale')->sum('total_paise'))->toBe(42000000);
    foreach (Invoice::query()->with('lines')->get() as $invoice) {
        expect((int) $invoice->lines->sum('total_paise'))->toBe($invoice->total_paise);
        expect($invoice->company_snapshot)->toHaveKeys(['name', 'address', 'gst', 'theme']);
        foreach ($invoice->lines as $line) {
            expect($line->total_paise)->toBe($line->taxable_paise + $line->tax_paise + $line->cash_paise);
            $this->assertDatabaseHas('business_records', ['id' => $line->business_record_id, 'item_id' => $line->item_id, 'quantity' => $line->quantity, 'total_paise' => $line->total_paise]);
        }
    }
});

test('purchase plans include drafts and linked conversions without duplicating draft stock or payable', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('purchase_documents', 5);
    foreach (['smart-purchase', 'purchase-estimate'] as $module) {
        $draft = PurchaseDocument::query()->where('module', $module)->where('status', 'draft')->sole();
        $converted = PurchaseDocument::query()->where('module', $module)->where('status', 'converted')->sole();
        expect($draft->invoice_id)->toBeNull();
        expect(Invoice::query()->where('source_document_id', $draft->id)->exists())->toBeFalse();
        expect($converted->invoice->source_document_id)->toBe($converted->id);
        expect($converted->data['lines'])->toHaveCount(3);
        expect($converted->total_paise)->toBe($converted->invoice->total_paise);
    }
    expect(InvoiceLine::query()->whereHas('invoice', fn ($query) => $query->where('kind', 'purchase'))->sum('quantity'))->toBe(75);
    $this->assertDatabaseCount('stock_units', 75);
});

test('serialized inventory reconciles after company cnf distributor dealer transfers and supplier returns', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('stock_units', 75);
    $this->assertDatabaseCount('stock_movements', 258);
    expect(StockUnit::query()->where('status', 'in_stock')->count())->toBe(72);
    expect(StockUnit::query()->where('status', 'returned')->count())->toBe(3);
    expect(StockUnit::query()->distinct()->count('serial_number'))->toBe(75);
    expect(StockUnit::query()->where('item_type', 'fuel')->whereNotNull('rto_serial_number')->count())->toBe(25);
    expect(StockUnit::query()->where('item_type', '!=', 'fuel')->whereNotNull('rto_serial_number')->count())->toBe(0);
    expect(StockUnit::query()->whereNull('holder_party_id')->where('status', 'in_stock')->count())->toBe(30);
    foreach (['company' => 18, 'cnf' => 9, 'distributor' => 6, 'dealer' => 3] as $role => $quantity) {
        $user = User::query()->where('email', $role.'@sld.test')->sole();
        expect(StockUnit::query()->heldBy($user)->where('status', 'in_stock')->count())->toBe($quantity);
    }
    foreach (StockUnit::query()->get() as $unit) {
        $movements = StockMovement::query()->where('stock_unit_id', $unit->id);
        expect((int) (clone $movements)->sum('direction'))->toBe($unit->status === 'returned' ? 0 : 1);
        expect((clone $movements)->latest('id')->firstOrFail()->holder_party_id)->toBe($unit->holder_party_id);
    }
    $return = PurchaseDocument::query()->where('module', 'purchase-return')->sole();
    expect($return->total_paise)->toBe(1100000);
    expect($return->invoice->returned_paise)->toBe(1100000);
});

test('fresh payouts and receipts reconcile invoice balances and signed bank ledger amounts', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('bank_accounts', 2);
    $this->assertDatabaseCount('invoice_payments', 10);
    $this->assertDatabaseCount('bank_entries', 10);
    expect(BusinessRecord::query()->where('module', 'payout')->count())->toBe(4);
    expect(BusinessRecord::query()->where('module', 'payment-in')->count())->toBe(6);
    expect(Invoice::query()->where('kind', 'purchase')->get()->sum(fn (Invoice $invoice): int => $invoice->outstanding()))->toBe(13100000);
    expect(Invoice::query()->where('kind', 'sale')->get()->sum(fn (Invoice $invoice): int => $invoice->outstanding()))->toBe(15700000);
    foreach (Invoice::query()->get() as $invoice) {
        expect((int) $invoice->payments()->sum('amount_paise'))->toBe($invoice->paid_paise);
        expect($invoice->outstanding())->toBeGreaterThanOrEqual(0);
    }
    foreach (BankAccount::query()->get() as $bank) {
        expect($bank->balance_paise)->toBe($bank->opening_balance_paise + (int) $bank->entries()->sum('amount_paise'));
        expect($bank->entries()->latest('id')->first()->balance_after_paise)->toBe($bank->balance_paise);
    }
    foreach (InvoicePayment::query()->with('invoice')->get() as $payment) {
        expect($payment->payment_date->gte($payment->invoice->invoice_date))->toBeTrue();
        expect(BankEntry::query()->where('invoice_payment_id', $payment->id)->sole()->amount_paise)
            ->toBe($payment->invoice->kind === 'purchase' ? -$payment->amount_paise : $payment->amount_paise);
    }
});

test('fresh dataset rolls back transaction and stock postings if settlement cannot complete', function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class, UserSeeder::class, UserGroupSeeder::class, PartyTypeSeeder::class, PartySeeder::class, ItemTypeSeeder::class, ItemSeeder::class, BankingSeeder::class]);
    $bank = BankAccount::query()->whereNotNull('account_number')->sole();
    $bank->update(['balance_paise' => 1]);
    $activityCount = Activity::query()->count();

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('purchase_documents', 0);
    $this->assertDatabaseCount('stock_units', 0);
    $this->assertDatabaseCount('invoice_payments', 0);
    expect(Activity::query()->count())->toBe($activityCount);
    expect($bank->fresh()->balance_paise)->toBe(1);
});
