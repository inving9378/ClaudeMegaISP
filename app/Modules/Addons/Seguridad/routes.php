<?php

use App\Modules\Addons\Seguridad\Controllers\SeguridadController as C;
use Illuminate\Support\Facades\Route;

/*
 * Seguridad (Administración). Ver: seguridad.ver. Bloquear/desbloquear: seguridad.bloquear.
 * Reglas automáticas e IPs confiables: seguridad.configurar. Los tres los reciben solo
 * super-administrator y DESARROLLADOR (no terminan en .view). `web` explícito porque
 * loadRoutesFrom() no lo aplica solo.
 */
Route::middleware(['web', 'auth', 'permission:seguridad.ver'])
    ->prefix('admin/seguridad')
    ->group(function () {
        Route::get('/', [C::class, 'index'])->name('seguridad.index');
        Route::get('/resumen', [C::class, 'resumen'])->name('seguridad.resumen');
        Route::get('/ips', [C::class, 'ips'])->name('seguridad.ips');
        Route::get('/ip', [C::class, 'ip'])->name('seguridad.ip');
        Route::get('/bloqueos', [C::class, 'bloqueos'])->name('seguridad.bloqueos');
        Route::get('/puertos', [C::class, 'puertos'])->name('seguridad.puertos');
        Route::get('/reglas', [C::class, 'reglas'])->name('seguridad.reglas');
        Route::post('/recolectar', [C::class, 'recolectar'])->middleware('throttle:6,1')->name('seguridad.recolectar');
    });

Route::middleware(['web', 'auth', 'permission:seguridad.bloquear'])
    ->prefix('admin/seguridad')
    ->group(function () {
        Route::post('/bloqueos', [C::class, 'bloquear'])->name('seguridad.bloquear');
        Route::delete('/bloqueos/{bloqueo}', [C::class, 'quitar'])->whereNumber('bloqueo')->name('seguridad.quitar');
        Route::post('/desbloquear', [C::class, 'desbloquear'])->name('seguridad.desbloquear');
    });

Route::middleware(['web', 'auth', 'permission:seguridad.configurar'])
    ->prefix('admin/seguridad')
    ->group(function () {
        Route::put('/reglas/{clave}', [C::class, 'guardarRegla'])->where('clave', 'voip|ssh|web|reincidentes')->name('seguridad.reglas.update');
        Route::post('/confiables', [C::class, 'agregarConfiable'])->name('seguridad.confiables.store');
        Route::delete('/confiables/{confiable}', [C::class, 'quitarConfiable'])->whereNumber('confiable')->name('seguridad.confiables.destroy');
    });
