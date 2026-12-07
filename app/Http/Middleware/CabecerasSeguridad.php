<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Cabeceras de seguridad en todas las respuestas de la API.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');          // el navegador no "adivina" tipos de archivo
        $h->set('X-Frame-Options', 'DENY');                     // nadie puede incrustar la API en un iframe
        $h->set('Referrer-Policy', 'no-referrer');              // no filtra URLs (con tokens) a terceros
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $h->set('Cross-Origin-Resource-Policy', 'cross-origin'); // las fotos de perfil se muestran en el frontend

        if ($request->is('api/*')) {
            // Datos financieros: que no queden guardados en cachés del navegador ni intermedias
            $h->set('Cache-Control', 'no-store, private');
            $h->set('Pragma', 'no-cache');
        }
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        return $response;
    }
}
