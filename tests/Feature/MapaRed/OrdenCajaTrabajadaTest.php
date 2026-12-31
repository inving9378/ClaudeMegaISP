<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #3255 — la orden de planta externa guarda la caja y sale en su Historial. Datos inventados; solo megaisp_test. */
class OrdenCajaTrabajadaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        // El alcance por equipo tiene sus propias pruebas.
        $alcance = $this->mock(AlcanceOrdenesService::class);
        $alcance->shouldReceive('colaboradorIdsVisibles')->andReturn(null);
        $alcance->shouldReceive('colaboradorIdsDelEquipo')->andReturn(null);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => "Prueba C{$n}", 'login_user' => "prueba_caja_{$n}", 'email' => "prueba_caja_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function caja(string $dialog, string $nombre): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name',
            'coords' => '[]', 'dialog' => $dialog, 'data' => json_encode(['name' => $nombre]), 'text' => 'X']);
    }

    private function orden(string $area, string $estado = 'InProgress'): int
    {
        $tipo = DB::table('talento_work_order_types')->insertGetId(['name' => "Tipo prueba {$area}", 'area' => $area, 'points' => 0]);

        return DB::table('tasks')->insertGetId(['title' => 'Orden de prueba', 'talento_type_id' => $tipo, 'status' => $estado,
            'start_date' => '2027-04-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function refsDe(int $caja): array
    {
        return array_column($this->getJson("/mapa-red/api/cajas/{$caja}/ordenes")->assertOk()->json('datos'), 'ref');
    }

    public function test_la_caja_guardada_en_la_orden_sale_en_su_historial_y_se_puede_quitar(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'talento.work_orders.view', 'talento.ordenes.editar']));
        $servicio = $this->caja('service_box', 'Zzprueba servicio');
        $empalme = $this->caja('junction_box', 'Zzprueba empalme');

        foreach ([$servicio, $empalme] as $caja) {
            $orden = $this->orden('planta_externa');
            $this->assertNotContains("T-{$orden}", $this->refsDe($caja));

            $this->putJson("/talento/api/ordenes/{$orden}/caja", ['caja_id' => $caja])->assertOk()
                ->assertJsonPath('caja_trabajada.id', $caja);
            $this->assertContains("T-{$orden}", $this->refsDe($caja));

            // Cerrada la orden, sigue en el historial.
            DB::table('tasks')->where('id', $orden)->update(['status' => 'Done']);
            $this->assertContains("T-{$orden}", $this->refsDe($caja));

            $this->putJson("/talento/api/ordenes/{$orden}/caja", ['caja_id' => null])->assertOk();
            $this->assertNotContains("T-{$orden}", $this->refsDe($caja));
        }

        $this->assertSame([$servicio, $empalme], array_column($this->getJson('/talento/api/ordenes/cajas?q=zzprueba')->assertOk()->json(), 'id'));
    }

    public function test_solo_planta_externa_solo_cajas_y_solo_quien_puede(): void
    {
        $caja = $this->caja('service_box', 'Zzprueba');
        $externa = $this->orden('planta_externa');
        $cliente = $this->orden('cliente');
        $poste = $this->caja('post', 'Zzprueba poste');

        $this->actingAs($this->usuario(['talento.work_orders.view']));
        $this->putJson("/talento/api/ordenes/{$externa}/caja", ['caja_id' => $caja])->assertForbidden();

        // Quien la tiene asignada la liga sin permiso de editar órdenes.
        $tecnico = $this->usuario(['talento.work_orders.view']);
        DB::table('task_user')->insert(['task_id' => $externa, 'user_id' => $tecnico->id]);
        $this->actingAs($tecnico);
        $this->putJson("/talento/api/ordenes/{$externa}/caja", ['caja_id' => $poste])->assertStatus(422);
        $this->putJson("/talento/api/ordenes/{$externa}/caja", ['caja_id' => $caja])->assertOk();
        $this->assertSame($caja, (int) DB::table('tasks')->where('id', $externa)->value('caja_id'));

        $this->actingAs($this->usuario(['talento.work_orders.view', 'talento.ordenes.editar']));
        $this->putJson("/talento/api/ordenes/{$cliente}/caja", ['caja_id' => $caja])->assertForbidden();
    }

    /** #3305 — los endpoints de la app de campo siguen la misma regla que la web. */
    public function test_la_app_busca_y_guarda_la_caja_solo_quien_puede(): void
    {
        $caja = $this->caja('service_box', 'Zzprueba app');
        $poste = $this->caja('post', 'Zzprueba poste');
        $orden = $this->orden('planta_externa');
        $tecnico = $this->usuario([]);

        Sanctum::actingAs($tecnico);
        $this->getJson("/talento/api/ots/{$orden}/cajas?q=zzprueba")->assertForbidden();
        $this->putJson("/talento/api/ots/{$orden}/caja", ['caja_id' => $caja])->assertForbidden();

        DB::table('task_user')->insert(['task_id' => $orden, 'user_id' => $tecnico->id]);
        $this->assertSame([$caja], array_column($this->getJson("/talento/api/ots/{$orden}/cajas?q=zzprueba")->assertOk()->json('cajas'), 'id'));
        $this->putJson("/talento/api/ots/{$orden}/caja", ['caja_id' => $poste])->assertStatus(422);
        $this->putJson("/talento/api/ots/{$orden}/caja", ['caja_id' => $caja])->assertOk()->assertJsonPath('caja_trabajada.id', $caja);
        $this->putJson("/talento/api/ots/{$orden}/caja", ['caja_id' => null])->assertOk()->assertJsonPath('caja_trabajada', null);
    }
}
