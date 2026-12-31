<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\LigarNomenclaturaCajasService;
use App\Modules\Addons\MapaRed\Services\ReclasificarProyectosARedService;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** #2072 — ligar el catálogo de nomenclatura con sus cajas, formato antiguo y buscador. Datos inventados, sin transacción (el comando crea tablas). */
class LigarNomenclaturaCajasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->limpiar();
    }

    protected function tearDown(): void
    {
        $this->limpiar();
        parent::tearDown();
    }

    private function limpiar(): void
    {
        foreach (Schema::getConnection()->getDoctrineSchemaManager()->listTableNames() as $t) {
            if (str_starts_with($t, 'nomenclatures_respaldo_ligas_')) {
                Schema::drop($t);
            }
        }
        DB::table('nomenclatures')->delete();
        DB::table('mapared_layers')->delete();
    }

    private function caja(string $nombre, string $clas = 'network', array $data = []): int
    {
        // Insert directo (sin los eventos del modelo), como las cajas anteriores a la liga. `nombre_gen` se genera de data.name.
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => 'service_box', 'classification' => $clas, 'inputs' => 8, 'data' => json_encode($data + ['name' => $nombre]),
        ]);
    }

    private function fila(string $nombre, ?int $cliente = null): int
    {
        return DB::table('nomenclatures')->insertGetId(['name' => $nombre, 'client_id' => $cliente, 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00']);
    }

    private function cliente(): int
    {
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);

        return DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function liga(int $fila): ?int
    {
        $v = DB::table('nomenclatures')->where('id', $fila)->value('mapared_layer_id');

        return $v === null ? null : (int) $v;
    }

    private function foto(): array
    {
        return DB::table('nomenclatures')->orderBy('id')->get(['id', 'name', 'client_id', 'updated_at'])->toArray();
    }

    public function test_formato_antiguo_inventado_se_reconoce(): void
    {
        $this->assertSame([null, 'TOP0C31', false], NomenclaturaCaja::leer('TOP0C31:1'));
        $this->assertSame([null, 'TOP0C31', false], NomenclaturaCaja::leer('top 0 c31'));
        $this->assertSame(['1', 'Z2C3', false], NomenclaturaCaja::leer('D1Z02C3:4'));
        $this->assertSame([null, 'Z2C3', true], NomenclaturaCaja::leer('W2C3'));
        $this->assertSame([null, null, false], NomenclaturaCaja::leer('C31'));
        $this->assertSame([null, null, false], NomenclaturaCaja::leer('LCP Z7'));
        $this->assertSame('TOP0C31', ReclasificarProyectosARedService::clave('TOP0C31:1'));
        $this->assertSame('Z1C2', ReclasificarProyectosARedService::clave('Z1C2 PEN'));
    }

    public function test_simulacion_no_escribe(): void
    {
        $this->caja('Z901C1');
        $f = $this->fila('D1Z901C1:1');
        $this->artisan('mapared:ligar-nomenclatura-cajas')->assertExitCode(0);
        $this->assertNull($this->liga($f));
    }

    public function test_liga_por_clave_sin_tocar_cliente_ni_nombre_es_idempotente_y_se_revierte(): void
    {
        $caja = $this->caja('Z901C1');
        $antigua = $this->caja('TOP0C31');
        $a = $this->fila('D1Z901C1:1', $this->cliente());
        $b = $this->fila('D1Z901C1:2');
        $c = $this->fila('TOP0C31:1');
        $antes = $this->foto();

        $svc = app(LigarNomenclaturaCajasService::class);
        [$tabla, $n] = $svc->aplicar($svc->analizar()['ligas']);
        $this->assertSame(3, $n);
        $this->assertSame([$caja, $caja, $antigua], [$this->liga($a), $this->liga($b), $this->liga($c)]);
        $this->assertEquals($antes, $this->foto());

        $r = $svc->analizar();
        $this->assertSame(3, $r['filas']['ya_ligadas']);
        $this->assertSame([null, 0], $svc->aplicar($r['ligas']));

        $this->artisan('mapared:ligar-nomenclatura-cajas', ['--revertir' => $tabla])->assertExitCode(0);
        $this->assertSame([null, null, null], [$this->liga($a), $this->liga($b), $this->liga($c)]);
        $this->assertEquals($antes, $this->foto());
    }

    public function test_repetidas_pendientes_proyectos_y_w_no_se_ligan(): void
    {
        $r1 = $this->caja('Z902C1');
        $r2 = $this->caja('Z902C1', 'project');
        $pen = $this->caja('Z903C1 PEN');
        $proy = $this->caja('Z904C1', 'project');
        $this->caja('Z905C1');
        $filas = array_map(fn ($n) => $this->fila($n), ['D1Z902C1:1', 'D1Z903C1:1', 'D1Z904C1:1', 'D1W905C1:1', 'D1Z999C1:1']);

        $this->artisan('mapared:ligar-nomenclatura-cajas', ['--aplicar' => true])->assertExitCode(0);
        foreach ($filas as $f) {
            $this->assertNull($this->liga($f));
        }
        $r = app(LigarNomenclaturaCajasService::class)->analizar();
        $this->assertEqualsCanonicalizing([$r1, $r2], $r['cajas']['clave_repetida']);
        $this->assertSame([$pen], $r['cajas']['caja_pendiente']);
        $this->assertSame([$proy], $r['cajas']['caja_en_proyectos']);
        $this->assertSame(1, $r['filas']['normalizacion_w']);
        $this->assertSame(1, $r['filas']['sin_caja']);
    }

    public function test_varios_distritos_no_se_ligan_salvo_que_la_caja_diga_el_suyo(): void
    {
        $sin = $this->caja('Z906C1');
        $con = $this->caja('Z907C1', 'network', ['distrito' => 2]);
        $a = $this->fila('D1Z906C1:1');
        $b = $this->fila('D2Z906C1:1');
        $c = $this->fila('D1Z907C1:1');
        $d = $this->fila('D2Z907C1:1');

        $svc = app(LigarNomenclaturaCajasService::class);
        $r = $svc->analizar();
        $this->assertSame([$sin], $r['cajas']['varios_distritos']);
        $svc->aplicar($r['ligas']);
        $this->assertSame([null, null, null, $con], [$this->liga($a), $this->liga($b), $this->liga($c), $this->liga($d)]);
    }

    public function test_clave_con_distrito_apagada_no_cambia_el_criterio(): void
    {
        $this->caja('Z910C1', 'network', ['distrito' => 1]);
        $this->caja('Z910C1', 'network', ['distrito' => 2]);
        $this->fila('D1Z910C1:1');

        $r = app(LigarNomenclaturaCajasService::class)->analizar();
        $this->assertSame(1, $r['filas']['clave_repetida']);
        $this->assertSame([], $r['ligas']);
    }

    public function test_clave_con_distrito_encendida_separa_por_distrito(): void
    {
        config(['mapared.ligar_nomenclatura_clave_con_distrito' => true]);
        $d1 = $this->caja('Z911C1', 'network', ['distrito' => 1]);
        $d2 = $this->caja('Z911C1', 'network', ['distrito' => 2]);
        $r1 = $this->caja('Z912C1', 'network', ['distrito' => 1]);
        $r2 = $this->caja('Z912C1', 'network', ['distrito' => 1]);
        $solo = $this->caja('Z913C1', 'network', ['distrito' => 1]);
        $a = $this->fila('D1Z911C1:1');
        $b = $this->fila('D2Z911C1:1');
        $rep = $this->fila('D1Z912C1:1');
        $otro = $this->fila('D3Z913C1:1');

        $svc = app(LigarNomenclaturaCajasService::class);
        $r = $svc->analizar();
        $this->assertEqualsCanonicalizing([$r1, $r2], $r['cajas']['clave_repetida']);
        $this->assertSame(1, $r['filas']['sin_caja']);
        $svc->aplicar($r['ligas']);
        $this->assertSame([$d1, $d2, null, null], [$this->liga($a), $this->liga($b), $this->liga($rep), $this->liga($otro)]);
    }

    public function test_distrito_por_carpeta_es_opcional(): void
    {
        $carpeta = DB::table('mapared_proyects')->insertGetId(['name' => 'DISTRITO 2', 'classification' => 'network', 'created_at' => now(), 'updated_at' => now()]);
        $caja = $this->caja('Z908C1');
        DB::table('mapared_layers')->where('id', $caja)->update(['project_id' => $carpeta]);
        $a = $this->fila('D1Z908C1:1');
        $b = $this->fila('D2Z908C1:1');

        $svc = app(LigarNomenclaturaCajasService::class);
        $this->assertSame([], $svc->analizar()['ligas']);
        $this->assertSame([$caja => [$b]], $svc->analizar(true)['ligas']);
        $this->assertNull($this->liga($a));
        DB::table('mapared_proyects')->where('id', $carpeta)->delete();
    }

    public function test_el_buscador_explica_el_vacio_y_encuentra_las_cajas_ya_ligadas(): void
    {
        $caja = $this->caja('Z909C1');
        $this->caja('Z910C1', 'project');
        $this->fila('D1Z909C1:1');
        $buscador = app(BuscadorNomenclaturaService::class);

        $this->assertStringContainsString('todavía no está ligado', $buscador->buscar(null)['mensaje']);
        $this->assertStringContainsString('no está ligado a ella', $buscador->buscar('Z909C1')['mensaje']);
        $this->assertStringContainsString('en Proyectos', $buscador->buscar('Z910C1')['mensaje']);

        $svc = app(LigarNomenclaturaCajasService::class);
        $svc->aplicar($svc->analizar()['ligas']);

        $r = $buscador->buscar('Z909C1');
        $this->assertSame([$caja], array_column($r['data'], 'layer_id'));
        $this->assertArrayNotHasKey('mensaje', $r);
        $this->assertStringContainsString('coincide', $buscador->buscar('nada-de-nada')['mensaje']);
    }
}
