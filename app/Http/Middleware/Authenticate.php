<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        // La API nunca redirige: sin sesión válida responde 401 y el frontend vuelve al login.
        // (Antes intentaba ir a route('login'), que no existe, y respondía 500.)
        if ($request->expectsJson() || $request->is('api/*')) {
            return null;
        }
        return url('/');
    }
}
