<?php

namespace Tests\Feature;

use App\Modules\Addons\MapaRed\Services\MapaRedNapHealthService;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaService;
use App\Services\OLTsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Item #1235 — datos sintéticos, OLTsService simulado (nunca SmartOLT). Solo por nombre. */
class PotenciaCajaServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasColumn('mapared_devices_ports', 'potencia_inicial_dbm')) {
            $this->markTestSkipped('Falta migrar potencia_inicial_dbm en la BD de pruebas.');
        }
    }

    private function olts(bool $falla): OLTsService
    {
        return new class($falla) extends OLTsService {
            public function __construct(private bool $falla) {}

            public function syncSignal($id)
            {
                if ($this->falla) {
                    throw new \RuntimeException('presupuesto agotado');
                }

                return ['success' => true];
            }
        };
    }

    public function test_constante_y_caja_es_minimo_mas_uno(): void
    {
        $this->assertSame(1.0, PotenciaCajaService::MARGEN_CAJA_DB);
        $r = (new PotenciaCajaService($this->olts(true)))->calcular(999999999);
        $this->assertNull($r['potencia_caja_dbm']);
        $this->assertSame(0, $r['total_clientes']);
    }

    public function test_semaforo_usa_signal_1490_como_rx(): void
    {
        $src = file_get_contents(base_path('app/Modules/Addons/MapaRed/Services/MapaRedNapHealthService.php'));
        $this->assertStringContainsString("'rx_dbm' => \$onu->signal_1490", $src);
        $this->assertTrue(class_exists(MapaRedNapHealthService::class));
    }

    /** @return int id de la caja; $lecturas = [dbm|null|'sin_onu', ...] uno por cliente sintético */
    private function cajaConClientes(array $lecturas, ?float $salidaSplitter = null): int
    {
        $caja = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'service_box', 'text' => 'caja prueba', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0, 'potencia_instalacion_dbm' => $salidaSplitter]);
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'clientes', 'type' => 'client', 'layer_id' => $caja]);
        $now = now()->toDateTimeString();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        $base = 970000000 + random_int(0, 9999) * 10;
        foreach ($lecturas as $i => $dbm) {
            $numero = (string) ($base + $i);
            $cmi = DB::table('client_main_information')->insertGetId(['client_id' => $numero, 'name' => 'SINTÉTICO '.$i, 'estado' => 'Activo']);
            DB::table('mapared_devices_ports')->insert(['name' => (string) ($i + 1), 'type' => 'in', 'device_id' => $dev, 'client_id' => $cmi]);
            if ($dbm !== 'sin_onu') {
                \App\Modules\Addons\GestionRed\Models\OltOnu::forceCreate(['client_id' => $numero, 'olt_id' => $olt, 'sn' => 'SINT'.$numero, 'signal_1490' => $dbm, 'last_synced_at' => now()]);
            }
        }

        return $caja;
    }

    public function test_sin_interruptor_no_consulta_en_vivo_aunque_se_pida(): void
    {
        config(['mapared.potencia_lectura_vivo' => false]);
        $caja = $this->cajaConClientes([-20.0]);
        // el falso de OLT lanza si se le consulta: no debe llegar a consultarlo
        $r = (new PotenciaCajaService($this->olts(true)))->calcular($caja, true);
        $this->assertSame(0, $r['enfriamiento_restante_seg']);
        $this->assertFalse($r['en_enfriamiento']);
    }

    public function test_mejor_y_peor_cliente_de_la_caja(): void
    {
        $caja = $this->cajaConClientes([-19.5, -21.0, -26.8]);
        $r = (new PotenciaCajaService($this->olts(true)))->calcular($caja, false);
        $this->assertSame(-19.5, $r['cliente_mas_fuerte_dbm']);
        $this->assertSame(-26.8, $r['cliente_mas_debil_dbm']);
        $this->assertSame(-25.8, $r['potencia_caja_dbm']); // sin cambio: más débil + margen
        $this->assertSame(3, $r['con_lectura']);
    }

    public function test_un_solo_cliente_mejor_igual_peor(): void
    {
        $r = (new PotenciaCajaService($this->olts(true)))->calcular($this->cajaConClientes([-22.4]), false);
        $this->assertSame(-22.4, $r['cliente_mas_fuerte_dbm']);
        $this->assertSame(-22.4, $r['cliente_mas_debil_dbm']);
    }

    public function test_sin_lecturas_cae_a_salida_splitter_y_sin_onu_no_cuenta(): void
    {
        $caja = $this->cajaConClientes(['sin_onu', 'sin_onu'], -15.0);
        $r = (new PotenciaCajaService($this->olts(true)))->calcular($caja, false);
        $this->assertNull($r['cliente_mas_fuerte_dbm']);
        $this->assertNull($r['cliente_mas_debil_dbm']);
        $this->assertSame(-15.0, $r['salida_splitter_dbm']);
        $this->assertSame(2, $r['sin_onu']);
        $this->assertSame(0, $r['con_lectura']);

        $r2 = (new PotenciaCajaService($this->olts(true)))->calcular($this->cajaConClientes([-20.0, 'sin_onu']), false);
        $this->assertSame(-20.0, $r2['cliente_mas_fuerte_dbm']);
        $this->assertSame(1, $r2['sin_onu']);
    }

    /** #2641 — la ficha de cada cliente en la caja de servicio trae su última lectura (misma fuente que el encabezado). */
    public function test_layer_config_de_caja_de_servicio_trae_potencia_por_puerto(): void
    {
        $caja = $this->cajaConClientes([-21.5, 'sin_onu', -26.0]);
        $json = (new class { use \App\Modules\Addons\MapaRed\Support\LayerConfig; })
            ->layerConfig(\App\Modules\Addons\MapaRed\Models\MapaRedLayer::findOrFail($caja))->getData(true);
        $puertos = collect($json['devices'])->flatMap(fn ($d) => $d['ports'])->sortBy('name')->values();

        $this->assertCount(3, $puertos);
        $this->assertSame(-21.5, $puertos[0]['potencia']['actual_dbm']); // activo con lectura: se ve
        $this->assertNull($puertos[1]['potencia']['actual_dbm']);        // sin ONU: sin dato
        $this->assertSame(-26.0, (float) $puertos[2]['potencia']['actual_dbm']); // el JSON devuelve -26 entero

        // Misma fuente que el encabezado: el peor cliente del encabezado coincide con la ficha.
        $r = (new PotenciaCajaService($this->olts(true)))->calcular($caja, false);
        $this->assertSame(-26.0, $r['cliente_mas_debil_dbm']);
    }
}
