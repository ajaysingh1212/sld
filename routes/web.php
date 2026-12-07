<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');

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
