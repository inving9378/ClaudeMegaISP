<?php

// Administration\User\UserController migrado a App\Modules\Core\Usuarios (rutas en módulo)
// Mapas controllers (infraestructura física) migrados a App\Modules\Addons\Mapas\Controllers\Mapas (rutas en módulo)
// Maps controllers (sub-namespace Geo) migrados a App\Modules\Addons\Mapas\Controllers\Geo
// Vendors controllers migrados a App\Modules\Addons\Vendedores\Controllers\Vendors (rutas en módulo)
// OLTs controllers migrados a App\Modules\Addons\GestionRed\Controllers\OLTs (rutas en módulo)
// Sellers controllers migrados a App\Modules\Addons\Vendedores\Controllers\Sellers (rutas en módulo)
// Imports de Module/Setting movidos a app/Modules/Core/Configuracion/routes.php
use App\Http\Controllers\RegisterVendorController;
use App\Http\Controllers\Module\Ventas\CatalogosVentasController;
use App\Models\TaskNotification;
use App\Notifications\StandardNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InternetConsumptionRadiusController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

/*
 * Rutas modulares
 * ---------------
 * Cada módulo bajo app/Modules/{Core,Addons}/<Slug>/routes.php se carga
 * automáticamente desde su ModuleServiceProvider (registrado por AppServiceProvider).
 * No es necesario incluirlas aquí. Las rutas globales legacy permanecen abajo
 * hasta que cada módulo sea migrado en PRs posteriores.
 */

// Auth::routes() reemplazado por app/Modules/Core/Auth/routes.php
// (registra los mismos 9 endpoints + nombres login/logout/register/password.*)
//Language Translation

// Vista para usuarios autenticados sin módulos accesibles
Route::middleware(['auth'])->get('/sin-modulos', function () {
    return view('meganet.pages.sin-modulos');
})->name('sin-modulos');

// Token CSRF fresco para pestañas cuyo token se volvió stale tras un
// login/logout en otra pestaña (fix 419 multi-pestaña). Middleware SOLO 'web'
// (sin 'auth'): sirve a invitado (form de login) y a autenticado (logout/axios)
// con un solo endpoint. Es su propósito que sea accesible sin login — el token
// CSRF no es secreto (protege contra cross-site, y same-origin impide la lectura
// cross-origin); devuelve el token de la sesión que hace la petición, ya visible
// en el <meta> de cada página. throttle por higiene (GET idempotente). GET =
// nunca puede dar 419.
Route::middleware(['web', 'throttle:60,1'])->get('/csrf-refresh', function () {
    return response()->json(['token' => csrf_token()]);
})->name('csrf.refresh');

Route::group(['middleware' => ['auth']], function () {
    Route::group(['middleware' => ['check_route_permission']], function () {
        // Consumo de internet de los clientes: permiso propio `consumo_internet.ver` (#1186).
        Route::prefix('admin/consumo')->group(function () {
            Route::get('/', [InternetConsumptionRadiusController::class, 'index'])
                ->name('consumption.index');
            Route::get('/{username}', [InternetConsumptionRadiusController::class, 'show'])
                ->name('consumption.show');
        });

        // TestScriptController — utilería de debug, 5 rutas CRÍTICAS (item #9991145,
        // Fase 1 de #9991116). Gate: permiso 'sistema.test_script.manage', asignado
        // solo a super-administrator+DESARROLLADOR. 'log-client' (MEDIO) queda fuera
        // de alcance, arriba, sin más gate que 'auth'.
        // #505: log-client también exige permiso (test.script.ejecutar), no solo sesión.
        Route::get('log-client', 'TestScriptController@logClient');
        Route::get('script', 'TestScriptController@script');
        Route::get('information-dev', 'TestScriptController@getInformationDevelopment');
        Route::get('data-client-mikrotik/{id}', 'TestScriptController@getDataToMikrotikByClientId');
        Route::get('data-client-mikrotik-by-ip', 'TestScriptController@getDataToMikrotikByIp');
        Route::get('libera-ip/{id}', 'TestScriptController@liberaIp');

        Route::group(['namespace' => 'Module'], function () {
            // Module Configuracion migrado a app/Modules/Core/Configuracion/routes.php

            // Module Administracion — TODAS las rutas migradas a módulos:
            //   - dashboard + user/rol/permisos/addresses      -> Core/Usuarios/routes.php
            //   - socios + ift + metotdo-de-pago               -> Core/Configuracion/routes.php
            //   - ubicacion + sucursal + estado + municipio    -> Core/Localizacion/routes.php
            //   - colonia                                       -> Core/Localizacion/routes.php
            //   - activity_log                                  -> Core/Auditoria/routes.php
            //   - document_template + document_type_template    -> Core/Documentos/routes.php
            //   - documentation/* (menu/submenu/content)        -> Core/Documentacion/routes.php

            // Rutas `inventory/*` migradas a app/Modules/Addons/Inventario/routes.php
            // Rutas `sellers/*` migradas a app/Modules/Addons/Vendedores/routes.php

            // Rutas `message/*` migradas a app/Modules/Addons/Mensajes/routes.php

            // Rutas internet/paquetes/voz/custom (Module Plan) migradas a app/Modules/Addons/Planes/routes.php

            // Rutas `tickets/*` migradas a app/Modules/Addons/Tickets/routes.php

            // Module CRM migrado a app/Modules/Core/CRM/routes.php

            // Rutas /helper/* migradas a routes.php de Core/Localizacion y Core/Clientes

            // Módulo de vendedores
            // Rutas `vendedores/*` migradas a app/Modules/Addons/Vendedores/routes.php


            // Rutas `maps/*` (Connections/Devices/KMZ/Layers/Proyects/ServiceBox) migradas
            // a app/Modules/Addons/Mapas/routes.php (sub-namespace Geo)


            // Rutas `olts/*` migradas a app/Modules/Addons/GestionRed/routes.php

            // Rutas `mapas/*` (infraestructura física FTTH) migradas a app/Modules/Addons/Mapas/routes.php

            Route::group(['prefix' => 'red'], function () {

                // Rutas `red/ipv4` y `red/router` migradas a app/Modules/Addons/GestionRed/routes.php
            });

            // Catálogos del motor de ventas (item #9990808, Fase 1 de #9990781).
            // CRUD API por catálogo (modalidades, modos-pago, parametros-reglamento);
            // el slug viaja como default de ruta y resuelve modelo/permisos en el controller.
            Route::prefix('ventas/catalogos')->group(function () {
                foreach (['modalidades', 'modos-pago', 'parametros-reglamento'] as $catalogoVentas) {
                    Route::get("/{$catalogoVentas}", [CatalogosVentasController::class, 'index'])
                        ->defaults('catalogo', $catalogoVentas);
                    Route::post("/{$catalogoVentas}", [CatalogosVentasController::class, 'store'])
                        ->defaults('catalogo', $catalogoVentas);
                    Route::put("/{$catalogoVentas}/{id}", [CatalogosVentasController::class, 'update'])
                        ->defaults('catalogo', $catalogoVentas);
                    Route::delete("/{$catalogoVentas}/{id}", [CatalogosVentasController::class, 'destroy'])
                        ->defaults('catalogo', $catalogoVentas);
                }
            });

            // Rutas `finanzas/*` migradas a app/Modules/Addons/Finanzas/routes.php

            // Rutas `releases/*` migradas a app/Modules/Core/Release/routes.php
            // Rutas `git/*` migradas a app/Modules/Addons/DevTools/routes.php (sub-namespace Git)

            // Rutas `scheduling/*` migradas a app/Modules/Addons/Scheduling/routes.php

            // Rutas Mikrotik globales migradas a app/Modules/Addons/GestionRed/routes.php
        });
    });

    Route::post('/cliente/get-receipt-for-client', 'Utils\ReceiptController@getReceiptForClient')->middleware('check_route_permission');
    Route::post('/get-payment-period', 'Utils\UtilController@getPaymentPeriod');

    // SettingTableController migrado a App\Modules\Core\Configuracion\Controllers\Table
    Route::get('/setting-table/get/{table_id}', [\App\Modules\Core\Configuracion\Controllers\Table\SettingTableController::class, 'get']);
    Route::post('/setting-table/post/{table_id}', [\App\Modules\Core\Configuracion\Controllers\Table\SettingTableController::class, 'store']);

    // Preferencias de vista por usuario (predeterminados de los listados). Como /setting-table:
    // solo sesión, y cada quien lee y escribe lo suyo. Lista cerrada en config/preferencias_vista.php.
    Route::get('/preferencias-vista/{vista}', [\App\Modules\Core\Configuracion\Controllers\Table\PreferenciaVistaController::class, 'show'])
        ->where('vista', '[a-z0-9_]+');
    Route::put('/preferencias-vista/{vista}/{preferencia}', [\App\Modules\Core\Configuracion\Controllers\Table\PreferenciaVistaController::class, 'update'])
        ->where(['vista' => '[a-z0-9_]+', 'preferencia' => '[a-z0-9_]+']);

    // Rutas / , /index y /get-*-card-in-dashboard-c migradas a
    // app/Modules/Core/Dashboard/routes.php
    // Ruta /permissions-auth migrada a app/Modules/Core/Usuarios/routes.php

    Route::post('/user/get-next-user', 'HelperController@getNextUserId');

    Route::post('/get-data/{module}', 'HelperController@getData');
    Route::post('/fields-by-module', 'HelperController@getFieldsByModule');

    Route::post('/fields-by-module-and-relation', 'HelperController@getFieldsByModuleRelation');
    Route::post('/fields-by-module-with-module-requested', 'HelperController@getFieldsByModuleWithModuleRequested');

    Route::post('/fields-by-module/{id}', 'HelperController@getFieldsEditedById');
    Route::post('/fields-by-module/general/edited', 'HelperController@requestGeneralEditedFields');
    Route::post('/columns-by-module', 'HelperController@getColumnsByModule');
    Route::post('/column-expand-by-module', 'HelperController@getColumnDtExpandByModule');
    Route::post('/set-column-expand-by-module', 'HelperController@setColumnDtExpandByModule');
    Route::post('/columns-by-module-except-columns', 'HelperController@getColumnsByModuleExceptColumns');


    Route::post('/all-columns-by-module', 'HelperController@getAllColumnsByModule');
    Route::post('/update-column-by-user', 'HelperController@updateColumnsByUser');


    Route::post('/request-random-password', 'HelperController@getRandomPassword');
    Route::post('/save-random-password', 'HelperController@saveRandomPassword');
    Route::post('/request-generate-user/{username}', 'HelperController@getGenerateUser');
    Route::post('/request-generate-user-exist', 'HelperController@getGenerateUserExist');

    Route::post('/get-options-team', 'HelperController@getOptionsTeam');
    Route::post('/get-options-rol-usuario', 'HelperController@getOptionsRolUsuario');

    Route::post('/get-options-select', 'SearchModelController@search');
    Route::post('/get-options-select/{id}', 'SearchModelController@searchWithoutId');
    Route::post('/get-long-options-select', 'SearchModelController@longOptions');
    Route::post('/get-options-client', 'SearchModelController@longOptionsClient');
    Route::post('/get-options-client-task', 'SearchModelController@longOptionsClientTask');
    Route::post('/get-options-client-prospect', 'SearchModelController@longOptionsClientProspect');

    // Rutas /has-permission-to-view y /all-view-has-permission migradas a app/Modules/Core/Usuarios/routes.php

    Route::group(['prefix' => 'perfil'], function () {
        Route::get('/{id}', 'UserController@show');
        Route::get('/editar/{id}', 'UserController@edit');
        Route::post('/update/{id}', 'UserController@update');
        Route::post('/update-image/{id}', 'UserController@updateImage');
        Route::post('/get-perfil-by-id/{id}', 'UserController@getPerfilById');
    });

    // Self-service: cambio de la PROPIA contraseña (cualquier usuario autenticado,
    // sin check_route_permission). Usa el UserController del módulo Usuarios donde
    // vive PasswordService. Path en inglés para no chocar con el wildcard /perfil/{id}.
    Route::get('/profile/password', [\App\Modules\Core\Usuarios\Controllers\UserController::class, 'showPasswordForm'])->name('profile.password.show');
    Route::post('/profile/change-password', [\App\Modules\Core\Usuarios\Controllers\UserController::class, 'changePassword'])->name('profile.password.change');

    Route::post('/get-user-authenticated', 'HelperController@getUserAuthenticated');

    Route::post('/get-default-value/{date}', 'Utils\DefaultValueController@getDefaultValue');
    Route::post('/get-default-billing-date-for-client', 'Utils\DefaultValueController@getDefaultBillingDateForClient');

    Route::post('/cliente/get-user-for-client', 'Utils\DefaultValueController@getDefaultValueForUserClient')->middleware('check_route_permission');

    Route::post('/crm/send-notification/{id}', 'Utils\NotificationController@sendNotificationCrm');
    Route::post('/get-log-activities/{id}', 'Utils\LogActivityController@getLogActivities');
    Route::get('/get-all-activities', 'Utils\LogActivityController@getAllActivities');
    Route::get('/get-activities-by-user/{id}', 'Utils\LogActivityController@getActivitiesByUser');
    Route::post('/fullcalendar/get-billing-configuration', 'Utils\FullcalendarController@getBillingConfiguration');
    Route::post('/fullcalendar/get-task-events', 'Utils\FullcalendarController@getTaskEvents');

    Route::post('/get-crm-client-if-exist', 'HelperController@getCrmClientIfExist');
    Route::post('/save-or-delete-default-value', 'SharedDefaultValues@saveOrDeleteDefaultValue');
    Route::post('/get-default-fields-value', 'SharedDefaultValues@getDefaultFieldsValue');

    // ConfigAppLayoutController routes movidas a app/Modules/Core/Layout/routes.php
    Route::get('/read-all-notifications', 'Utils\NotificationController@readAll');
    Route::get('/read-notification/{id}', 'Utils\NotificationController@readNotification');
    // #9990615 — conteo read-only para el poller del badge de la campana.
    Route::get('/notifications/count', 'Utils\NotificationController@count');

    // Bloque /statics/* migrado a app/Modules/Core/Dashboard/routes.php
});

// Ruta /home (named 'home') migrada a app/Modules/Core/Dashboard/routes.php

Route::group(['prefix' => '/register-vendor'], function () {
    Route::get('', [RegisterVendorController::class, 'index'])->name('register-vendor.index');
});

Route::get('/notification-email', function () {
    $n = TaskNotification::find(1);
    return (new StandardNotification($n, ['email'], ['title' => 'usted tiene asignada una nueva tarea', 'url' => '/scheduling/task/editar/' . $n->task_id]))
        ->toMail($n->user);
});

// JARVIS — chat IA flotante (robotsito). Consulta datos con los permisos del usuario y prepara
// cambios que el usuario confirma (App\Services\Asistente).
// Antes esta ruta estaba atrapada como código muerto dentro del closure de /notification-email.
// #636: segunda capa además del @can('usar-ia-chat') del layout — evita que un
// usuario sin el permiso llame el endpoint directo aunque el widget no se le renderice.
Route::post('/ia/chat', [\App\Http\Controllers\IA\IAChatController::class, 'chat'])
    ->middleware(['auth', 'can:usar-ia-chat'])
    ->name('ia.chat');

// Sugerencias dinámicas del chat flotante (#9 Fase 3): derivadas de example_intents de
// los módulos activos, en vez de hardcodearlas en el frontend.
Route::get('/ia/suggestions', [\App\Http\Controllers\IA\IAChatController::class, 'suggestions'])
    ->middleware(['auth', 'can:usar-ia-chat'])
    ->name('ia.suggestions');

// JARVIS (robotsito): memoria persistente por usuario + cambios que solo aplica el "sí" del usuario.
Route::middleware(['auth', 'can:usar-ia-chat'])->prefix('/ia/asistente')->group(function () {
    Route::get('/conversacion', [\App\Http\Controllers\IA\IAChatController::class, 'conversacion'])->name('ia.asistente.conversacion');
    Route::get('/historial', [\App\Http\Controllers\IA\IAChatController::class, 'historial'])->name('ia.asistente.historial');
    Route::get('/historial/{id}', [\App\Http\Controllers\IA\IAChatController::class, 'historialVer'])->whereNumber('id')->name('ia.asistente.historial.ver');
    Route::post('/nueva', [\App\Http\Controllers\IA\IAChatController::class, 'nueva'])->name('ia.asistente.nueva');
    Route::post('/acciones/{id}/confirmar', [\App\Http\Controllers\IA\IAChatController::class, 'confirmar'])->whereNumber('id')->name('ia.asistente.confirmar');
    Route::post('/acciones/{id}/cancelar', [\App\Http\Controllers\IA\IAChatController::class, 'cancelar'])->whereNumber('id')->name('ia.asistente.cancelar');
    // Archivos del chat (fotos, PDF, Excel, Word, video, audio): se suben en partes y se borran solos.
    Route::post('/adjuntos', [\App\Http\Controllers\IA\IAChatController::class, 'subirAdjunto'])->name('ia.asistente.adjuntos.subir');
    Route::get('/adjuntos/{id}/ver', [\App\Http\Controllers\IA\IAChatController::class, 'verAdjunto'])->whereNumber('id')->name('ia.asistente.adjuntos.ver');
    Route::get('/adjuntos/{id}/descargar', [\App\Http\Controllers\IA\IAChatController::class, 'descargarAdjunto'])->whereNumber('id')->name('ia.asistente.adjuntos.descargar');
    Route::delete('/adjuntos/{id}', [\App\Http\Controllers\IA\IAChatController::class, 'quitarAdjunto'])->whereNumber('id')->name('ia.asistente.adjuntos.quitar');
});

// ── IPv6 1.7a (item #999, épica #811 → #951/#950) — pantalla standalone de
// configuración IPv6 (routers registrados, detección de versión, mapeo de
// zonas, vista previa del plan de direccionamiento). SOLO LECTURA hacia el
// router. NO depende de #949 (módulo/permisos/tabla ipv6_despliegues, aún sin
// ejecutar). Precedente EXACTO: app/Modules/Addons/Payments/routes.php
// (bloque extraccion-comprobante) — gateada por ROL, fuera de
// check_route_permission.
Route::middleware(['web', 'auth', 'role:super-administrator|DESARROLLADOR'])
    ->prefix('red/ipv6-config')
    ->name('red.ipv6-config.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Network\Ipv6ConfigController::class, 'index'])->name('index');
        Route::get('/routers', [\App\Http\Controllers\Network\Ipv6ConfigController::class, 'routers'])->name('routers');
        Route::post('/detectar-version', [\App\Http\Controllers\Network\Ipv6ConfigController::class, 'detectarVersion'])->name('detectar-version');
        Route::post('/mapear-zonas', [\App\Http\Controllers\Network\Ipv6ConfigController::class, 'mapearZonas'])->name('mapear-zonas');
        Route::post('/vista-previa', [\App\Http\Controllers\Network\Ipv6ConfigController::class, 'vistaPrevia'])->name('vista-previa');
        // IPv6 Fase 5.3b (item #1070, épica #1033) — pantalla del simulador de
        // renumeración (4 fases RFC4192), SOLO para revisión de Irving. Reusa
        // vista-previa (arriba) para la fase A; las fases B/C/D se generan
        // client-side, sin endpoint nuevo. NUNCA ejecuta nada contra el router.
        Route::get('/simulador', [\App\Http\Controllers\Network\Ipv6ConfigController::class, 'simulador'])->name('simulador');
    });

// Supervisión S1c (#1877): catálogo de áreas y asignación a supervisores (permiso supervision.areas.editar).
Route::middleware(['auth', 'check_route_permission'])->prefix('supervision/areas')->group(function () {
    $c = \App\Http\Controllers\Module\Supervision\SupervisionAreasController::class;
    Route::get('/', [$c, 'index'])->name('supervision.areas.index');
    Route::post('/', [$c, 'store'])->name('supervision.areas.store');
    Route::post('/{id}', [$c, 'update'])->whereNumber('id')->name('supervision.areas.update');
    Route::post('/supervisor/{supervisor}/asignar', [$c, 'asignar'])->whereNumber('supervisor')->name('supervision.areas.asignar');
    Route::post('/supervisor/{supervisor}/quitar/{area}', [$c, 'quitar'])->whereNumber(['supervisor', 'area'])->name('supervision.areas.quitar');
});
