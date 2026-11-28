<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedCajaSplitter;
use App\Modules\Addons\MapaRed\Support\EmpalmesCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * #2011 (tramo a de #2010) — modelo de empalmes, splitters y troncal en dos entradas. Datos genéricos.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class CajaEmpalmesModeloTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja;
    private array $entradas = [];
    private array $hilos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $now = now()->toDateTimeString();
        $this->caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'dialog' => 'service_box', 'data' => '{"name":"Caja A"}',
            'text' => 'Caja A', 'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['izq', 'der'] as $i => $lado) {
            $this->entradas[$lado] = DB::table('mapared_caja_entradas')->insertGetId(['layer_id' => $this->caja, 'lado' => $lado, 'posicion' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        for ($n = 1; $n <= 4; $n++) {
            $this->hilos[$n] = DB::table('mapared_caja_hilos')->insertGetId([
                'layer_id' => $this->caja, 'entrada_id' => $this->entradas['izq'], 'fiber_id' => 800000 + $n, 'estado' => 'libre', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function emp(int $a, int $b, array $extra = [])
    {
        return EmpalmesCaja::crear($extra + ['layer_id' => $this->caja, 'union' => 'hilo_hilo', 'tipo' => 'fusion'], ['caja_hilo_id' => $a], ['caja_hilo_id' => $b]);
    }

    public function test_un_hilo_no_puede_estar_en_dos_empalmes(): void
    {
        $this->emp($this->hilos[1], $this->hilos[2]);
        $this->expectException(ValidationException::class);
        $this->emp($this->hilos[1], $this->hilos[3]);
    }

    public function test_el_indice_unico_tambien_lo_impide_en_la_base(): void
    {
        $e = $this->emp($this->hilos[1], $this->hilos[2]);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('mapared_caja_empalme_extremos')->insert(['empalme_id' => $e->id, 'orden' => 3, 'caja_hilo_id' => $this->hilos[1]]);
    }

    public function test_perdida_sugerida_se_marca_estimado_y_la_real_no(): void
    {
        $e = $this->emp($this->hilos[1], $this->hilos[2]);
        $this->assertTrue($e->estimado);
        $this->assertEquals(config('mapared.caja_servicio.perdida_empalme_db.fusion'), $e->perdida_db);
        $r = $this->emp($this->hilos[3], $this->hilos[4], ['tipo' => 'mecanico', 'perdida_db' => 0.25]);
        $this->assertFalse($r->estimado);
        $this->assertEquals(0.25, $r->perdida_db);
        $this->assertNotNull($r->medido_en);
    }

    public function test_hilo_a_puerto_de_splitter_y_puerto_unico(): void
    {
        $now = now()->toDateTimeString();
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'Splitter A', 'type' => 'splitter', 'position_x' => 0, 'position_y' => 0, 'orientation' => 'left', 'created_at' => $now, 'updated_at' => $now]);
        $sp = MapaRedCajaSplitter::create(['layer_id' => $this->caja, 'splitter_id' => $dev, 'ratio' => '1:8']);
        $this->assertSame(8, $sp->puertos());
        $this->assertEquals(10.5, $sp->perdidaEfectiva());
        $d = ['layer_id' => $this->caja, 'union' => 'hilo_splitter', 'tipo' => 'fusion'];
        EmpalmesCaja::crear($d, ['caja_hilo_id' => $this->hilos[1]], ['splitter_id' => $dev, 'splitter_puerto' => 1]);
        $this->expectException(ValidationException::class);
        EmpalmesCaja::crear($d, ['caja_hilo_id' => $this->hilos[2]], ['splitter_id' => $dev, 'splitter_puerto' => 1]);
    }

    public function test_troncal_en_dos_entradas_es_un_solo_cable(): void
    {
        $a = EmpalmesCaja::ligarTroncal($this->caja, 777001, $this->entradas['izq'], 'a', 'Troncal A');
        $b = EmpalmesCaja::ligarTroncal($this->caja, 777001, $this->entradas['der'], 'b');
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, DB::table('mapared_caja_troncales')->where('layer_id', $this->caja)->count());
        $this->assertSame(2, DB::table('mapared_caja_entradas')->where('troncal_id', $a->id)->count());
        $this->assertSame(['a', 'b'], DB::table('mapared_caja_entradas')->where('troncal_id', $a->id)->orderBy('extremo')->pluck('extremo')->all());
        $this->expectException(ValidationException::class);
        EmpalmesCaja::ligarTroncal($this->caja, 777001, $this->entradas['der'], 'a');
    }
}
