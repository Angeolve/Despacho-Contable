<?php

use App\Http\Controllers\Client\FiscalCaptureController;
use App\Http\Controllers\Client\FiscalEstimateController;
use App\Http\Controllers\Client\SimplifiedFiscalCaptureController;
use App\Http\Middleware\EnsureFiscalLocalTestAccess;
use Illuminate\Support\Facades\Route;

// Included by web.php only for an explicitly selected local test account.
// The parent group already requires auth, a verified email, and the client role.
Route::middleware(EnsureFiscalLocalTestAccess::class)->group(function (): void {
    Route::get('/cliente/calculadora', fn () => redirect()->route('fiscal-captures.index'))->name('client.calculator');
    Route::get('/cliente/resultados', [FiscalEstimateController::class, 'index'])->name('client.results');

    Route::prefix('capturas')->name('fiscal-captures.')->group(function (): void {
        Route::get('/', [FiscalCaptureController::class, 'index'])->name('index');
        Route::get('/nueva', [FiscalCaptureController::class, 'create'])->name('create');
        Route::post('/', [FiscalCaptureController::class, 'store'])->name('store');
        Route::get('/{capture}/editar', [SimplifiedFiscalCaptureController::class, 'edit'])->whereNumber('capture')->name('simple.edit');
        Route::get('/{capture}/revision', [SimplifiedFiscalCaptureController::class, 'review'])->whereNumber('capture')->name('simple.review');
        Route::post('/{capture}', [SimplifiedFiscalCaptureController::class, 'update'])->whereNumber('capture')->name('simple.update');
        Route::post('/{capture}/estimaciones', [FiscalEstimateController::class, 'store'])->whereNumber('capture')->name('estimates.store');
        Route::get('/{capture}/paso/{step}', [FiscalCaptureController::class, 'edit'])->whereNumber(['capture', 'step'])->name('edit');
        Route::post('/{capture}/paso/{step}', [FiscalCaptureController::class, 'update'])->whereNumber(['capture', 'step'])->name('update');
    });

    Route::get('/estimaciones/{estimate}', [FiscalEstimateController::class, 'show'])->whereNumber('estimate')->name('fiscal-estimates.show');
    Route::get('/estimaciones/{estimate}/pdf', [FiscalEstimateController::class, 'pdf'])->whereNumber('estimate')->name('fiscal-estimates.pdf');
});
