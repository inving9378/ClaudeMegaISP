<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\CajaServicioService;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1696 (Caja de servicio · S1) — modelo de la caja: potencia esperada simple y en cascada, capacidad de charola,
 * buffer repartido entre dos charolas y conflicto de destino ocupado. Datos ficticios creados en la prueba.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class CajaServicioModeloTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja = 0;
    private int $entrada = 0;
    /** @var int[] ids de caja_hilos del buffer 1 (h1..h12) */
    private array $hilos = [];
    private CajaServicioService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CAJA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = fn (array $e) => DB::table('mapared_layers')->insertGetId($e + [
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->caja = $capa(['dialog' => 'service_box', 'data' => json_encode(['name' => 'PRUEBA-CAJA', 'distrito' => 1, 'zona' => 25, 'caja' => 2]), 'text' => 'PRUEBA-CAJA', 'potencia_instalacion_dbm' => -3.0]);
        $ruta = $capa(['type' => 'polyline', 'dialog' => 'route', 'data' => json_encode(['name' => 'PRUEBA-TRONCAL']), 'text' => 'PRUEBA-TRONCAL']);
        for ($n = 1; $n <= 12; $n++) {
            DB::table('mapared_fibers')->insert(['parent_buffer' => 1, 'buffer' => 1, 'number' => $n, 'color' => 'azul', 'fiber_id' => $ruta, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->svc = app(CajaServicioService::class);
        $r = $this->svc->ejecutar('entrada-agregar', $this->caja, ['lado' => 'izq', 'ruta_id' => $ruta]);
        $this->entrada = DB::table('mapared_caja_entradas')->where('layer_id', $this->caja)->value('id');
        $this->hilos = DB::table('mapared_caja_hilos')->where('entrada_id', $this->entrada)->orderBy('id')->pluck('id')->all();
        $this->assertCount(12, $this->hilos);
    }

    private function salidas(int $splitterId)
    {
        return DB::table('mapared_caja_salidas')->where('splitter_id', $splitterId)->orderBy('salida')->get();
    }

    public function test_nomenclatura_con_punto(): void
    {
        $this->assertSame('D1Z25C2:6.1', NomenclaturaCaja::codigo(1, 25, 2, [6, 1]));
    }

    public function test_potencia_simple_y_en_cascada(): void
    {
        $r = $this->svc->ejecutar('splitter-crear', $this->caja, ['relacion' => 8, 'hilo_id' => $this->hilos[0]]);
        $spl = (int) DB::table('mapared_devices')->where('layer_id', $this->caja)->where('type', 'splitter')->value('id');
        $s1 = $this->salidas($spl);
        $this->assertCount(8, $s1);
        // -3.0 entrada − 0.10 fusión − 10.5 splitter 1:8
        $this->assertEqualsWithDelta(-13.6, $this->esperado($r, $s1[0]->id), 0.011);

        $this->svc->ejecutar('cascada-crear', $this->caja, ['relacion' => 4, 'salida_id' => $s1[5]->id]);
        $hijo = (int) DB::table('mapared_devices')->where('layer_id', $this->caja)->where('type', 'splitter')->where('id', '!=', $spl)->value('id');
        $m = $this->svc->modelo($this->caja);
        $hijoSal = $this->salidas($hijo);
        // cascada: −13.6 − 0.10 fusión − 7.2 (1:4) = −20.9
        $this->assertEqualsWithDelta(-20.9, $this->esperado($m, $hijoSal[0]->id), 0.011);
    }

    private function esperado(array $modelo, int $salidaId): ?float
    {
        foreach ($modelo['salidas'] as $s) {
            if ((int) $s['id'] === $salidaId) {
                return $s['esperado_dbm'];
            }
        }
        $this->fail('Salida no encontrada en el modelo');
    }

    public function test_capacidad_de_charola_y_buffer_repartido(): void
    {
        $a = $this->svc->ejecutar('charola-crear', $this->caja, ['capacidad' => 12]);
        $b = $this->svc->ejecutar('charola-crear', $this->caja, ['capacidad' => 12]);
        $ca = (int) DB::table('mapared_devices')->where('layer_id', $this->caja)->where('type', 'charole')->orderBy('id')->value('id');
        $cb = (int) DB::table('mapared_devices')->where('layer_id', $this->caja)->where('type', 'charole')->orderByDesc('id')->value('id');
        // buffer 1 repartido: h1–6 en una charola y h7–12 en la otra
        $this->svc->ejecutar('charola-hilos', $this->caja, ['charola_id' => $ca, 'hilos' => array_slice($this->hilos, 0, 6)]);
        $this->svc->ejecutar('charola-hilos', $this->caja, ['charola_id' => $cb, 'hilos' => array_slice($this->hilos, 6, 6)]);
        $this->assertSame(6, DB::table('mapared_caja_hilos')->where('charola_id', $ca)->count());
        $this->assertSame(6, DB::table('mapared_caja_hilos')->where('charola_id', $cb)->count());

        // capacidad: la charola A (12) con 6 hilos no admite 7 nuevos
        $this->svc->ejecutar('charola-quitar', $this->caja, ['charola_id' => $cb]);
        $fid = DB::table('mapared_caja_hilos')->where('id', $this->hilos[0])->value('fiber_id');
        $extra = [];
        for ($i = 0; $i < 7; $i++) {
            $extra[] = DB::table('mapared_caja_hilos')->insertGetId(['layer_id' => $this->caja, 'entrada_id' => $this->entrada, 'fiber_id' => 900000 + $i,
                'estado' => 'linea', 'perdida_db' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->expectException(ConflictoCaja::class);
        $this->expectExceptionMessage('no alcanza');
        $this->svc->ejecutar('charola-hilos', $this->caja, ['charola_id' => $ca, 'hilos' => $extra]);
    }

    public function test_conflicto_de_destino_ocupado_es_422(): void
    {
        $this->svc->ejecutar('fusionar', $this->caja, ['hilo_id' => $this->hilos[0], 'destino_hilo_id' => $this->hilos[1]]);
        try {
            $this->svc->ejecutar('fusionar', $this->caja, ['hilo_id' => $this->hilos[1], 'destino_hilo_id' => $this->hilos[2]]);
            $this->fail('Debió rechazar el destino ocupado');
        } catch (ConflictoCaja $e) {
            $this->assertSame(422, $e->http);
            $this->assertStringContainsString('destino ocupado', $e->getMessage());
        }
    }
}
