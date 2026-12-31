<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\ReclasificarProyectosARedService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** #1936 — reclasificar Proyectos a Red: dry-run, aplicar, idempotencia, respaldo, reversa y ambiguos. Datos inventados. */
class ReclasificarProyectosARedTest extends TestCase
{
    private array $ids = [];
    private array $tablas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        DB::table('mapared_layers')->delete();
    }

    protected function tearDown(): void
    {
        foreach (Schema::getConnection()->getDoctrineSchemaManager()->listTableNames() as $t) {
            if (str_starts_with($t, 'mapared_layers_respaldo_')) {
                Schema::drop($t);
            }
        }
        DB::table('mapared_layers')->delete();
        parent::tearDown();
    }

    private function caja(string $dialog, string $clas, string $nombre, ?int $padre = 1, int $puertos = 8): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => $dialog, 'classification' => $clas, 'project_id' => $padre, 'inputs' => $puertos,
            'data' => json_encode(['name' => $nombre]),
        ]);
    }

    private function escenario(): array
    {
        return [
            'mover' => $this->caja('service_box', 'project', 'Z1C1'),
            'mover2' => $this->caja('junction_box', 'project', 'Empalme demo'),
            'pend' => $this->caja('service_box', 'project', 'Z1C2 PEN'),
            'sinpadre' => $this->caja('service_box', 'project', 'Z1C3', null),
            'sinpuertos' => $this->caja('service_box', 'project', 'Z1C4', 1, 0),
            'rep1' => $this->caja('service_box', 'project', 'Z2C1'),
            'rep2' => $this->caja('service_box', 'project', 'Z2C1'),
            'red' => $this->caja('service_box', 'network', 'Z3C1'),
        ];
    }

    private function clas(int $id): string
    {
        return DB::table('mapared_layers')->where('id', $id)->value('classification');
    }

    public function test_dry_run_no_escribe(): void
    {
        $this->escenario();
        $antes = DB::table('mapared_layers')->orderBy('id')->get()->toArray();
        $this->artisan('mapared:reclasificar-proyectos-a-red')->assertExitCode(0);
        $this->assertEquals($antes, DB::table('mapared_layers')->orderBy('id')->get()->toArray());
    }

    public function test_aplicar_mueve_no_pendientes_y_lista_ambiguos_sin_tocarlos(): void
    {
        $e = $this->escenario();
        $r = app(ReclasificarProyectosARedService::class)->analizar();
        $this->assertEqualsCanonicalizing([$e['mover'], $e['mover2']], $r['mover']);
        $this->assertSame([$e['pend']], $r['quedan_pendiente']);
        $this->assertSame([$e['sinpadre']], $r['ambiguos']['sin_padre']);
        $this->assertSame([$e['sinpuertos']], $r['ambiguos']['sin_puertos']);
        $this->assertEqualsCanonicalizing([$e['rep1'], $e['rep2']], $r['ambiguos']['clave_repetida']);

        $this->artisan('mapared:reclasificar-proyectos-a-red', ['--aplicar' => true])->assertExitCode(0);
        $this->assertSame('network', $this->clas($e['mover']));
        $this->assertSame('network', $this->clas($e['mover2']));
        foreach (['pend', 'sinpadre', 'sinpuertos', 'rep1', 'rep2'] as $k) {
            $this->assertSame('project', $this->clas($e[$k]), $k);
        }
    }

    public function test_idempotente_respaldo_y_reversa(): void
    {
        $e = $this->escenario();
        $svc = app(ReclasificarProyectosARedService::class);
        [$tabla, $n] = $svc->aplicar();
        $this->assertSame(2, $n);
        $this->assertTrue(Schema::hasTable($tabla));
        $this->assertSame(2, DB::table($tabla)->where('classification_anterior', 'project')->count());

        [$t2, $n2] = $svc->aplicar();
        $this->assertSame(0, $n2);
        $this->assertNull($t2);

        $this->assertSame(2, $svc->revertir($tabla));
        $this->assertSame('project', $this->clas($e['mover']));
        $this->assertSame('project', $this->clas($e['mover2']));
        $this->assertSame('network', $this->clas($e['red']));
    }

    /** #3376 — con el flag apagado, la misma Z#C# en dos distritos sigue siendo clave repetida (criterio anterior). */
    public function test_flag_apagado_zona_caja_repetida_entre_distritos_es_ambigua(): void
    {
        config(['mapared.ligar_nomenclatura_clave_con_distrito' => false]);
        $a = $this->caja('service_box', 'project', 'D1Z5C1');
        $b = $this->caja('service_box', 'project', 'D2Z5C1');
        $r = (new ReclasificarProyectosARedService())->analizar();
        $this->assertEqualsCanonicalizing([$a, $b], $r['ambiguos']['clave_repetida']);
        $this->assertSame([], $r['mover']);
    }

    /** #3376 — con el flag encendido, distinto distrito = cajas distintas (se mueven); mismo distrito repetido = ambigua. */
    public function test_flag_encendido_distingue_distritos_y_deja_ambiguo_el_repetido_en_el_mismo(): void
    {
        config(['mapared.ligar_nomenclatura_clave_con_distrito' => true]);
        $a = $this->caja('service_box', 'project', 'D1Z5C1');
        $b = $this->caja('service_box', 'project', 'D2Z5C1');
        $c = $this->caja('service_box', 'project', 'D3Z6C1');
        $d = $this->caja('service_box', 'project', 'D3Z6C1');
        $r = (new ReclasificarProyectosARedService())->analizar();
        $this->assertEqualsCanonicalizing([$a, $b], $r['mover']);
        $this->assertEqualsCanonicalizing([$c, $d], $r['ambiguos']['clave_repetida']);
    }
}
