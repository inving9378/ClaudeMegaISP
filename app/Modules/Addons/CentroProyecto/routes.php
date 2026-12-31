<?php

use App\Modules\Addons\CentroProyecto\Controllers\CentroProyectoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('centro-proyecto')->group(function () {
    Route::get('/', [CentroProyectoController::class, 'index'])->name('centro-proyecto.index');
    Route::get('/salud', [CentroProyectoController::class, 'salud'])->name('centro-proyecto.salud');
    Route::get('/kpis', [CentroProyectoController::class, 'kpis'])->name('centro-proyecto.kpis');
    Route::get('/colas', [CentroProyectoController::class, 'colas'])->name('centro-proyecto.colas');
    Route::get('/arquitectura', [CentroProyectoController::class, 'arquitectura'])->name('centro-proyecto.arquitectura');
});
