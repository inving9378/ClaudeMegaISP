<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Support\PermisoCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Permiso POR ACCIÓN de la caja de servicio (#1696 / #1702). El comodín `/mapa-red/**` de mapa_red_view también
 * cubre las rutas de la caja, así que el controlador revisa el permiso de cada acción: quitarle a un rol una sola
 * acción en Roles debe bloquearla aunque conserve ver el mapa y editar cajas. Datos ficticios.
 */
class PermisoCajaAccionTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-PERMISO-CAJA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => '[]', 'data' => json_encode(['name' => 'PRUEBA-CAJA']), 'text' => 'PRUEBA-CAJA',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate([
            'name' => 'Prueba permiso caja', 'login_user' => "prueba_permiso_caja_{$n}",
            'email' => "prueba_permiso_caja_{$n}@sistema.local", 'estado' => 'activo',
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_sin_el_permiso_de_la_accion_se_bloquea_aunque_vea_el_mapa_y_edite_cajas(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_service_box_edit']));

        $r = $this->postJson("/mapa-red/api/cajas/{$this->caja}/acciones/fusionar", []);
        $this->assertSame(403, $r->status());
        $this->assertSame(PermisoCaja::MENSAJE, $r->json('message'));

        $r = $this->postJson("/mapa-red/api/cajas/{$this->caja}/zona/encender", ['cliente_id' => 1]);
        $this->assertSame(403, $r->status());
        $this->assertSame(PermisoCaja::MENSAJE, $r->json('message'));
    }

    public function test_con_el_permiso_de_la_accion_pasa_el_candado(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_service_box_edit', 'mapa_red.caja.fusion.crear', 'mapa_red.caja.encender.crear']));

        // Sin datos válidos la acción responde 4xx de validación o conflicto, pero NO el 403 del permiso.
        $this->assertNotSame(403, $this->postJson("/mapa-red/api/cajas/{$this->caja}/acciones/fusionar", [])->status());
        $this->assertNotSame(403, $this->postJson("/mapa-red/api/cajas/{$this->caja}/zona/encender", ['cliente_id' => 1])->status());
    }
}
