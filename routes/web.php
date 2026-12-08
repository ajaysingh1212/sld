<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');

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
