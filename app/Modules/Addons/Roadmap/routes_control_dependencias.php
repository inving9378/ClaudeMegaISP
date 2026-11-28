<?php

use App\Modules\Addons\Roadmap\Controllers\Control\DependenciaController;
use Illuminate\Support\Facades\Route;

/*
| #2205 — dependencias entre componentes de Control de desarrollo. Mismas reglas que el bloque
| api/roadmap/control de routes.php: el controlador exige el permiso y que la instancia la tenga.
*/
Route::middleware(['web', 'auth'])
    ->prefix('api/roadmap/control')
    ->group(function () {
        Route::get('/dependencias',                   [DependenciaController::class, 'index']);
        Route::post('/inventario/dependencias',       [DependenciaController::class, 'registrar']);
        Route::post('/inventario/dependencias/{id}',  [DependenciaController::class, 'revisar'])->whereNumber('id');
    });
