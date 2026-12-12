<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Services\Export\BomExportService;
use PHPUnit\Framework\TestCase;

class BomExportReservasTest extends TestCase
{
    public function test_sin_reservas_la_salida_es_identica(): void
    {
        $g = ['FO12' => ['tipo' => 'FO12', 'hilos' => 12, 'cantidad_tramos' => 2, 'longitud_metros_aprox' => 100.0]];
        $this->assertSame($g, (new BomExportService())->sumarReservas($g, []));
    }

    public function test_suma_reserva_al_tipo_y_crea_grupo_faltante(): void
    {
        $g = ['FO12' => ['tipo' => 'FO12', 'hilos' => 12, 'cantidad_tramos' => 2, 'longitud_metros_aprox' => 100.0]];
        $r = (new BomExportService())->sumarReservas($g, [12 => 30.0, 24 => 10.0]);
        $this->assertSame(130.0, $r['FO12']['longitud_metros_aprox']);
        $this->assertSame(10.0, $r['FO24']['longitud_metros_aprox']);
        $this->assertSame(0, $r['FO24']['cantidad_tramos']);
    }
}
