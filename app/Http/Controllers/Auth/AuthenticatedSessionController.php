<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\AuthenticatedHome;
use App\Support\ContractIntendedRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticatedSessionController extends Controller
{
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(),
            Auth::guard()->hashPasswordForCookie($request->user()->getAuthPassword())
        );
        $contractRedirect = ContractIntendedRedirect::pull($request, $request->user());

        return $contractRedirect
            ? redirect()->to($contractRedirect)
            : redirect()->route(AuthenticatedHome::routeName($request->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
