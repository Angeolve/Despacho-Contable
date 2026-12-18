<?php

namespace App\Http\Middleware;

use App\Services\FiscalCaptureAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFiscalLocalTestAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() && app(FiscalCaptureAccess::class)->allows($request->user()), 403);

        return $next($request);
    }
}
