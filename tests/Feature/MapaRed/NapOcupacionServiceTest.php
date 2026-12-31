<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use App\Modules\Addons\MapaRed\Services\MapaRedNapOcupacionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Item #4262 — MapaRedNapOcupacionService: caja sin puertos, libres/ocupados y semáforo. Datos inventados, solo copia local. */
class NapOcupacionServiceTest extends TestCase
{
    use DatabaseTransactions;

    private const TIPO = 'App\\Prueba\\CajaSintetica4262';

    private function caja(int $id, int $puertos, int $enlacesActivos, int $enlacesBaja = 0): void
    {
        $ids = [];
        for ($n = 1; $n <= $puertos; $n++) {
            $ids[] = MapaRedPuerto::create([
                'puertable_type' => self::TIPO, 'puertable_id' => $id, 'numero' => $n,
                'rol' => MapaRedPuerto::ROL_NAP_SALIDA, 'estado' => 'libre',
            ])->id;
        }
        for ($i = 0; $i < $enlacesActivos + $enlacesBaja; $i++) {
            MapaRedEnlaceServicio::create([
                'cliente_nombre' => "CLIENTE SINTETICO $i", 'ont_serie' => "ONT-4262-$id-$i",
                'puerto_nap_id' => $ids[$i], 'fecha_alta' => '2026-01-01', 'estado' => $i < $enlacesActivos ? 'activo' : 'baja',
            ]);
        }
    }

    public function test_caja_sin_puertos_es_gris_y_cero(): void
    {
        $r = app(MapaRedNapOcupacionService::class)->calcular(self::TIPO, 94262);

        $this->assertSame(0, $r['puertos_totales']);
        $this->assertSame(0, $r['puertos_usados']);
        $this->assertSame(0, $r['porcentaje']);
        $this->assertSame(MapaRedNapOcupacionService::GRIS, $r['semaforo']);
    }

    public function test_puertos_libres_y_ocupados_cuentan_solo_enlaces_activos(): void
    {
        $this->caja(94263, 10, 6, 2);
        $r = app(MapaRedNapOcupacionService::class)->calcular(self::TIPO, 94263);

        $this->assertSame(10, $r['puertos_totales']);
        $this->assertSame(6, $r['puertos_usados']);
        $this->assertSame(60, $r['porcentaje']);
        $this->assertSame(MapaRedNapOcupacionService::AMARILLO, $r['semaforo']);
    }

    public function test_semaforo_naranja_rojo_y_varias(): void
    {
        $this->caja(94264, 10, 8);
        $this->caja(94265, 4, 4);
        $r = app(MapaRedNapOcupacionService::class)->calcularParaVarias(self::TIPO, [94264, 94265]);

        $this->assertSame(MapaRedNapOcupacionService::NARANJA, $r[94264]['semaforo']);
        $this->assertSame(80, $r[94264]['porcentaje']);
        $this->assertSame(MapaRedNapOcupacionService::ROJO, $r[94265]['semaforo']);
        $this->assertSame(100, $r[94265]['porcentaje']);
    }
}
