<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EncuestaController;
use App\Http\Controllers\MovimientoCajaController;
use App\Http\Controllers\MarcaController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\ModeloController;
use App\Http\Controllers\OrdenTrabajoController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RepuestoController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\SuperadminTallerController;
use App\Http\Controllers\SuscripcionController;
use App\Http\Controllers\TurnoController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehiculoController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');

// Tenant resolved from ?taller=<slug>, falling back to the pre-multi-tenant
// "legacy" taller when absent so old booking links/QR codes keep working.
Route::middleware('taller.publico')->group(function () {
    Route::get('/publico/perfil', [ConfiguracionController::class, 'publico']);
    Route::get('/publico/servicios', [ServicioController::class, 'publicos']);
    Route::get('/publico/marcas', [MarcaController::class, 'publicos']);
    Route::get('/publico/modelos', [ModeloController::class, 'publicos']);
    Route::get('/publico/turnos/disponibilidad', [TurnoController::class, 'disponibilidadPublica']);
    Route::post('/publico/turnos', [TurnoController::class, 'storePublico']);
});

// Endpoint de prueba/uso directo (no es el que pega Meta): sin un payload de
// Meta no hay phone_number_id para rutear solo, así que toma el taller de
// ?taller=<slug> igual que el resto de /publico/*, cayendo a "legacy" si no
// se manda ninguno.
Route::middleware(['whatsapp.secret', 'taller.publico'])->group(function () {
    Route::post('/publico/whatsapp', [WhatsAppController::class, 'mensaje']);
    Route::get('/publico/whatsapp/horarios', [WhatsAppController::class, 'horarios']);
});

Route::get('/publico/whatsapp/webhook', [WhatsAppWebhookController::class, 'verificar']);
// Acá sí llega el payload real de Meta: recibir() resuelve el taller por
// mensaje según el phone_number_id de metadata, no hace falta taller.publico.
Route::post('/publico/whatsapp/webhook', [WhatsAppWebhookController::class, 'recibir'])->middleware('whatsapp.hub');

Route::post('/webhooks/mercadopago', [MercadoPagoWebhookController::class, 'recibir'])->middleware('mercadopago.webhook');

Route::middleware('auth:sanctum')->group(function () {
    // Must work before a taller is chosen — /auth/me is what drives the
    // frontend's post-login taller switcher in the first place.
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::put('/auth/password', [AuthController::class, 'updatePassword']);

    // Cruza todos los tenants a propósito — no vive bajo el middleware
    // 'taller' porque un superadmin no pertenece a ningún taller en particular.
    Route::middleware('superadmin')->group(function () {
        Route::get('/superadmin/talleres', [SuperadminTallerController::class, 'index']);
        Route::patch('/superadmin/talleres/{taller}/toggle-activo', [SuperadminTallerController::class, 'toggleActivo']);
    });

    Route::middleware('taller')->group(function () {
        Route::get('/configuracion', [ConfiguracionController::class, 'show']);

        Route::get('/suscripcion/estado', [SuscripcionController::class, 'estado']);
        Route::post('/suscripcion/checkout', [SuscripcionController::class, 'checkout']);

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
});
