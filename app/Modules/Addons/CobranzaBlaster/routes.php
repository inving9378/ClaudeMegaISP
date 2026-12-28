<?php

use App\Modules\Addons\CobranzaBlaster\Controllers\CampanaController;
use App\Modules\Addons\CobranzaBlaster\Controllers\DashboardController;
use App\Modules\Addons\CobranzaBlaster\Controllers\SandboxController;
use App\Modules\Addons\CobranzaBlaster\Controllers\VoipConfiguracionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('cobranza')->group(function () {

    // ── Dashboard de campañas: estadísticas por campaña y rango de fechas (4-dic) ──
    Route::get('/dashboard',          [DashboardController::class, 'index'])
        ->name('cobranza.dashboard.index');
    Route::get('/dashboard/data',     [DashboardController::class, 'data'])
        ->name('cobranza.dashboard.data');
    Route::get('/dashboard/llamadas', [DashboardController::class, 'llamadas'])
        ->name('cobranza.dashboard.llamadas');
    // 6-dic: los clientes (contestaron / no contestaron) y la página de cada campaña (se abre aparte)
    Route::get('/dashboard/clientes', [DashboardController::class, 'clientes'])
        ->name('cobranza.dashboard.clientes');
    Route::get('/campanas/{id}/ver',  [DashboardController::class, 'campana'])
        ->whereNumber('id')
        ->name('cobranza.campanas.ver');

    // ── Campañas — vistas ──────────────────────────────────────────────────────
    Route::get('/', [CampanaController::class, 'index'])
        ->name('cobranza.index');

    Route::get('/campanas', [CampanaController::class, 'index'])
        ->name('cobranza.campanas.index');

    // ── Campañas — JSON ────────────────────────────────────────────────────────
    Route::get('/campanas/data',        [CampanaController::class, 'data'])
        ->name('cobranza.campanas.data');

    Route::get('/campanas/kpis',        [CampanaController::class, 'kpis'])
        ->name('cobranza.campanas.kpis');

    Route::post('/campanas',            [CampanaController::class, 'store'])
        ->name('cobranza.campanas.store');

    // Voz de la campaña: opciones y escuchar la nota antes de crearla (24-nov)
    Route::get('/campanas/voz',         [CampanaController::class, 'voz'])
        ->name('cobranza.campanas.voz');

    // El tercer valor del throttle le da a la ruta su propio contador. Sin él, todos los
    // throttle sin prefijo del usuario comparten uno: escuchar 10 notas bloqueaba «Probar» (5-dic).
    Route::post('/campanas/escuchar',   [CampanaController::class, 'escuchar'])
        ->middleware('throttle:20,1,cobranza-campanas-escuchar')
        ->name('cobranza.campanas.escuchar');

    // A quién se le llama: estados, zona, caja y la lista para revisarla antes de llamar (27-nov)
    Route::get('/campanas/audiencia',   [CampanaController::class, 'audiencia'])
        ->name('cobranza.campanas.audiencia');

    // Conmutador (6-dic): grupos, extensiones y promociones para las teclas de la campaña
    Route::get('/campanas/conmutador',   [CampanaController::class, 'conmutador'])
        ->name('cobranza.campanas.conmutador');

    // Calificación de atención (25-dic): las personas de Mostrador y cuántas llamadas entrarían
    Route::get('/campanas/calificacion', [CampanaController::class, 'calificacion'])
        ->name('cobranza.campanas.calificacion');

    // Campañas fijas (4-dic): buscar clientes para su lista y la lista de una campaña
    Route::get('/campanas/clientes',     [CampanaController::class, 'buscarClientes'])
        ->name('cobranza.campanas.clientes');

    Route::get('/campanas/{id}/fijos',   [CampanaController::class, 'fijos'])
        ->whereNumber('id')
        ->name('cobranza.campanas.fijos');

    Route::post('/campanas/{id}/activar', [CampanaController::class, 'activar'])
        ->name('cobranza.campanas.activar');

    Route::post('/campanas/{id}/pausar',  [CampanaController::class, 'pausar'])
        ->name('cobranza.campanas.pausar');

    // Reanudar una pausada (25-nov)
    Route::post('/campanas/{id}/reanudar', [CampanaController::class, 'reanudar'])
        ->name('cobranza.campanas.reanudar');

    // Editar (28-nov): en borrador todo; ya activada, sin cambiar a quién se le llama
    Route::put('/campanas/{id}',          [CampanaController::class, 'update'])
        ->whereNumber('id')
        ->name('cobranza.campanas.update');

    Route::delete('/campanas/{id}',       [CampanaController::class, 'destroy'])
        ->name('cobranza.campanas.destroy');

    Route::get('/campanas/{id}/llamadas', [CampanaController::class, 'llamadas'])
        ->name('cobranza.campanas.llamadas');

    // ── Sandbox (4-dic): clientes de prueba (no son clientes) para probar campañas ──
    Route::get('/sandbox',                     [SandboxController::class, 'index'])
        ->name('cobranza.sandbox.index');
    Route::get('/sandbox/contactos',           [SandboxController::class, 'contactos'])
        ->name('cobranza.sandbox.contactos');
    Route::post('/sandbox/contactos',          [SandboxController::class, 'guardar'])
        ->name('cobranza.sandbox.contactos.store');
    Route::put('/sandbox/contactos/{id}',      [SandboxController::class, 'guardar'])
        ->whereNumber('id')
        ->name('cobranza.sandbox.contactos.update');
    Route::delete('/sandbox/contactos/{id}',   [SandboxController::class, 'eliminar'])
        ->whereNumber('id')
        ->name('cobranza.sandbox.contactos.destroy');
    Route::get('/sandbox/campanas',            [SandboxController::class, 'campanas'])
        ->name('cobranza.sandbox.campanas');
    Route::post('/sandbox/probar',             [SandboxController::class, 'probar'])
        ->middleware('throttle:10,1,cobranza-sandbox-probar')
        ->name('cobranza.sandbox.probar');
    Route::get('/sandbox/llamadas',            [SandboxController::class, 'llamadas'])
        ->name('cobranza.sandbox.llamadas');
    Route::get('/sandbox/llamadas/{id}/registro', [SandboxController::class, 'registro'])
        ->whereNumber('id')
        ->name('cobranza.sandbox.registro');

    // ── Configuración VoIP ────────────────────────────────────────────────────
    Route::get('/voip',                [VoipConfiguracionController::class, 'index'])
        ->name('cobranza.voip.index');

    Route::get('/voip/configuracion',  [VoipConfiguracionController::class, 'show'])
        ->name('cobranza.voip.show');

    Route::post('/voip/configuracion', [VoipConfiguracionController::class, 'store'])
        ->name('cobranza.voip.store');

    // Activar / desactivar la línea de Campañas (11-dic): la da de alta o la quita de Asterisk.
    Route::post('/voip/linea',         [VoipConfiguracionController::class, 'cambiarLinea'])
        ->middleware('throttle:20,1,cobranza-voip-linea')
        ->name('cobranza.voip.linea');

    // Con límite (14-dic): cada prueba le manda al proveedor un intento de llamada (a un número que no existe).
    Route::get('/voip/test',           [VoipConfiguracionController::class, 'testConexion'])
        ->middleware('throttle:6,1,cobranza-voip-probar')
        ->name('cobranza.voip.test');

    // Tarifa del proveedor (6-dic): cuánto saldo consume cada llamada
    Route::post('/voip/tarifa',        [VoipConfiguracionController::class, 'guardarTarifa'])
        ->name('cobranza.voip.tarifa');
});
