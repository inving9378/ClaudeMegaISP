<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\ProyectosARedService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** #2859 — mapared:proyectos-a-red: pasar a Red lo de Proyectos. Datos inventados. Correr SOLO por nombre de archivo. */
class ProyectosARedTest extends TestCase
{
    use DatabaseTransactions;

    private int $cable;
    private int $caja;
    private int $nota;
    private int $pendiente;
    private int $kmz;
    private int $igual;
    private int $repA;
    private int $repB;
    private int $carpeta;
    private array $respaldosAntes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->respaldosAntes = glob(storage_path('app/mapared/respaldos/proyectos-a-red-*.json')) ?: [];
        $now = now()->toDateTimeString();
        $t = 'PRUEBA '.strtoupper(substr(md5((string) microtime(true)), 0, 8));
        $this->carpeta = DB::table('mapared_proyects')->insertGetId(['name' => "Carpeta {$t}", 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = fn (string $nombre, array $x = []) => DB::table('mapared_layers')->insertGetId($x + [
            'project_id' => $this->carpeta, 'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'text' => 'X',
            'dialog' => 'service_box', 'classification' => 'project', 'data' => json_encode(['name' => $nombre]),
            'coords' => json_encode(['lat' => 19.0, 'lng' => -99.0]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->cable = $capa("TRONCAL {$t}", ['dialog' => 'route', 'type' => 'polyline', 'coords' => json_encode([['lat' => 19.0, 'lng' => -99.0], ['lat' => 19.001, 'lng' => -99.0]])]);
        $this->caja = $capa("Z9901C1 CAJA UNO {$t}");
        $this->nota = $capa("NOTA {$t}", ['dialog' => 'note', 'project_id' => null]);
        $this->pendiente = $capa("Z9901C2 CAJA DOS {$t} PEND");
        $this->kmz = $capa("PUNTO {$t}", ['dialog' => 'kmz']);
        $capa("CAJA IGUAL {$t}", ['classification' => 'network']);
        $this->igual = $capa("CAJA IGUAL {$t}");
        $this->repA = $capa("Z9901C4 REPETIDA A {$t}");
        $this->repB = $capa("Z9901C4 REPETIDA B {$t}");
    }

    protected function tearDown(): void
    {
        foreach (array_diff(glob(storage_path('app/mapared/respaldos/proyectos-a-red-*.json')) ?: [], $this->respaldosAntes) as $f) {
            File::delete($f);
        }
        parent::tearDown();
    }

    private function clase(int $id): string
    {
        return (string) DB::table('mapared_layers')->where('id', $id)->value('classification');
    }

    private function mios(): array
    {
        return [$this->cable, $this->caja, $this->nota, $this->pendiente, $this->kmz, $this->igual, $this->repA, $this->repB];
    }

    public function test_vista_previa_no_escribe_y_deja_en_proyectos_los_cuatro_grupos(): void
    {
        $p = app(ProyectosARedService::class)->propuesta();

        foreach ([$this->cable, $this->caja, $this->nota] as $id) {
            $this->assertContains($id, $p['mover']);
        }
        foreach ([$this->pendiente, $this->kmz, $this->igual, $this->repA, $this->repB] as $id) {
            $this->assertContains($id, $p['quedan']);
        }
        foreach ($this->mios() as $id) {
            $this->assertSame('project', $this->clase($id), 'la vista previa no cambia nada');
        }
        $this->assertSame($this->respaldosAntes, glob(storage_path('app/mapared/respaldos/proyectos-a-red-*.json')) ?: []);
    }

    public function test_aplicar_solo_cambia_la_clasificacion_con_respaldo_e_historial_y_es_idempotente(): void
    {
        $svc = app(ProyectosARedService::class);
        $antes = DB::table('mapared_layers')->whereIn('id', [$this->cable, $this->caja])->get(['id', 'project_id', 'coords', 'data'])->keyBy('id');
        $r = $svc->aplicar([$this->cable, $this->caja, $this->nota]);

        $this->assertSame(3, $r['movidas']);
        foreach ([$this->cable, $this->caja, $this->nota] as $id) {
            $this->assertSame('network', $this->clase($id));
        }
        foreach ([$this->pendiente, $this->kmz, $this->igual, $this->repA, $this->repB] as $id) {
            $this->assertSame('project', $this->clase($id));
        }
        foreach ($antes as $id => $fila) {
            $despues = DB::table('mapared_layers')->where('id', $id)->first(['project_id', 'coords', 'data']);
            $this->assertEquals($fila->project_id, $despues->project_id, 'conserva su carpeta');
            $this->assertSame($fila->coords, $despues->coords);
            $this->assertSame($fila->data, $despues->data);
        }
        $this->assertSame(0, DB::table('mapared_devices')->where('layer_id', $this->caja)->count(), 'no dispara el guardado (no crea charolas)');
        $this->assertTrue(DB::table('mapared_historial')->where('entidad_tipo', MapaRedLayer::class)->where('entidad_id', $this->cable)
            ->where('campo', 'classification')->where('valor_nuevo', 'network')->exists());

        $j = json_decode(File::get($r['archivo']), true);
        $this->assertSame(ProyectosARedService::TIPO_RESPALDO, $j['tipo']);
        $this->assertSame('aplicado', $j['estado']);
        $this->assertEqualsCanonicalizing([$this->cable, $this->caja, $this->nota], $j['ids']);

        $otra = $svc->aplicar([$this->cable, $this->caja, $this->nota]);
        $this->assertSame(['archivo' => null, 'movidas' => 0], $otra, 'correrlo dos veces no hace nada de más');
        $p = $svc->propuesta();
        $this->assertEmpty(array_intersect([$this->cable, $this->caja, $this->nota], $p['mover']));
    }

    public function test_incluir_un_grupo_o_todo(): void
    {
        $svc = app(ProyectosARedService::class);
        $p = $svc->propuesta(['pendientes']);
        $this->assertContains($this->pendiente, $p['mover']);
        $this->assertContains($this->kmz, $p['quedan']);

        $todo = $svc->propuesta(ProyectosARedService::GRUPOS);
        foreach ($this->mios() as $id) {
            $this->assertContains($id, $todo['mover']);
        }
    }

    public function test_deshacer_regresa_exacto_respeta_cajas_con_clientes_y_es_idempotente(): void
    {
        $svc = app(ProyectosARedService::class);
        $r = $svc->aplicar([$this->cable, $this->caja, $this->nota]);
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);
        $cliente = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('nomenclatures')->insert(['name' => 'Z9901C1-1', 'client_id' => $cliente, 'mapared_layer_id' => $this->caja, 'created_at' => now(), 'updated_at' => now()]);

        $d = $svc->deshacer($r['archivo']);
        $this->assertNull($d['error']);
        $this->assertSame(2, $d['restauradas']);
        $this->assertSame(1, $d['con_clientes']);
        $this->assertSame('project', $this->clase($this->cable));
        $this->assertSame('project', $this->clase($this->nota));
        $this->assertSame('network', $this->clase($this->caja), 'una caja con clientes no regresa a Proyectos');

        $otra = $svc->deshacer($r['archivo']);
        $this->assertSame(0, $otra['restauradas']);
    }

    public function test_deshacer_rechaza_un_archivo_que_no_es_su_respaldo(): void
    {
        $f = storage_path('app/mapared/respaldos/proyectos-a-red-ajeno-prueba.json');
        File::ensureDirectoryExists(dirname($f));
        File::put($f, json_encode(['tipo' => 'distancia-entradas', 'filas' => []]));
        $this->assertNotNull(app(ProyectosARedService::class)->deshacer($f)['error']);
        File::delete($f);
    }

    public function test_comando_vista_previa_y_grupo_desconocido(): void
    {
        $this->artisan('mapared:proyectos-a-red')->expectsOutputToContain('Vista previa: no se escribió nada')->assertSuccessful();
        $this->assertSame('project', $this->clase($this->cable));
        $this->artisan('mapared:proyectos-a-red --incluir=otro')->assertFailed();
    }
}
