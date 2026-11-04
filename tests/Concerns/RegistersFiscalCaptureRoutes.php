<?php

namespace Tests\Concerns;

use App\Http\Controllers\Client\FiscalCaptureController;
use App\Http\Controllers\Client\SimplifiedFiscalCaptureController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

trait RegistersFiscalCaptureRoutes
{
    protected function registerFiscalCaptureRoutes(): void
    {
        $this->assertTrue($this->app->runningUnitTests());
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Route::middleware(['web', 'auth', 'auth.session', 'verified', 'role:cliente', 'cache.headers:no_store;private'])
            ->prefix('__tests/fiscal-captures')->name('fiscal-captures.')->group(function (): void {
                Route::get('/', [FiscalCaptureController::class, 'index'])->name('index');
                Route::get('/create', [FiscalCaptureController::class, 'create'])->name('create');
                Route::post('/', [FiscalCaptureController::class, 'store'])->name('store');
                Route::get('/{capture}/edit', [SimplifiedFiscalCaptureController::class, 'edit'])->whereNumber('capture')->name('simple.edit');
                Route::get('/{capture}/review', [SimplifiedFiscalCaptureController::class, 'review'])->whereNumber('capture')->name('simple.review');
                Route::post('/{capture}', [SimplifiedFiscalCaptureController::class, 'update'])->whereNumber('capture')->name('simple.update');
                Route::get('/{capture}/steps/{step}', [FiscalCaptureController::class, 'edit'])->whereNumber(['capture', 'step'])->name('edit');
                Route::post('/{capture}/steps/{step}', [FiscalCaptureController::class, 'update'])->whereNumber(['capture', 'step'])->name('update');
            });
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }
}
