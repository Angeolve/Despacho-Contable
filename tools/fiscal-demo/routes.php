<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Client\FiscalCaptureController;
use App\Http\Controllers\Client\FiscalEstimateController;
use App\Http\Controllers\Client\SimplifiedFiscalCaptureController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use WBalance\FiscalDemo\Runtime;

// Loaded only by Runtime::application(), never by bootstrap/app.php or routes/web.php.
Runtime::assertDatabase();
Route::get('/', fn () => redirect()->route(Auth::check() ? 'fiscal-captures.index' : 'login'));
Route::middleware('cache.headers:no_store;private')->group(function (): void {
    Route::view('/login', 'fiscal-demo::login')->name('login');
    Route::post('/login', function (Request $request) {
        Runtime::assertDatabase();
        $user = User::where('email', 'cliente@demo.invalid')->sole();
        abort_unless($user->role?->name === Role::CLIENTE && $user->hasVerifiedEmail(), 403);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), Auth::guard()->hashPasswordForCookie($user->getAuthPassword()));

        return redirect()->route('fiscal-captures.index');
    });
    Route::middleware(['auth', 'auth.session', 'verified', 'role:cliente'])->group(function (): void {
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('/cliente', fn () => redirect()->route('fiscal-captures.index'))->name('client.home');
        Route::view('/cliente/perfil', 'client.profile')->name('client.profile');
        Route::get('/cliente/calculadora', fn () => redirect()->route('fiscal-captures.index'))->name('client.calculator');
        Route::view('/cliente/mis-servicios', 'client.coming-soon', [
                'title' => 'Mis servicios',
                'icon' => 'services',
                'heading' => 'Demostración local de captura fiscal',
                'description' => 'Este entorno aislado no permite contrataciones ni pagos.',
            ])->name('client.services');
        Route::get('/cliente/resultados', [FiscalEstimateController::class, 'index'])->name('client.results');
        Route::get('/documents/aviso-de-privacidad.pdf', fn () => response()->file(public_path(config('privacy.document'))))->name('privacy.notice');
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
});
