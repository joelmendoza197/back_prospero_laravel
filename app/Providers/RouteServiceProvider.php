<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });

        // Inicio de sesión: 5 intentos por minuto por cuenta y 20 por IP (fuerza bruta)
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(5)->by('login|' . strtolower((string) $request->input('email')) . '|' . $request->ip()),
                Limit::perMinute(20)->by('login-ip|' . $request->ip()),
            ];
        });
        // Registro: evita la creación masiva de cuentas
        RateLimiter::for('registro', function (Request $request) {
            return Limit::perMinute(5)->by('registro|' . $request->ip());
        });

        // Límites propios para la confirmación de correo (cada uno con su contador)
        RateLimiter::for('confirmar-correo', function (Request $request) {
            return Limit::perMinute(20)->by('confirmar|' . $request->ip());
        });
        RateLimiter::for('reenviar-correo', function (Request $request) {
            // Por cuenta (usuario o correo) y por IP: evita llenar de correos una bandeja ajena
            $quien = optional($request->user())->id ?: strtolower((string) $request->input('email'));
            return [
                Limit::perMinute(3)->by('reenviar|' . $quien),
                Limit::perMinute(10)->by('reenviar-ip|' . $request->ip()),
            ];
        });
    }
}
