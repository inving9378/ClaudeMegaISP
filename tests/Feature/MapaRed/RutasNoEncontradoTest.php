<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1370 (decisión 1 de #1369): las 4 rutas que daban 500 con un id inexistente responden 404, como las demás desde #1336.
 * Usuario con los permisos de escritura del grupo de cada ruta (sin cambiar permisos). Correr por nombre en megaisp_test.
 */
class RutasNoEncontradoTest extends TestCase
{
    use DatabaseTransactions;

    private const NO_EXISTE = 999999999;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function editor(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate([
            'name' => 'Prueba 404 mapa', 'login_user' => "prueba_404_mapa_{$n}",
            'email' => "prueba_404_mapa_{$n}@sistema.local", 'estado' => 'activo',
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_las_cuatro_rutas_responden_404_si_el_elemento_no_existe(): void
    {
        $id = self::NO_EXISTE;

        // contenido-site
        $this->actingAs($this->editor(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/devices/{$id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/mapa-red/api/connections/{$id}")->assertNotFound();

        // carpeta-edit
        $this->actingAs($this->editor(['mapa_red_view', 'maps_folder_edit']));
        $this->putJson("/mapa-red/api/projects/{$id}", ['name' => 'X'])->assertNotFound();

        // caja-servicio
        $this->actingAs($this->editor(['mapa_red_view', 'maps_service_box_edit']));
        $this->postJson("/mapa-red/api/service-box/remove-client/{$id}", ['reason' => 'Prueba'])->assertNotFound();
    }
}
