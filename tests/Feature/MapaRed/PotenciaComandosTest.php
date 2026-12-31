<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use App\Modules\Addons\MapaRed\Services\MapaRedNapHealthService;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaService;
use App\Modules\Addons\MapaRed\Services\PotenciaHistorialTrimestralService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #3805 — comandos de captura de potencia: mapared:potencia-auto-capturar, mapared:potencia-capturar y
 * mapared:potencia-historial-capturar. Lectores falsos inyectados: sin red real ni SmartOLT; datos inventados.
 */
class PotenciaComandosTest extends TestCase
{
    use DatabaseTransactions;

    private function caja(): int
    {
        $layer = MapaRedLayer::create(['type' => 'marker', 'route' => '', 'dialog' => '', 'icon' => '', 'label' => '', 'coords' => [], 'data' => [], 'text' => 'Caja sintética potencia']);
        MapaRedPuerto::create([
            'puertable_type' => MapaRedLayer::class, 'puertable_id' => $layer->id, 'numero' => 1,
            'rol' => MapaRedPuerto::ROL_NAP_SALIDA, 'estado' => MapaRedPuerto::ESTADO_LIBRE,
        ]);

        return $layer->id;
    }

    /** Lector falso de la caja: una ONU inventada con Rx -21.5 dBm. */
    private function lectorFalso(): void
    {
        $falso = $this->createMock(PotenciaCajaService::class);
        $falso->method('calcular')->willReturn(['clientes' => [
            ['port_id' => null, 'client_id' => null, 'onu_id' => null, 'actual_dbm' => -21.5, 'tx_dbm' => 2.0, 'estado_onu' => 'online', 'en_vivo' => false],
        ]]);
        $this->app->instance(PotenciaCajaService::class, $falso);
    }

    public function test_auto_apagado_no_hace_nada(): void
    {
        config(['mapared.potencia_auto.habilitado' => false]);
        $id = $this->caja();
        $antes = DB::table('mapared_potencia_capturas')->count();
        $corridas = DB::table('mapared_potencia_auto_corridas')->count();

        $this->artisan('mapared:potencia-auto-capturar')->expectsOutputToContain('Apagado')->assertExitCode(0);

        $this->assertSame($antes, DB::table('mapared_potencia_capturas')->count());
        $this->assertSame($corridas, DB::table('mapared_potencia_auto_corridas')->count());
        $this->assertSame(0, DB::table('mapared_potencia_capturas')->where('layer_id', $id)->count());
    }

    public function test_auto_encendido_con_lector_falso_guarda_una_medicion(): void
    {
        config([
            'mapared.potencia_auto.habilitado' => true, 'mapared.potencia_auto.hora_inicio' => '00:00', 'mapared.potencia_auto.hora_fin' => '23:59',
            'mapared.potencia_auto.lote' => 1000, 'mapared.potencia_auto.tope_cajas_por_minuto' => 1000,
        ]);
        $this->lectorFalso();
        $id = $this->caja();

        // Corrida manual con la caja inventada (el comando no lee ninguna otra caja real).
        $this->artisan('mapared:potencia-auto-capturar', ['--caja' => [$id]])->assertExitCode(0);

        $cap = DB::table('mapared_potencia_capturas')->where('layer_id', $id)->first();
        $this->assertNotNull($cap);
        $this->assertSame('automatica', $cap->origen);
        $this->assertNull($cap->motivo_sin_dato);
        $lect = DB::table('mapared_potencia_captura_lecturas')->where('captura_id', $cap->id)->get();
        $this->assertCount(1, $lect);
        $this->assertEquals(-21.5, (float) $lect[0]->rx_dbm);
        $corrida = DB::table('mapared_potencia_auto_corridas')->orderByDesc('id')->first();
        $this->assertSame(1, (int) $corrida->leidas);
        $this->assertSame(1, (int) $corrida->manual);
    }

    public function test_potencia_capturar_guarda_lectura_diaria_con_salud_falsa(): void
    {
        $id = $this->caja();
        $salud = $this->createMock(MapaRedNapHealthService::class);
        $salud->method('calcular')->willReturn(['potencia_minima_dbm' => -23.0, 'potencia_promedio_dbm' => -21.0, 'total_onus' => 2]);
        $this->app->instance(MapaRedNapHealthService::class, $salud);

        $this->artisan('mapared:potencia-capturar')->assertExitCode(0);

        $this->assertSame(1, DB::table('mapared_potencia_lecturas')->where('layer_id', $id)->count());
    }

    public function test_historial_sin_aplicar_no_escribe_y_con_aplicar_si(): void
    {
        $id = $this->caja();
        $calculo = $this->createMock(PotenciaCajaCalculoService::class);
        $calculo->method('calcular')->willReturn([
            'real_dbm' => 5.0, 'esperada_dbm' => 5.5, 'clientes_con_lectura' => 2,
            'mejor_cliente' => ['rx_dbm' => -18.0], 'peor_cliente' => ['rx_dbm' => -24.0],
        ]);
        $this->app->instance(PotenciaCajaCalculoService::class, $calculo);
        $this->app->forgetInstance(PotenciaHistorialTrimestralService::class);
        $tabla = PotenciaHistorialTrimestralService::TABLA;

        $this->artisan('mapared:potencia-historial-capturar')->expectsOutputToContain('Nada escrito')->assertExitCode(0);
        $this->assertSame(0, DB::table($tabla)->where('layer_id', $id)->count());

        $this->artisan('mapared:potencia-historial-capturar', ['--aplicar' => true])->assertExitCode(0);
        $fila = DB::table($tabla)->where('layer_id', $id)->first();
        $this->assertNotNull($fila);
        $this->assertSame('primera', $fila->tipo);
        $this->assertEquals(-18.0, (float) $fila->rx_mejor_dbm);
    }
}
