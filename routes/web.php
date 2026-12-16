<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\ActivationController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PurchaseDocumentController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\ReplacementController;
use App\Http\Controllers\SalesDocumentController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\StockOutController;
use App\Http\Controllers\WorkspaceController;
use App\Models\Activation;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('dashboard/territory', [WorkspaceController::class, 'territory'])->name('dashboard.territory');

    Route::get('workspace/activation-report', [ActivationController::class, 'report'])->defaults('module', 'activation-report')->name('activations.report');
    Route::get('workspace/activation-report/export', [ActivationController::class, 'export'])->defaults('module', 'activation-report')->name('activations.export');
    Route::get('activation-options/parties', [ActivationController::class, 'parties'])->name('activations.parties');
    Route::get('activation-options/serials', [ActivationController::class, 'serials'])->name('activations.serials');
    Route::get('activation-options/cities', [ActivationController::class, 'cities'])->name('activations.cities');
    Route::prefix('activations')->name('activations.')->group(function (): void {
        Route::get('/', [ActivationController::class, 'index'])->name('index');
        Route::get('/create', [ActivationController::class, 'create'])->name('create');
        Route::post('/', [ActivationController::class, 'store'])->name('store');
        Route::get('/{activation}', [ActivationController::class, 'show'])->whereNumber('activation')->name('show');
        Route::get('/{activation}/edit', [ActivationController::class, 'edit'])->whereNumber('activation')->name('edit');
        Route::put('/{activation}', [ActivationController::class, 'update'])->whereNumber('activation')->name('update');
        Route::post('/{activation}/{decision}', [ActivationController::class, 'review'])->whereNumber('activation')->whereIn('decision', ['approve', 'reject'])->name('review');
        Route::get('/{activation}/documents/{document}', [ActivationController::class, 'document'])->whereNumber('activation')->whereIn('document', array_keys(Activation::DOCUMENTS))->name('document');
        Route::get('/{activation}/certificate', [ActivationController::class, 'certificate'])->whereNumber('activation')->name('certificate');
        Route::get('/{activation}/logo', [ActivationController::class, 'logo'])->whereNumber('activation')->name('logo');
        Route::delete('/{activation}', fn () => abort(405))->whereNumber('activation');
    });
    Route::get('workspace/activation', [ActivationController::class, 'index'])->defaults('module', 'activation');
    Route::get('workspace/activation/create', [ActivationController::class, 'create'])->defaults('module', 'activation');
    Route::post('workspace/activation', [ActivationController::class, 'store'])->defaults('module', 'activation');

    Route::prefix('invoices/{module}')->whereIn('module', ['purchase', 'sales-invoice'])->name('invoices.')->group(function (): void {
        Route::get('/', [InvoiceController::class, 'index'])->name('index');
        Route::get('/create', [InvoiceController::class, 'create'])->name('create');
        Route::post('/', [InvoiceController::class, 'store'])->name('store');
        Route::get('/{record}', [InvoiceController::class, 'show'])->whereNumber('record')->name('show');
        Route::get('/{record}/edit', [InvoiceController::class, 'edit'])->whereNumber('record')->name('edit');
        Route::put('/{record}', [InvoiceController::class, 'update'])->whereNumber('record')->name('update');
        Route::delete('/{record}', function (): never {
            throw ValidationException::withMessages(['record' => 'Posted invoices are retained with their payment and serial history.']);
        })->whereNumber('record');
    });
    Route::get('invoice-options/serials/{record}', [InvoiceController::class, 'serials'])->whereNumber('record')->name('invoices.serials');
    Route::get('invoice-options/party/{record}', [InvoiceController::class, 'partySummary'])->whereNumber('record')->name('invoices.party-summary');
    Route::get('invoice-attachments/{record}/{position}', [InvoiceController::class, 'attachment'])->whereNumber(['record', 'position'])->name('invoices.attachment');
    Route::get('settings/panel/company', [CompanyProfileController::class, 'edit'])->name('company.edit');
    Route::put('settings/panel/company', [CompanyProfileController::class, 'update'])->name('company.update');
    Route::get('document-logo/{type}/{record}', [CompanyProfileController::class, 'documentLogo'])->whereIn('type', ['invoice', 'draft'])->whereNumber('record')->name('company.document-logo');
    Route::get('company-logo/{user}', [CompanyProfileController::class, 'logo'])->whereNumber('user')->name('company.logo');
    Route::prefix('sales-documents/{module}')->whereIn('module', ['estimate-quotation', 'delivery-challan'])->name('sales-documents.')->group(function (): void {
        Route::get('/', [SalesDocumentController::class, 'index'])->name('index');
        Route::get('/create', [SalesDocumentController::class, 'create'])->name('create');
        Route::post('/', [SalesDocumentController::class, 'store'])->name('store');
        Route::get('/{document}', [SalesDocumentController::class, 'show'])->whereNumber('document')->name('show');
        Route::get('/{document}/edit', [SalesDocumentController::class, 'edit'])->whereNumber('document')->name('edit');
        Route::put('/{document}', [SalesDocumentController::class, 'update'])->whereNumber('document')->name('update');
        Route::delete('/{document}', [SalesDocumentController::class, 'destroy'])->whereNumber('document')->name('destroy');
        Route::get('/{document}/convert', [SalesDocumentController::class, 'conversion'])->whereNumber('document')->name('conversion');
        Route::post('/{document}/convert', [SalesDocumentController::class, 'convert'])->whereNumber('document')->name('convert');
        Route::get('/{document}/serials/{record}', [SalesDocumentController::class, 'serials'])->whereNumber(['document', 'record'])->name('serials');
        Route::get('/{document}/files/{position}', [SalesDocumentController::class, 'attachment'])->whereNumber(['document', 'position'])->name('attachment');
    });
    foreach (['estimate-quotation', 'delivery-challan'] as $salesDocumentModule) {
        Route::get('workspace/'.$salesDocumentModule, [SalesDocumentController::class, 'index'])->defaults('module', $salesDocumentModule);
        Route::get('workspace/'.$salesDocumentModule.'/create', [SalesDocumentController::class, 'create'])->defaults('module', $salesDocumentModule);
        Route::post('workspace/'.$salesDocumentModule, [SalesDocumentController::class, 'store'])->defaults('module', $salesDocumentModule);
        Route::get('workspace/'.$salesDocumentModule.'/{document}', [SalesDocumentController::class, 'show'])->whereNumber('document')->defaults('module', $salesDocumentModule);
        Route::get('workspace/'.$salesDocumentModule.'/{document}/edit', [SalesDocumentController::class, 'edit'])->whereNumber('document')->defaults('module', $salesDocumentModule);
        Route::put('workspace/'.$salesDocumentModule.'/{document}', [SalesDocumentController::class, 'update'])->whereNumber('document')->defaults('module', $salesDocumentModule);
        Route::delete('workspace/'.$salesDocumentModule.'/{document}', [SalesDocumentController::class, 'destroy'])->whereNumber('document')->defaults('module', $salesDocumentModule);
    }
    Route::prefix('stock-outs')->name('stock-outs.')->group(function (): void {
        Route::get('/', [StockOutController::class, 'index'])->name('index');
        Route::get('/create', [StockOutController::class, 'create'])->name('create');
        Route::get('/serials/{record}', [StockOutController::class, 'serials'])->whereNumber('record')->name('serials');
        Route::post('/', [StockOutController::class, 'store'])->name('store');
        Route::get('/{stockOut}', [StockOutController::class, 'show'])->whereNumber('stockOut')->name('show');
        Route::match(['get', 'put', 'delete'], '/{stockOut}/{action?}', fn () => abort(405))->whereNumber('stockOut');
    });
    Route::get('workspace/special-stocks-out', [StockOutController::class, 'index']);
    Route::get('workspace/special-stocks-out/create', [StockOutController::class, 'create']);
    Route::post('workspace/special-stocks-out', [StockOutController::class, 'store']);
    Route::get('workspace/special-stocks-out/{stockOut}', [StockOutController::class, 'show'])->whereNumber('stockOut');
    Route::match(['get', 'put', 'delete'], 'workspace/special-stocks-out/{stockOut}/{action?}', fn () => abort(405))->whereNumber('stockOut');

    Route::prefix('purchase-documents/{module}')->whereIn('module', ['smart-purchase', 'purchase-estimate'])->name('purchase-documents.')->group(function (): void {
        Route::get('/', [PurchaseDocumentController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseDocumentController::class, 'create'])->name('create');
        Route::post('/', [PurchaseDocumentController::class, 'store'])->name('store');
        Route::get('/{document}', [PurchaseDocumentController::class, 'show'])->whereNumber('document')->name('show');
        Route::get('/{document}/files/{position}', [PurchaseDocumentController::class, 'attachment'])->whereNumber(['document', 'position'])->name('attachment');
        Route::get('/{document}/edit', [PurchaseDocumentController::class, 'edit'])->whereNumber('document')->name('edit');
        Route::put('/{document}', [PurchaseDocumentController::class, 'update'])->whereNumber('document')->name('update');
        Route::delete('/{document}', [PurchaseDocumentController::class, 'destroy'])->whereNumber('document')->name('destroy');
        Route::get('/{document}/convert', [PurchaseDocumentController::class, 'conversion'])->whereNumber('document')->name('conversion');
        Route::post('/{document}/convert', [PurchaseDocumentController::class, 'convert'])->whereNumber('document')->name('convert');
    });
    foreach (['smart-purchase', 'purchase-estimate'] as $draftModule) {
        Route::get('workspace/'.$draftModule, [PurchaseDocumentController::class, 'index'])->defaults('module', $draftModule);
        Route::get('workspace/'.$draftModule.'/create', [PurchaseDocumentController::class, 'create'])->defaults('module', $draftModule);
        Route::post('workspace/'.$draftModule, [PurchaseDocumentController::class, 'store'])->defaults('module', $draftModule);
    }
    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
    Route::get('credit-notes/{record}', [CreditNoteController::class, 'show'])->whereNumber('record')->name('credit-notes.show');
    Route::get('workspace/credit-notes', [CreditNoteController::class, 'index']);
    Route::get('workspace/credit-notes/{record}', [CreditNoteController::class, 'show'])->whereNumber('record');

    Route::prefix('replacements')->name('replacements.')->group(function (): void {
        Route::get('/', [ReplacementController::class, 'index'])->name('index');
        Route::get('/create', [ReplacementController::class, 'create'])->name('create');
        Route::get('/lookup', [ReplacementController::class, 'lookup'])->name('lookup');
        Route::get('/stock', [ReplacementController::class, 'stock'])->name('stock');
        Route::post('/', [ReplacementController::class, 'store'])->name('store');
        Route::get('/{replacement}', [ReplacementController::class, 'show'])->whereNumber('replacement')->name('show');
        Route::get('/{replacement}/image', [ReplacementController::class, 'image'])->whereNumber('replacement')->name('image');
        Route::match(['get', 'put', 'delete'], '/{replacement}/edit', fn () => abort(405))->whereNumber('replacement');
        Route::match(['put', 'delete'], '/{replacement}', fn () => abort(405))->whereNumber('replacement');
    });
    Route::get('workspace/replacement-items', [ReplacementController::class, 'inventory'])->name('replacements.inventory');
    Route::get('workspace/replacement', [ReplacementController::class, 'index']);
    Route::get('workspace/replacement/create', [ReplacementController::class, 'create']);
    Route::post('workspace/replacement', [ReplacementController::class, 'store']);
    Route::get('workspace/replacement/{record}', [ReplacementController::class, 'entry'])->whereNumber('record');
    Route::match(['get', 'put', 'delete'], 'workspace/replacement/{record}/{action?}', fn () => abort(405))->whereNumber('record');

    Route::prefix('sales-returns')->name('sales-returns.')->group(function (): void {
        Route::get('/', [SalesReturnController::class, 'index'])->name('index');
        Route::get('/create', [SalesReturnController::class, 'create'])->name('create');
        Route::get('/options', [SalesReturnController::class, 'options'])->name('options');
        Route::post('/', [SalesReturnController::class, 'store'])->name('store');
        Route::get('/{document}', [SalesReturnController::class, 'show'])->whereNumber('document')->name('show');
        Route::match(['get', 'put', 'delete'], '/{document}/{action?}', fn () => abort(405))->whereNumber('document');
    });
    Route::get('workspace/sales-return', [SalesReturnController::class, 'index']);
    Route::get('workspace/sales-return/create', [SalesReturnController::class, 'create']);
    Route::post('workspace/sales-return', [SalesReturnController::class, 'store']);
    Route::get('workspace/sales-return/{record}', [SalesReturnController::class, 'entry'])->whereNumber('record');
    Route::match(['get', 'put', 'delete'], 'workspace/sales-return/{document}/{action?}', fn () => abort(405))->whereNumber('document');

    Route::prefix('purchase-returns')->name('purchase-returns.')->group(function (): void {
        Route::get('/', [PurchaseReturnController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseReturnController::class, 'create'])->name('create');
        Route::get('/options', [PurchaseReturnController::class, 'options'])->name('options');
        Route::post('/', [PurchaseReturnController::class, 'store'])->name('store');
        Route::get('/{document}', [PurchaseReturnController::class, 'show'])->whereNumber('document')->name('show');
    });
    Route::get('workspace/purchase-return', [PurchaseReturnController::class, 'index']);
    Route::get('workspace/purchase-return/create', [PurchaseReturnController::class, 'create']);
    Route::post('workspace/purchase-return', [PurchaseReturnController::class, 'store']);

    Route::prefix('settlements/{module}')->whereIn('module', ['payout', 'payment-in'])->name('payments.')->group(function (): void {
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        Route::get('/create', [PaymentController::class, 'create'])->name('create');
        Route::get('/open-invoices', [PaymentController::class, 'options'])->name('options');
        Route::post('/', [PaymentController::class, 'store'])->name('store');
        Route::match(['get', 'put', 'delete'], '/{record}/{action?}', fn () => abort(405))->whereNumber('record');
    });
    foreach (['purchase', 'sales-invoice'] as $invoiceModule) {
        Route::get('workspace/'.$invoiceModule, [InvoiceController::class, 'index'])->defaults('module', $invoiceModule);
        Route::get('workspace/'.$invoiceModule.'/create', [InvoiceController::class, 'create'])->defaults('module', $invoiceModule);
        Route::post('workspace/'.$invoiceModule, [InvoiceController::class, 'store'])->defaults('module', $invoiceModule);
    }
    foreach (['payout', 'payment-in'] as $paymentModule) {
        Route::get('workspace/'.$paymentModule, [PaymentController::class, 'index'])->defaults('module', $paymentModule);
        Route::get('workspace/'.$paymentModule.'/create', [PaymentController::class, 'create'])->defaults('module', $paymentModule);
        Route::post('workspace/'.$paymentModule, [PaymentController::class, 'store'])->defaults('module', $paymentModule);
    }
    Route::prefix('workspace/bank-accounts')->name('banks.')->group(function (): void {
        Route::get('/', [BankController::class, 'index'])->defaults('module', 'bank-accounts')->name('index');
        Route::get('/create', [BankController::class, 'create'])->defaults('module', 'bank-accounts')->name('create');
        Route::post('/', [BankController::class, 'save'])->name('store');
        Route::get('/{record}', [BankController::class, 'show'])->whereNumber('record')->name('show');
        Route::get('/{record}/edit', [BankController::class, 'edit'])->whereNumber('record')->name('edit');
        Route::put('/{record}', [BankController::class, 'save'])->whereNumber('record')->name('update');
        Route::delete('/{record}', [BankController::class, 'destroy'])->whereNumber('record')->name('destroy');
    });
    Route::get('workspace/bank-transactions', [BankController::class, 'entries'])->defaults('module', 'bank-transactions')->name('banks.entries');
    Route::get('workspace/bank-report', [BankController::class, 'entries'])->defaults('module', 'bank-report')->name('banks.report');

    Route::get('workspace/item-types', [ItemController::class, 'types'])->defaults('module', 'item-types')->name('items.types');
    Route::get('workspace/item-types/create', [ItemController::class, 'types'])->defaults('module', 'item-types');
    Route::get('workspace/item-types/{record}/edit', [ItemController::class, 'types'])->whereNumber('record')->defaults('module', 'item-types');
    Route::get('workspace/item-types/{record}', [ItemController::class, 'types'])->whereNumber('record')->defaults('module', 'item-types');
    Route::match(['post', 'put', 'delete'], 'workspace/item-types/{record?}', fn () => abort(405));
    Route::prefix('workspace/items')->name('items.')->group(function (): void {
        Route::get('/', [ItemController::class, 'index'])->defaults('module', 'items')->name('index');
        Route::get('/create', [ItemController::class, 'create'])->defaults('module', 'items')->name('create');
        Route::post('/', [ItemController::class, 'store'])->name('store');
        Route::get('/{record}/stock-options', [ItemController::class, 'stockOptions'])->whereNumber('record')->name('stock-options');
        Route::get('/{record}', [ItemController::class, 'show'])->whereNumber('record')->defaults('module', 'items')->name('show');
        Route::get('/{record}/edit', [ItemController::class, 'edit'])->whereNumber('record')->defaults('module', 'items')->name('edit');
        Route::put('/{record}', [ItemController::class, 'update'])->whereNumber('record')->name('update');
        Route::delete('/{record}', [ItemController::class, 'destroy'])->whereNumber('record')->name('destroy');
    });
    Route::get('workspace/current-stocks', [InventoryController::class, 'current'])->defaults('module', 'current-stocks')->name('inventory.current');
    Route::get('workspace/stocks-history', [InventoryController::class, 'history'])->defaults('module', 'stocks-history')->name('inventory.history');

    Route::prefix('workspace/parties')->name('parties.')->group(function (): void {
        Route::get('/', [PartyController::class, 'index'])->defaults('module', 'parties')->name('index');
        Route::get('/locations', [PartyController::class, 'locations'])->name('locations');
        Route::get('/create', [PartyController::class, 'create'])->defaults('module', 'parties')->name('create');
        Route::post('/', [PartyController::class, 'store'])->name('store');
        Route::get('/{record}', [PartyController::class, 'show'])->whereNumber('record')->defaults('module', 'parties')->name('show');
        Route::get('/{record}/edit', [PartyController::class, 'edit'])->whereNumber('record')->defaults('module', 'parties')->name('edit');
        Route::put('/{record}', [PartyController::class, 'update'])->whereNumber('record')->name('update');
        Route::delete('/{record}', [PartyController::class, 'destroy'])->whereNumber('record')->name('destroy');
    });

    Route::prefix('management/{module}')->name('access.')->group(function (): void {
        Route::get('/', [AccessController::class, 'index'])->name('index');
        Route::get('/create', [AccessController::class, 'create'])->name('create');
        Route::post('/', [AccessController::class, 'store'])->name('store');
        Route::get('/{entry}', [AccessController::class, 'show'])->whereNumber('entry')->name('show');
        Route::get('/{entry}/edit', [AccessController::class, 'edit'])->whereNumber('entry')->name('edit');
        Route::put('/{entry}', [AccessController::class, 'update'])->whereNumber('entry')->name('update');
        Route::delete('/{entry}', [AccessController::class, 'destroy'])->whereNumber('entry')->name('destroy');
    });

    Route::prefix('workspace/{module}')->name('workspace.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'index'])->name('index');
        Route::get('/create', [WorkspaceController::class, 'create'])->name('create');
        Route::post('/', [WorkspaceController::class, 'store'])->name('store');
        Route::get('/{record}', [WorkspaceController::class, 'show'])->whereNumber('record')->name('show');
        Route::get('/{record}/edit', [WorkspaceController::class, 'edit'])->whereNumber('record')->name('edit');
        Route::put('/{record}', [WorkspaceController::class, 'update'])->whereNumber('record')->name('update');
        Route::delete('/{record}', [WorkspaceController::class, 'destroy'])->whereNumber('record')->name('destroy');
    });
});

require __DIR__.'/settings.php';
