<?php

use App\Modules\Addons\MegaFamilia\Controllers\AlertasController;
use App\Modules\Addons\MegaFamilia\Controllers\ConductorApiController;
use App\Modules\Addons\MegaFamilia\Controllers\ClienteFlotasApiController;
use App\Modules\Addons\MegaFamilia\Controllers\ApiController;
use App\Modules\Addons\MegaFamilia\Controllers\AppVersionController;
use App\Modules\Addons\MegaFamilia\Controllers\AuditoriaController;
use App\Modules\Addons\MegaFamilia\Controllers\ClientesController;
use App\Modules\Addons\MegaFamilia\Controllers\ConfiguracionController;
use App\Modules\Addons\MegaFamilia\Controllers\DashboardController;
use App\Modules\Addons\MegaFamilia\Controllers\DispositivosController;
use App\Modules\Addons\MegaFamilia\Controllers\GeofencesController;
use App\Modules\Addons\MegaFamilia\Controllers\IngresosController;
use App\Modules\Addons\MegaFamilia\Controllers\LicenciasController;
use App\Modules\Addons\MegaFamilia\Controllers\MikrotikController;
use App\Modules\Addons\MegaFamilia\Controllers\NotificacionesController;
use App\Modules\Addons\MegaFamilia\Controllers\PerfilesController;
use App\Modules\Addons\MegaFamilia\Controllers\PlanesController;
use App\Modules\Addons\MegaFamilia\Controllers\ReportesController;
use App\Modules\Addons\MegaFamilia\Controllers\SolicitudesController;
use App\Modules\Addons\MegaFamilia\Controllers\SoporteController;
use App\Modules\Addons\MegaFamilia\Controllers\TareasController;
use App\Modules\Addons\MegaFamilia\Controllers\TerminosController;
use App\Modules\Addons\MegaFamilia\Controllers\UbicacionesController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas del módulo addon-megafamilia.
 *
 * - UI web bajo /megafamilia (web + auth + permission por sección).
 * - API mobile bajo /api/megafamilia (sanctum).
 *
 * `web` es necesario en el grupo principal porque loadRoutesFrom no
 * aplica el grupo `web` automáticamente — ver
 * memory/feedback_module_routes_web_middleware.md.
 */

// ---------------------------------------------------------------------------
// PÚBLICAS (sin auth) — distribución de APK
// ---------------------------------------------------------------------------

Route::middleware('web')->group(function () {
    // Página standalone de descarga
    Route::get('/megafamilia/descargar', [AppVersionController::class, 'downloadPage'])
        ->name('megafamilia.descargar');

    // Endpoints mobile públicos (sin sanctum) — la app consulta antes de loguear
    Route::prefix('api/megafamilia/mobile')->group(function () {
        Route::get('/check-update', [AppVersionController::class, 'checkUpdate']);
        Route::get('/download/{id}', [AppVersionController::class, 'download'])->whereNumber('id');
    });
});

// ---------------------------------------------------------------------------
// UI WEB
// ---------------------------------------------------------------------------

Route::middleware(['web', 'auth'])->prefix('megafamilia')->group(function () {

    // ----- Sólo admin (permission: megafamilia_admin) -----
    Route::middleware('permission:megafamilia_admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('megafamilia.index');
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        Route::prefix('clientes')->group(function () {
            Route::get('/', [ClientesController::class, 'index']);
            Route::get('/data', [ClientesController::class, 'data']);
            Route::get('/{id}', [ClientesController::class, 'show'])->whereNumber('id');
            Route::post('/{id}/activate', [ClientesController::class, 'activate'])->whereNumber('id');
            Route::post('/{id}/suspend', [ClientesController::class, 'suspend'])->whereNumber('id');
            Route::post('/{id}/cancel', [ClientesController::class, 'cancel'])->whereNumber('id');
            Route::post('/{id}/change-plan', [ClientesController::class, 'changePlan'])->whereNumber('id');
        });

        Route::prefix('licencias')->group(function () {
            Route::get('/', [LicenciasController::class, 'index']);
            Route::get('/data', [LicenciasController::class, 'data']);
            Route::get('/plans', [LicenciasController::class, 'plans']);
            Route::get('/accounts', [LicenciasController::class, 'accounts']);
            Route::post('/', [LicenciasController::class, 'store']);
            Route::post('/{id}/renew', [LicenciasController::class, 'renew'])->whereNumber('id');
            Route::post('/{id}/suspend', [LicenciasController::class, 'suspend'])->whereNumber('id');
            Route::post('/{id}/reactivate', [LicenciasController::class, 'reactivate'])->whereNumber('id');
        });

        Route::prefix('planes')->group(function () {
            Route::get('/', [PlanesController::class, 'index']);
            Route::get('/data', [PlanesController::class, 'data']);
            Route::post('/', [PlanesController::class, 'store']);
            Route::put('/{id}', [PlanesController::class, 'update'])->whereNumber('id');
            Route::delete('/{id}', [PlanesController::class, 'destroy'])->whereNumber('id');
            Route::post('/{id}/toggle', [PlanesController::class, 'toggle'])->whereNumber('id');
            // Backwards-compat: POST /{id} también actualiza (vue legacy lo usaba).
            Route::post('/{id}', [PlanesController::class, 'update'])->whereNumber('id');
        });

        Route::prefix('ingresos')->group(function () {
            Route::get('/', [IngresosController::class, 'index']);
            Route::get('/data', [IngresosController::class, 'data']);
            Route::get('/export', [IngresosController::class, 'export']);
        });

        Route::prefix('notificaciones')->group(function () {
            Route::get('/', [NotificacionesController::class, 'index']);
            Route::get('/history', [NotificacionesController::class, 'history']);
            Route::get('/targets', [NotificacionesController::class, 'targets']);
            Route::post('/estimate', [NotificacionesController::class, 'estimateRecipients']);
            Route::post('/send', [NotificacionesController::class, 'send']);
            Route::get('/{id}', [NotificacionesController::class, 'show'])->whereNumber('id');
        });

        Route::prefix('configuracion')->group(function () {
            Route::get('/', [ConfiguracionController::class, 'index']);
            Route::get('/get', [ConfiguracionController::class, 'get']);
            Route::post('/update', [ConfiguracionController::class, 'update']);
            Route::post('/test-fcm', [ConfiguracionController::class, 'testFcm']);
        });

        Route::prefix('app-versions')->group(function () {
            Route::get('/', [AppVersionController::class, 'index']);
            Route::post('/', [AppVersionController::class, 'store']);
            Route::post('/{id}/activate', [AppVersionController::class, 'activate'])->whereNumber('id');
            Route::delete('/{id}', [AppVersionController::class, 'destroy'])->whereNumber('id');
        });

        Route::prefix('terminos')->group(function () {
            Route::get('/', [TerminosController::class, 'index']);
            Route::get('/data', [TerminosController::class, 'data']);
            Route::get('/history', [TerminosController::class, 'history']);
            Route::get('/acceptances', [TerminosController::class, 'acceptances']);
            Route::post('/', [TerminosController::class, 'store']);
            Route::post('/draft', [TerminosController::class, 'draft']);
            Route::get('/{version}', [TerminosController::class, 'show'])->whereNumber('version');
        });

        Route::prefix('auditoria')->group(function () {
            Route::get('/', [AuditoriaController::class, 'index']);
            Route::get('/data', [AuditoriaController::class, 'data']);
            Route::get('/export', [AuditoriaController::class, 'export']);
        });

        Route::prefix('mikrotik')->group(function () {
            Route::get('/', [MikrotikController::class, 'index']);
            Route::get('/get', [MikrotikController::class, 'get']);
            Route::get('/routers', [MikrotikController::class, 'routers']);
            Route::get('/address-list', [MikrotikController::class, 'addressList']);
            Route::post('/update', [MikrotikController::class, 'update']);
            Route::post('/test', [MikrotikController::class, 'testConnection']);
            Route::post('/sync', [MikrotikController::class, 'sync']);
            Route::post('/pause/{profileId}', [MikrotikController::class, 'pauseProfile'])->whereNumber('profileId');
            Route::post('/resume/{profileId}', [MikrotikController::class, 'resumeProfile'])->whereNumber('profileId');
        });
    });

    // ----- Admin + soporte (permission: megafamilia_support OR megafamilia_admin) -----
    Route::middleware('permission:megafamilia_admin|megafamilia_support')->group(function () {
        // Pestaña en la ficha de cliente ISP (infra de ficha extensible — roadmap #5)
        Route::get('clientes/por-cliente-isp/{clientIspId}', [ClientesController::class, 'porClienteIsp'])
            ->whereNumber('clientIspId');

        Route::prefix('alertas')->group(function () {
            Route::get('/', [AlertasController::class, 'index']);
            Route::get('/data', [AlertasController::class, 'data']);
            Route::post('/all-read', [AlertasController::class, 'markAllRead']);
            Route::get('/{id}', [AlertasController::class, 'show'])->whereNumber('id');
            Route::post('/{id}/read', [AlertasController::class, 'markRead'])->whereNumber('id');
            Route::post('/{id}/notify-parent', [AlertasController::class, 'notifyParent'])->whereNumber('id');
        });

        Route::prefix('solicitudes')->group(function () {
            Route::get('/', [SolicitudesController::class, 'index']);
            Route::get('/data', [SolicitudesController::class, 'data']);
            Route::post('/{id}/approve', [SolicitudesController::class, 'approve'])->whereNumber('id');
            Route::post('/{id}/reject', [SolicitudesController::class, 'reject'])->whereNumber('id');
        });

        Route::prefix('dispositivos')->group(function () {
            Route::get('/', [DispositivosController::class, 'index']);
            Route::get('/data', [DispositivosController::class, 'data']);
            Route::get('/{id}', [DispositivosController::class, 'show'])->whereNumber('id');
            Route::delete('/{id}', [DispositivosController::class, 'unlink'])->whereNumber('id');
            Route::post('/{id}/ping', [DispositivosController::class, 'ping'])->whereNumber('id');
            Route::post('/{id}/force-logout', [DispositivosController::class, 'forceLogout'])->whereNumber('id');
        });

        Route::prefix('ubicaciones')->group(function () {
            Route::get('/', [UbicacionesController::class, 'index']);
            Route::get('/latest', [UbicacionesController::class, 'latest']);
            Route::get('/profiles', [UbicacionesController::class, 'profiles']);
            Route::get('/history/{profileId}', [UbicacionesController::class, 'history'])->whereNumber('profileId');
        });

        Route::prefix('geofences')->group(function () {
            Route::get('/', [GeofencesController::class, 'index']);
            Route::get('/data', [GeofencesController::class, 'data']);
            Route::post('/', [GeofencesController::class, 'store']);
            Route::put('/{id}', [GeofencesController::class, 'update'])->whereNumber('id');
            Route::delete('/{id}', [GeofencesController::class, 'destroy'])->whereNumber('id');
            Route::post('/{id}/toggle', [GeofencesController::class, 'toggle'])->whereNumber('id');
        });

        Route::prefix('soporte')->group(function () {
            Route::get('/', [SoporteController::class, 'index']);
            Route::get('/data', [SoporteController::class, 'data']);
            Route::get('/technicians', [SoporteController::class, 'technicians']);
            Route::post('/', [SoporteController::class, 'store']);
            Route::get('/{id}', [SoporteController::class, 'show'])->whereNumber('id');
            Route::post('/{id}/respond', [SoporteController::class, 'respond'])->whereNumber('id');
            Route::post('/{id}/status', [SoporteController::class, 'updateStatus'])->whereNumber('id');
            Route::post('/{id}/assign', [SoporteController::class, 'assign'])->whereNumber('id');
        });
    });

    // ----- Cliente final (solo auth, sin permission extra) -----
    Route::prefix('perfiles')->group(function () {
        Route::get('/', [PerfilesController::class, 'index']);
        Route::get('/data', [PerfilesController::class, 'data']);
        Route::get('/{id}', [PerfilesController::class, 'show'])->whereNumber('id');
        Route::post('/', [PerfilesController::class, 'store']);
        Route::put('/{id}', [PerfilesController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [PerfilesController::class, 'destroy'])->whereNumber('id');
    });

    Route::prefix('tareas')->group(function () {
        Route::get('/', [TareasController::class, 'index']);
        Route::get('/data', [TareasController::class, 'data']);
        Route::post('/', [TareasController::class, 'store']);
        Route::post('/{id}/approve', [TareasController::class, 'approve'])->whereNumber('id');
        Route::post('/{id}/reject', [TareasController::class, 'reject'])->whereNumber('id');
        Route::delete('/{id}', [TareasController::class, 'destroy'])->whereNumber('id');
    });

    Route::prefix('reportes')->group(function () {
        Route::get('/', [ReportesController::class, 'index']);
        Route::get('/data', [ReportesController::class, 'data']);
        Route::get('/profiles', [ReportesController::class, 'profiles']);
        Route::get('/export', [ReportesController::class, 'export']);
    });
});

// #1732 — foto/firma de cierre de órdenes: solo con sesión y permiso (antes por /storage sin login).
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/tareas/{id}/cierre/foto/{archivo}', [\App\Modules\Addons\MegaFamilia\Controllers\CierreFotoController::class, 'ver'])
    ->whereNumber('id')
    ->name('megafamilia.cierre.foto');

// ---------------------------------------------------------------------------
// API MOBILE
// ---------------------------------------------------------------------------

Route::prefix('api/megafamilia')->middleware(['log_api_mobile', 'force_json'])->group(function () {
    // Public: login → returns sanctum token
    Route::post('/auth/login', [ApiController::class, 'login']);

    // Public: OTP por SMS (#496) — aparte de /auth/login, la app aún no lo usa.
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/auth/otp/enviar', [ApiController::class, 'otpEnviar']);
        Route::post('/auth/otp/verificar', [ApiController::class, 'otpVerificar']);
    });

    // Public: OTA — la app revisa esto al abrir y se autoactualiza
    Route::get('/app-version', [ApiController::class, 'appVersion']);

    // Public: vinculación de dispositivo hijo — el link_token (de un solo
    // uso, expira en 15 min) es la credencial, el dispositivo hijo aún no
    // tiene sesión (item #29).
    Route::post('/devices/link', [ApiController::class, 'linkDevice']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/account', [ApiController::class, 'account']);

        // Polling barato de "algo cambió" (item #26) — ver syncStatus().
        Route::get('/sync-status', [ApiController::class, 'syncStatus']);

        // Cliente dashboard (mobile home)
        Route::get('/servicio', [ApiController::class, 'servicio']);
        Route::get('/tickets', [ApiController::class, 'tickets']);
        Route::post('/tickets', [ApiController::class, 'storeTicket']);
        Route::get('/tickets/{id}', [ApiController::class, 'ticketDetail'])->whereNumber('id');
        Route::post('/tickets/{id}/attachment', [ApiController::class, 'attachTicketPhoto'])->whereNumber('id');
        Route::post('/tickets/{id}/rate', [ApiController::class, 'rateTicket'])->whereNumber('id');
        Route::get('/profile', [ApiController::class, 'profile']);
        Route::get('/facturas', [ApiController::class, 'facturas']);
        Route::get('/pagos', [ApiController::class, 'pagos']);
        Route::post('/pagos', [ApiController::class, 'crearPago']);
        Route::get('/pagos/{id}/pdf', [ApiController::class, 'pagoPdf'])->whereNumber('id');

        // Transferencia bancaria: CLABE de la empresa + reporte del cliente (item roadmap #24)
        Route::get('/payments/clabe', [ApiController::class, 'paymentsClabe']);
        Route::post('/payments/notify-transfer', [ApiController::class, 'notifyTransfer']);

        Route::get('/profiles', [ApiController::class, 'profiles']);
        Route::post('/profiles', [ApiController::class, 'storeProfile']);
        Route::get('/profiles/{id}', [ApiController::class, 'profileDetail'])->whereNumber('id');
        Route::get('/profiles/{id}/devices', [ApiController::class, 'profileDevices'])->whereNumber('id');
        Route::post('/profiles/{id}/invite', [ApiController::class, 'inviteDevice'])->whereNumber('id');
        Route::put('/profiles/{id}/pin', [ApiController::class, 'setProfilePin'])->whereNumber('id');
        Route::get('/profiles/{id}/tasks', [ApiController::class, 'profileTasks'])->whereNumber('id');
        Route::get('/profiles/{id}/location', [ApiController::class, 'profileLocation'])->whereNumber('id');

        Route::get('/devices/{id}/rules', [ApiController::class, 'deviceRules'])->whereNumber('id');
        Route::put('/devices/{id}/rules', [ApiController::class, 'updateDeviceRules'])->whereNumber('id');
        Route::put('/devices/{id}/fcm-token', [ApiController::class, 'updateDeviceFcmToken'])->whereNumber('id');
        Route::post('/devices/{id}/verify-pin', [ApiController::class, 'verifyDevicePin'])->whereNumber('id')->middleware('throttle:10,1');

        // Geocercas del Panel del Padre (item roadmap #32), scoped por perfil.
        Route::get('/profiles/{id}/geofences', [ApiController::class, 'profileGeofences'])->whereNumber('id');
        Route::post('/profiles/{id}/geofences', [ApiController::class, 'storeProfileGeofence'])->whereNumber('id');
        // Apps permitidas del hijo, scoped por perfil (item #703).
        Route::get('/profiles/{id}/apps', [ApiController::class, 'profileApps'])->whereNumber('id');
        Route::put('/profiles/{id}/apps', [ApiController::class, 'updateProfileApps'])->whereNumber('id');
        Route::put('/geofences/{id}', [ApiController::class, 'updateProfileGeofence'])->whereNumber('id');
        Route::delete('/geofences/{id}', [ApiController::class, 'destroyProfileGeofence'])->whereNumber('id');

        Route::post('/tasks/{id}/complete', [ApiController::class, 'completeTask'])->whereNumber('id');

        Route::get('/tecnico/ordenes', [ApiController::class, 'tecnicoOrdenes']);
        Route::put('/tecnico/ordenes/{id}', [ApiController::class, 'updateTecnicoOrden'])->whereNumber('id');

        Route::get('/hijo/tareas', [ApiController::class, 'hijoTareas']);
        Route::post('/hijo/tareas/{id}/completar', [ApiController::class, 'completeTask'])->whereNumber('id');
        Route::get('/hijo/logros', [ApiController::class, 'hijoLogros']);
        Route::get('/hijo/apps-permitidas', [ApiController::class, 'hijoAppsPermitidas']);
        Route::post('/hijo/solicitudes', [ApiController::class, 'hijoStoreRequest']);

        Route::post('/requests', [ApiController::class, 'storeRequest']);
        Route::get('/requests/pending', [ApiController::class, 'pendingRequests']);
        Route::post('/requests/{id}/respond', [ApiController::class, 'respondRequest'])->whereNumber('id');

        Route::post('/locations', [ApiController::class, 'reportLocation']);

        // ── Embajadores Meganet ──────────────────────────────────────────
        Route::prefix('embajadores')->group(function () {
            Route::get('/red',             [ApiController::class, 'embajadorRed']);
            Route::get('/comisiones',      [ApiController::class, 'embajadorComisiones']);
            Route::get('/recompensas',     [ApiController::class, 'embajadorRecompensas']);
            Route::post('/recompensas/{id}/aplicar', [ApiController::class, 'embajadorAplicarRecompensa'])->whereNumber('id');
            Route::get('/notifications-log', [ApiController::class, 'embajadorNotificationsLog']);
            Route::post('/share-masivo',   [ApiController::class, 'embajadorShareMasivo']);
            // prospects (import antes del {id} para evitar colisión de rutas)
            Route::post('/prospects/import', [ApiController::class, 'embajadorImportProspectos']);
            Route::get('/prospects',       [ApiController::class, 'embajadorProspectos']);
            Route::post('/prospects',      [ApiController::class, 'embajadorStoreProspecto']);
            Route::get('/prospects/{id}',  [ApiController::class, 'embajadorGetProspecto'])->whereNumber('id');
            Route::put('/prospects/{id}',  [ApiController::class, 'embajadorUpdateProspecto'])->whereNumber('id');
            Route::delete('/prospects/{id}', [ApiController::class, 'embajadorDeleteProspecto'])->whereNumber('id');
            Route::get('/prospects/{id}/followups',  [ApiController::class, 'embajadorFollowups'])->whereNumber('id');
            Route::post('/prospects/{id}/followups', [ApiController::class, 'embajadorAddFollowup'])->whereNumber('id');
        });

        // ── Flotas — Conductor (vista del vehículo asignado) ─────────────
        Route::middleware('role:conductor|role:super-administrator|role:DESARROLLADOR')
            ->prefix('conductor')
            ->group(function () {
                Route::get('/vehiculo',               [ConductorApiController::class, 'vehiculo']);
                Route::get('/posicion-actual',        [ConductorApiController::class, 'posicionActual']);
                Route::get('/historial-posiciones',   [ConductorApiController::class, 'historialPosiciones']);
                Route::get('/geocercas',              [ConductorApiController::class, 'geocercas']);
                Route::get('/eventos-geocerca',       [ConductorApiController::class, 'eventosGeocerca']);
                Route::get('/documentos',             [ConductorApiController::class, 'documentos']);
                Route::get('/mantenimientos',         [ConductorApiController::class, 'mantenimientos']);
                Route::post('/posicion',              [ConductorApiController::class, 'reportarPosicion']);
            });

        // ── Flotas — Cliente dueño (vista multi-vehículo) ────────────────
        Route::prefix('cliente/flotas')->group(function () {
            Route::get('/tiene-flotas',                                     [ClienteFlotasApiController::class, 'tieneFlotas']);
            Route::get('/vehiculos',                                        [ClienteFlotasApiController::class, 'vehiculos']);
            Route::get('/vehiculos/{id}',                                   [ClienteFlotasApiController::class, 'vehiculoDetalle'])->whereNumber('id');
            Route::get('/vehiculos/{id}/historial-posiciones',              [ClienteFlotasApiController::class, 'historialPosiciones'])->whereNumber('id');
            Route::get('/vehiculos/{id}/eventos-geocerca',                  [ClienteFlotasApiController::class, 'eventosGeocerca'])->whereNumber('id');
            Route::get('/vehiculos/{id}/documentos',                        [ClienteFlotasApiController::class, 'documentos'])->whereNumber('id');
            Route::get('/vehiculos/{id}/mantenimientos',                    [ClienteFlotasApiController::class, 'mantenimientos'])->whereNumber('id');
            Route::get('/geocercas',                                        [ClienteFlotasApiController::class, 'geocercas']);
            Route::get('/resumen',                                          [ClienteFlotasApiController::class, 'resumen']);
            Route::get('/plan',                                             [ClienteFlotasApiController::class, 'plan']);
        });
    });
});
