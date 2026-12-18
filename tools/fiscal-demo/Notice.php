<?php

namespace WBalance\FiscalDemo;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class Notice
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (str_contains($response->headers->get('Content-Type', ''), 'text/html')) {
            $html = preg_replace('/(<main id="client-content"[^>]*>)/', '$1<p class="fiscal-feedback" role="note"><strong>Demostración local · SQLite aislado.</strong> Utiliza únicamente datos ficticios. No hay contratación ni trámites fiscales.</p>', $response->getContent(), 1);
            $response->setContent($html);
        }

        return $response;
    }
}
