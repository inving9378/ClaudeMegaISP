<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1461 — store/destroy/connectionsMultiple devuelven solo lo afectado, sin la capa. Datos sintéticos. */
class ConexionesRespuestaDeltaTest extends TestCase
{
    use DatabaseTransactions;

    private function puerto(string $tipo): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-DELTA', 'type' => 'splitter']);
        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $tipo, 'device_id' => $dev]);
    }

    private function datos(int $a, int $b): array
    {
        return ['from_id' => $a, 'from_type' => P::class, 'to_id' => $b, 'to_type' => P::class,
            'from_element' => "p$a", 'to_element' => "p$b", 'layer_id' => 0, 'data' => ['x' => 1]];
    }

    public function test_store_y_destroy_devuelven_solo_la_conexion(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->actingAs(\App\Models\User::forceCreate(['name' => 'Prueba delta', 'login_user' => 'prueba_delta_1461', 'email' => 'prueba_delta_1461@sistema.local', 'estado' => 'activo']));
        $c = new ConnectionsController();
        $r = $c->store(Request::create('/', 'POST', $this->datos($this->puerto('out'), $this->puerto('in'))))->getData(true);
        $this->assertTrue($r['delta']);
        $this->assertCount(1, $r['connections']);
        $this->assertArrayNotHasKey('devices', $r);
        $this->assertArrayNotHasKey('routes', $r);
        $id = $r['connections'][0]['id'];

        $d = (new ConnectionsController())->destroy($id)->getData(true);
        $this->assertSame([$id], $d['removed']);
        $this->assertArrayNotHasKey('devices', $d);
        $this->assertNull(DB::table('mapared_devices_ports_connections')->find($id));
    }

    public function test_multiple_devuelve_las_creadas_con_id(): void
    {
        $lista = [$this->datos($this->puerto('out'), $this->puerto('in')), $this->datos($this->puerto('out'), $this->puerto('in'))];
        $r = (new ConnectionsController())->connectionsMultiple(Request::create('/', 'POST', ['connections' => $lista]), 0)->getData(true);
        $this->assertCount(2, $r['connections']);
        $this->assertNotNull($r['connections'][0]['id']);
        $this->assertArrayNotHasKey('inputs', $r);
        $this->assertSame(['x' => 1], $r['connections'][0]['data']);
    }

    /** #2452 — restaurar, quitarVarias y restaurarVarias devuelven delta; el delta no consulta puerto por puerto. */
    public function test_restaurar_y_varias_devuelven_delta_sin_consulta_por_puerto(): void
    {
        $this->actingAs(\App\Models\User::forceCreate(['name' => 'Prueba delta', 'login_user' => 'prueba_delta_2452', 'email' => 'prueba_delta_2452@sistema.local', 'estado' => 'activo']));
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2452', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $ids = [];
        for ($n = 0; $n < 3; $n++) {
            $d = $this->datos($this->puerto('out'), $this->puerto('in'));
            $d['layer_id'] = $capa;
            $ids[] = (new ConnectionsController())->store(Request::create('/', 'POST', $d))->getData(true)['connections'][0]['id'];
        }

        $q = (new ConnectionsController())->quitarVarias(Request::create('/', 'POST', ['ids' => $ids]), $capa)->getData(true);
        $this->assertTrue($q['delta']);
        $this->assertEqualsCanonicalizing($ids, $q['removed']);
        $this->assertArrayNotHasKey('devices', $q);

        $r = (new ConnectionsController())->restaurar($ids[0])->getData(true);
        $this->assertTrue($r['delta']);
        $this->assertSame([$ids[0]], array_column($r['connections'], 'id'));
        $this->assertArrayNotHasKey('devices', $r);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $v = (new ConnectionsController())->restaurarVarias(Request::create('/', 'POST', ['ids' => [$ids[1], $ids[2]]]), $capa)->getData(true);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertTrue($v['delta']);
        $this->assertEqualsCanonicalizing([$ids[1], $ids[2]], array_column($v['connections'], 'id'));
        $this->assertArrayNotHasKey('devices', $v);
        $this->assertLessThan(40, $consultas, "Consultas: $consultas (no debe haber una por puerto)");
    }
}
