<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RutasSinPermisoReporteTest extends TestCase
{
    public function test_reporta_ruta_sin_patron_y_siempre_sale_con_cero(): void
    {
        Route::middleware('check_route_permission')->get('/zz-prueba-sin-permiso/{id}', fn () => 'x');
        Route::middleware('check_route_permission')->get('/helper/get-value-colony-state-municipality', fn () => 'x');

        $this->artisan('rutas:sin-permiso')
            ->expectsOutputToContain('/zz-prueba-sin-permiso/{id}')
            ->doesntExpectOutputToContain('/helper/get-value-colony-state-municipality')
            ->assertExitCode(0);
    }
}
