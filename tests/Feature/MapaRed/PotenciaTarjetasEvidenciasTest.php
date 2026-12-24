<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\PotenciaCajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaService;
use App\Modules\Addons\MapaRed\Services\PotenciaCapturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #3073 — tarjetas «antes/después» de Evidencias. Datos inventados; solo megaisp_test. */
class PotenciaTarjetasEvidenciasTest extends TestCase
{
    use DatabaseTransactions;

    private const CAJA = 987073;

    private function captura(string $tipo, int $minutos, ?float $salida, string $origen = 'manual'): void
    {
        $fecha = now()->startOfDay()->addMinutes($minutos);
        DB::table('mapared_potencia_capturas')->insert([
            'layer_id' => self::CAJA, 'tipo' => $tipo, 'origen' => $origen, 'salida_dbm' => $salida,
            'capturada_at' => $fecha, 'created_at' => $fecha, 'updated_at' => $fecha,
        ]);
    }

    public function test_compara_cada_despues_con_el_antes_anterior_y_omite_las_automaticas(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->captura('antes', 1, -24.0);
        $this->captura('despues', 2, -22.5);
        $this->captura('automatica', 3, -30.0, 'automatica');
        $this->captura('antes', 4, -20.0);
        $this->captura('despues', 5, -21.0);

        $r = app(PotenciaCapturaService::class)->tarjetas(self::CAJA);

        $this->assertSame(['despues', 'antes', 'despues', 'antes'], array_column($r, 'tipo_evidencia'));
        $this->assertSame([-1.0, null, 1.5, null], array_column($r, 'cambio_vs_antes_db'));
    }

    public function test_al_capturar_guarda_el_resumen_de_la_caja(): void
    {
        $this->mock(PotenciaCajaService::class)->shouldReceive('calcular')->andReturn(['clientes' => []]);
        $this->mock(PotenciaCajaCalculoService::class)->shouldReceive('calcular')->andReturn([
            'real_dbm' => -21.4, 'esperada_dbm' => -20.0, 'diferencia_db' => -1.4, 'semaforo' => 'ambar',
        ]);

        app(PotenciaCapturaService::class)->capturar(self::CAJA, 'antes', null);
        $t = app(PotenciaCapturaService::class)->tarjetas(self::CAJA)[0];

        $this->assertSame(-21.4, $t['salida_dbm']);
        $this->assertSame(-1.4, $t['diferencia_db']);
        $this->assertSame('ambar', $t['semaforo']);
    }
}
