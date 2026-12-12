<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Services\ReservaRutaService;
use PHPUnit\Framework\TestCase;

/** #2797 — el reflejo de raquetas al leer: puro, sin BD. */
class ReservaRutaServiceTest extends TestCase
{
    public function test_sin_raquetas_no_cambia_nada(): void
    {
        $this->assertNull((new ReservaRutaService())->reflejar([], 1000, 400));
    }

    public function test_suma_a_total_y_calculada_solo_las_raquetas_antes_del_punto(): void
    {
        $r = (new ReservaRutaService())->reflejar([['posicion' => 100, 'largo' => 20], ['posicion' => 700, 'largo' => 30]], 1000, 400);
        $this->assertSame(['total' => 1050.0, 'calculada' => 420.0, 'reserva' => 50.0], $r);
    }

    public function test_datos_incoherentes_dejan_el_dato_intacto(): void
    {
        $this->assertNull((new ReservaRutaService())->reflejar([['posicion' => 5000, 'largo' => 20]], 1000, 400));
    }
}
