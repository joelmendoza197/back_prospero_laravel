<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AhorroController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CierreController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IngresoController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PlantillaController;
use App\Http\Controllers\DeudaController;
use App\Http\Controllers\GastoController;
use App\Http\Controllers\PresupuestoController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
// Confirmación de correo (públicas; con límite de intentos)
Route::post('/verificar-correo', [AuthController::class, 'verificarCorreo'])->middleware('throttle:confirmar-correo');
Route::post('/reenviar-verificacion', [AuthController::class, 'reenviarVerificacion'])->middleware('throttle:reenviar-correo');
Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    // Configuración del usuario
    Route::get('perfil', [PerfilController::class, 'show']);
    Route::put('perfil', [PerfilController::class, 'update']);
    Route::put('perfil/password', [PerfilController::class, 'password']);
    Route::post('perfil/avatar', [PerfilController::class, 'avatar']);
    Route::delete('perfil/avatar', [PerfilController::class, 'eliminarAvatar']);
    Route::post('perfil/correo-pendiente/reenviar', [PerfilController::class, 'reenviarCambio'])->middleware('throttle:reenviar-correo');
    Route::delete('perfil/correo-pendiente', [PerfilController::class, 'cancelarCambio']);

    // Inicio
    Route::get('dashboard', [DashboardController::class, 'index']);

    // Ingresos
    Route::apiResource('ingresos', IngresoController::class);

    // Deudas
    Route::apiResource('deudas', DeudaController::class);
    Route::post('deudas/{deuda}/pagos', [DeudaController::class, 'registrarPago']);
    Route::delete('deudas/{deuda}/pagos/{cuota}', [DeudaController::class, 'eliminarPago']);

    // Gastos
    Route::apiResource('gastos', GastoController::class)->except(['show']);

    // Ahorros y metas
    Route::post('ahorros/retirar', [AhorroController::class, 'retirar']);
    Route::apiResource('ahorros', AhorroController::class)->except(['show']);
    Route::apiResource('metas', MetaController::class)->except(['show']);

    // Cierre de mes: reutilizar saldos sobrantes
    Route::get('cierres', [CierreController::class, 'index']);
    Route::get('cierres/{mes}', [CierreController::class, 'show']);
    Route::post('cierres', [CierreController::class, 'store']);
    Route::delete('cierres/{mes}', [CierreController::class, 'destroy']);

    // Plantillas de presupuesto
    Route::get('plantillas', [PlantillaController::class, 'index']);
    Route::delete('plantillas/{plantilla}', [PlantillaController::class, 'destroy']);
    Route::post('presupuestos/{presupuesto}/plantilla', [PlantillaController::class, 'storeDesdePresupuesto']);

    // Presupuestos
    Route::apiResource('presupuestos', PresupuestoController::class);
    Route::post('presupuestos/{presupuesto}/items', [PresupuestoController::class, 'storeItem']);
    Route::put('presupuestos/{presupuesto}/items/{item}', [PresupuestoController::class, 'updateItem']);
    Route::delete('presupuestos/{presupuesto}/items/{item}', [PresupuestoController::class, 'destroyItem']);
});
