<?php

use App\Modules\Addons\Roadmap\Controllers\Control\AuditoriaController;
use App\Modules\Addons\Roadmap\Controllers\Control\PriorizacionController;
use Illuminate\Support\Facades\Route;

/*
| #2206 — prioridades y plan maestro de Control de desarrollo. Mismas reglas que el bloque
| api/roadmap/control de routes.php: el controlador exige el permiso y que la instancia la tenga.
*/
Route::middleware(['web', 'auth'])
    ->prefix('api/roadmap/control')
    ->group(function () {
        Route::get('/auditorias',            [AuditoriaController::class, 'index']);
        Route::post('/auditorias',           [AuditoriaController::class, 'lanzar']);
        Route::get('/auditorias/{id}',       [AuditoriaController::class, 'show'])->whereNumber('id');
        Route::get('/plan',                          [PriorizacionController::class, 'plan']);
        Route::get('/componentes/{id}/prioridad',    [PriorizacionController::class, 'show'])->whereNumber('id');
        Route::post('/priorizacion/componentes/{id}', [PriorizacionController::class, 'calificar'])->whereNumber('id');
        Route::post('/priorizacion/componentes/{id}/etapa', [PriorizacionController::class, 'etapaDeComponente'])->whereNumber('id');
        Route::post('/priorizacion/etapas/{id}',     [PriorizacionController::class, 'etapa'])->whereNumber('id');
        Route::post('/priorizacion/configuracion',   [PriorizacionController::class, 'configuracion']);
    });
