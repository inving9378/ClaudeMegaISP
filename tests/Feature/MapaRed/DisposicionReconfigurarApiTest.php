<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\ReconfigurarDisposicionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1674 (S8 de #1666) — endpoints de «Reconfigurar disposición». Equipos sintéticos en transacción.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class DisposicionReconfigurarApiTest extends TestCase
{
    use DatabaseTransactions;

    private array $respaldos = [];
    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-RECONF-API', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'site', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]), 'data' => json_encode([]),
            'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->respaldos as $f) {
            File::delete(storage_path('app/mapared/respaldos/'.$f));
        }
        parent::tearDown();
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba reconf', 'login_user' => "prueba_reconf_api_{$n}", 'email' => "prueba_reconf_api_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function odf(array $data = ['columns' => 12, 'rows' => 4]): int
    {
        $now = now()->toDateTimeString();
        $id = DB::table('mapared_devices')->insertGetId([
            'name' => 'PRUEBA-odf', 'type' => 'organizer', 'position_x' => 1, 'position_y' => 1, 'layer_id' => $this->site,
            'data' => json_encode($data), 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['in', 'out'] as $t) {
            for ($i = 1; $i <= 48; $i++) {
                DB::table('mapared_devices_ports')->insert(['name' => "$i", 'type' => $t, 'vista' => 'atras', 'device_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        return $id;
    }

    private function data(int $id): array
    {
        return json_decode(DB::table('mapared_devices')->where('id', $id)->value('data'), true);
    }

    public function test_vista_previa_no_escribe(): void
    {
        $id = $this->odf();
        $antes = DB::table('mapared_devices')->where('id', $id)->value('data');
        $u = $this->usuario(['mapa_red_view']);
        $this->actingAs($u)->getJson("/mapa-red/api/devices/{$id}/reconfigurar-disposicion")->assertOk()->assertJsonPath('equipo.estado', 'cambia');
        $r = $this->actingAs($u)->getJson("/mapa-red/api/layers/{$this->site}/reconfigurar-disposicion")->assertOk();
        $this->assertSame($id, $r->json('equipos.0.id'));
        $this->assertSame($antes, DB::table('mapared_devices')->where('id', $id)->value('data'));
    }

    public function test_aplicar_solo_los_confirmados_y_deshacer(): void
    {
        $a = $this->odf();
        $b = $this->odf();
        $antesA = $this->data($a);
        $u = $this->usuario(['mapa_red_view', 'maps_site_edit']);
        $r = $this->actingAs($u)->postJson('/mapa-red/api/reconfigurar-disposicion/aplicar', ['ids' => [$a], 'site' => $this->site]);
        $r->assertOk()->assertJsonPath("equipos.{$a}", 'aplicado');
        $this->assertNull($r->json("equipos.{$b}"));
        $this->respaldos[] = $r->json('respaldo');
        $this->assertTrue($this->data($a)['buffer12']);
        $this->assertArrayNotHasKey('buffer12', $this->data($b));

        $this->actingAs($u)->postJson('/mapa-red/api/reconfigurar-disposicion/deshacer', ['respaldo' => $r->json('respaldo')])->assertOk()->assertJsonPath("equipos.{$a}", 'restaurado');
        $this->assertSame($antesA, $this->data($a));
    }

    public function test_deshacer_rechaza_rutas_raras(): void
    {
        $u = $this->usuario(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u)->postJson('/mapa-red/api/reconfigurar-disposicion/deshacer', ['respaldo' => '../../.env'])->assertStatus(422);
    }

    public function test_sin_permiso_de_escritura_es_403(): void
    {
        $id = $this->odf();
        $antes = DB::table('mapared_devices')->where('id', $id)->value('data');
        $u = $this->usuario(['mapa_red_view']);
        $this->actingAs($u)->postJson('/mapa-red/api/reconfigurar-disposicion/aplicar', ['ids' => [$id]])->assertStatus(403);
        $this->actingAs($u)->postJson('/mapa-red/api/reconfigurar-disposicion/deshacer', ['respaldo' => 'disposicion-20260101-000000.json'])->assertStatus(403);
        $this->assertSame($antes, DB::table('mapared_devices')->where('id', $id)->value('data'));
    }
}
