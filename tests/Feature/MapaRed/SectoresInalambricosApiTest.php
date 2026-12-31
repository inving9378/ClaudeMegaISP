<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedSectorInalambrico;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #4073 — CRUD de sectores inalámbricos (SectoresController): alta, edición, borrado y 403 para
 * quien solo tiene mapa_red_view. Datos inventados dentro de una transacción. Correr SOLO por nombre
 * de archivo (megaisp_test), nunca el directorio.
 */
class SectoresInalambricosApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $usuario = User::forceCreate([
            'name' => 'Prueba sectores',
            'login_user' => "prueba_sectores_{$n}",
            'email' => "prueba_sectores_{$n}@sistema.local",
            'estado' => 'activo',
        ]);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'nombre' => 'PRUEBA-SECTOR',
            'lat' => 19.4,
            'lng' => -99.1,
            'azimut_grados' => 90,
            'apertura_grados' => 60,
            'alcance_metros' => 1500,
            'altura_metros' => 25,
        ], $extra);
    }

    private function sector(): MapaRedSectorInalambrico
    {
        return MapaRedSectorInalambrico::create($this->datos());
    }

    public function test_alta_crea_el_sector_y_aparece_en_la_capa(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_sectores_manage']));

        $id = $this->postJson('/mapa-red/api/sectores', $this->datos())
            ->assertStatus(201)->assertJsonPath('nombre', 'PRUEBA-SECTOR')->json('id');

        $this->assertDatabaseHas('mapared_sectores_inalambricos', ['id' => $id, 'alcance_metros' => 1500]);
        $this->getJson('/mapa-red/api/sectores')->assertOk()->assertJsonPath('type', 'FeatureCollection');
    }

    public function test_alta_con_datos_invalidos_da_422(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_sectores_manage']));

        $this->postJson('/mapa-red/api/sectores', $this->datos(['lat' => 200, 'alcance_metros' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors(['lat', 'alcance_metros']);
        $this->postJson('/mapa-red/api/sectores', [])->assertStatus(422);
    }

    public function test_edicion_cambia_solo_lo_enviado(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_sectores_manage']));
        $sector = $this->sector();

        $this->putJson("/mapa-red/api/sectores/{$sector->id}", ['nombre' => 'PRUEBA-EDITADO', 'azimut_grados' => 180])
            ->assertOk()->assertJsonPath('nombre', 'PRUEBA-EDITADO');

        $this->assertDatabaseHas('mapared_sectores_inalambricos', [
            'id' => $sector->id, 'nombre' => 'PRUEBA-EDITADO', 'azimut_grados' => 180, 'alcance_metros' => 1500,
        ]);
        $this->putJson('/mapa-red/api/sectores/999999999', ['nombre' => 'X'])->assertNotFound();
    }

    public function test_borrado_elimina_el_sector(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_sectores_manage']));
        $sector = $this->sector();

        $this->deleteJson("/mapa-red/api/sectores/{$sector->id}")->assertOk()->assertJson(['ok' => true]);

        $this->assertDatabaseMissing('mapared_sectores_inalambricos', ['id' => $sector->id]);
        $this->deleteJson("/mapa-red/api/sectores/{$sector->id}")->assertNotFound();
    }

    public function test_sin_permiso_de_escritura_alta_edicion_y_borrado_dan_403(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $sector = $this->sector();

        $this->getJson('/mapa-red/api/sectores')->assertOk();
        $this->postJson('/mapa-red/api/sectores', $this->datos())->assertForbidden();
        $this->putJson("/mapa-red/api/sectores/{$sector->id}", ['nombre' => 'NO'])->assertForbidden();
        $this->deleteJson("/mapa-red/api/sectores/{$sector->id}")->assertForbidden();

        $this->assertDatabaseHas('mapared_sectores_inalambricos', ['id' => $sector->id, 'nombre' => 'PRUEBA-SECTOR']);
    }
}
