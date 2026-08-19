<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EncuestaController;
use App\Http\Controllers\MovimientoCajaController;
use App\Http\Controllers\MarcaController;
use App\Http\Controllers\ModeloController;
use App\Http\Controllers\OrdenTrabajoController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RepuestoController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\TurnoController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehiculoController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

Route::get('/publico/servicios', [ServicioController::class, 'publicos']);
Route::get('/publico/marcas', [MarcaController::class, 'publicos']);
Route::get('/publico/modelos', [ModeloController::class, 'publicos']);
Route::get('/publico/turnos/disponibilidad', [TurnoController::class, 'disponibilidadPublica']);
Route::post('/publico/turnos', [TurnoController::class, 'storePublico']);

Route::middleware('whatsapp.secret')->group(function () {
    Route::post('/publico/whatsapp', [WhatsAppController::class, 'mensaje']);
    Route::get('/publico/whatsapp/horarios', [WhatsAppController::class, 'horarios']);
});

Route::get('/publico/whatsapp/webhook', [WhatsAppWebhookController::class, 'verificar']);
Route::post('/publico/whatsapp/webhook', [WhatsAppWebhookController::class, 'recibir'])->middleware('whatsapp.hub');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::put('/auth/password', [AuthController::class, 'updatePassword']);

    Route::get('/configuracion', [ConfiguracionController::class, 'show']);

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/reportes/financiero', [ReporteController::class, 'financiero']);
    Route::get('/reportes/servicios', [ReporteController::class, 'servicios']);
    Route::get('/reportes/stock-bajo', [ReporteController::class, 'stockBajo']);
    Route::get('/reportes/turnos-agenda', [ReporteController::class, 'turnosAgenda']);
    Route::get('/reportes/tendencia', [ReporteController::class, 'tendencia']);

    Route::apiResource('movimientos', MovimientoCajaController::class)->only(['index', 'store', 'destroy']);
    Route::get('/caja/resumen', [MovimientoCajaController::class, 'resumen']);

    Route::apiResource('clientes', ClienteController::class);
    Route::post('/clientes/import', [ClienteController::class, 'import']);
    Route::post('/clientes/{cliente}/vehiculos', [ClienteController::class, 'agregarVehiculo']);
    Route::delete('/clientes/{cliente}/vehiculos/{vehiculo}', [ClienteController::class, 'quitarVehiculo']);

    Route::apiResource('vehiculos', VehiculoController::class);
    Route::post('/vehiculos/import', [VehiculoController::class, 'import']);

    Route::get('/marcas', [MarcaController::class, 'index']);
    Route::post('/marcas', [MarcaController::class, 'store']);
    Route::delete('/marcas/{marca}', [MarcaController::class, 'destroy']);

    Route::get('/modelos', [ModeloController::class, 'index']);
    Route::post('/modelos', [ModeloController::class, 'store']);
    Route::delete('/modelos/{modelo}', [ModeloController::class, 'destroy']);

    Route::apiResource('servicios', ServicioController::class);
    Route::post('/servicios/import', [ServicioController::class, 'import']);

    // ->parameters(...): Laravel's English auto-singularizer turns
    // "proveedores" into "{proveedore}", which doesn't match the
    // controller's $proveedor parameter — implicit route-model-binding then
    // silently fails (passes an empty, unsaved model) instead of erroring,
    // so update/destroy looked like they worked but didn't touch the DB.
    Route::apiResource('proveedores', ProveedorController::class)->parameters(['proveedores' => 'proveedor']);
    Route::post('/proveedores/import', [ProveedorController::class, 'import']);

    Route::apiResource('repuestos', RepuestoController::class);
    Route::post('/repuestos/import', [RepuestoController::class, 'import']);

    Route::apiResource('compras', CompraController::class);
    Route::post('/compras/import', [CompraController::class, 'import']);

    Route::apiResource('encuestas', EncuestaController::class);

    Route::apiResource('turnos', TurnoController::class)->except(['show']);
    Route::get('/turnos/disponibilidad', [TurnoController::class, 'disponibilidad']);
    Route::patch('/turnos/{turno}/estado', [TurnoController::class, 'cambiarEstado']);
    Route::post('/turnos/{turno}/crear-orden', [TurnoController::class, 'crearOrden']);
    Route::post('/turnos/import', [TurnoController::class, 'import']);

    // Same fix as proveedores: "ordenes" auto-singularizes to "{ordene}",
    // not "{orden}" — force the correct parameter name.
    Route::apiResource('ordenes', OrdenTrabajoController::class)->except(['show'])->parameters(['ordenes' => 'orden']);
    Route::get('/ordenes/{orden}', [OrdenTrabajoController::class, 'show']);
    Route::patch('/ordenes/{orden}/estado', [OrdenTrabajoController::class, 'cambiarEstado']);
    Route::patch('/ordenes/{orden}/items/{item}', [OrdenTrabajoController::class, 'marcarItem']);

    // Same fix as proveedores/ordenes: "presupuestos" auto-singularizes to
    // "{presupuestoe}" — force the correct parameter name.
    Route::apiResource('presupuestos', PresupuestoController::class)->parameters(['presupuestos' => 'presupuesto']);
    Route::post('/presupuestos/{presupuesto}/convertir', [PresupuestoController::class, 'convertir']);

    Route::get('/usuarios/opciones', [UserController::class, 'opciones']);

    Route::middleware('role:admin')->group(function () {
        Route::put('/configuracion', [ConfiguracionController::class, 'update']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::post('/users/import', [UserController::class, 'import']);
    });
});
