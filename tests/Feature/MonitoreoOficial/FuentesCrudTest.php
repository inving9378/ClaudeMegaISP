<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3830: CRUD de fuentes oficiales de Monitoreo Oficial (guardarFuente, actualizarFuente, eliminarFuente).
 * Solo pruebas, datos inventados creados por la propia prueba (se deshacen con la transacción).
 * Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class FuentesCrudTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(bool $puedeGestionar = true): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($puedeGestionar) {
            Permission::firstOrCreate(['name' => 'monitoring.manage_sources', 'guard_name' => 'web']);
            $u->givePermissionTo('monitoring.manage_sources');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'authority' => 'Autoridad inventada',
            'name' => 'Fuente 3830 ' . Str::random(6),
            'source_type' => 'manual_pdf',
            'status' => 'disponible',
        ], $extra);
    }

    private function fuente(): int
    {
        return DB::table('monitoring_sources')->insertGetId([
            'authority' => 'AUT3830', 'name' => 'Fuente base ' . Str::random(6), 'source_type' => 'manual_pdf',
            'status' => 'disponible', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_alta_de_fuente_la_guarda_y_redirige_a_configuracion(): void
    {
        $d = $this->datos(['source_type' => 'url', 'base_url' => 'https://ejemplo.test/portal']);

        $r = $this->actingAs($this->usuario())->post('/monitoreo-oficial/fuentes', $d);

        $r->assertRedirect(route('monitoreo-oficial.configuracion'));
        $this->assertDatabaseHas('monitoring_sources', [
            'name' => $d['name'], 'source_type' => 'url', 'base_url' => 'https://ejemplo.test/portal', 'status' => 'disponible',
        ]);
    }

    public function test_alta_acepta_cada_tipo_valido(): void
    {
        $u = $this->usuario();
        foreach (['manual_pdf', 'url', 'siga', 'vidoc', 'gaceta'] as $tipo) {
            $d = $this->datos(['source_type' => $tipo]);
            $this->actingAs($u)->post('/monitoreo-oficial/fuentes', $d)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('monitoring_sources', ['name' => $d['name'], 'source_type' => $tipo]);
        }
    }

    public function test_alta_rechaza_tipo_invalido_y_campos_obligatorios(): void
    {
        $u = $this->usuario();
        $antes = DB::table('monitoring_sources')->count();

        $this->actingAs($u)->post('/monitoreo-oficial/fuentes', $this->datos(['source_type' => 'ftp']))
            ->assertSessionHasErrors('source_type');
        $this->actingAs($u)->post('/monitoreo-oficial/fuentes', $this->datos(['status' => 'rara']))
            ->assertSessionHasErrors('status');
        $this->actingAs($u)->post('/monitoreo-oficial/fuentes', $this->datos(['base_url' => 'no-es-url']))
            ->assertSessionHasErrors('base_url');
        $this->actingAs($u)->post('/monitoreo-oficial/fuentes', ['source_type' => 'url'])
            ->assertSessionHasErrors(['authority', 'name', 'status']);

        $this->assertSame($antes, DB::table('monitoring_sources')->count());
    }

    public function test_sin_permiso_no_puede_crear_actualizar_ni_eliminar(): void
    {
        $u = $this->usuario(false);
        $id = $this->fuente();

        $this->actingAs($u)->post('/monitoreo-oficial/fuentes', $this->datos())->assertForbidden();
        $this->actingAs($u)->put("/monitoreo-oficial/fuentes/$id", $this->datos())->assertForbidden();
        $this->actingAs($u)->delete("/monitoreo-oficial/fuentes/$id")->assertForbidden();
        $this->assertDatabaseHas('monitoring_sources', ['id' => $id]);
    }

    public function test_actualizar_fuente_cambia_sus_datos_y_valida_el_tipo(): void
    {
        $u = $this->usuario();
        $id = $this->fuente();

        $d = $this->datos(['source_type' => 'gaceta', 'status' => 'inactiva']);
        $this->actingAs($u)->put("/monitoreo-oficial/fuentes/$id", $d)
            ->assertRedirect(route('monitoreo-oficial.configuracion'));
        $this->assertDatabaseHas('monitoring_sources', ['id' => $id, 'name' => $d['name'], 'source_type' => 'gaceta', 'status' => 'inactiva']);

        $this->actingAs($u)->put("/monitoreo-oficial/fuentes/$id", $this->datos(['source_type' => 'xml']))
            ->assertSessionHasErrors('source_type');
        $this->assertDatabaseHas('monitoring_sources', ['id' => $id, 'source_type' => 'gaceta']);
    }

    public function test_actualizar_fuente_inexistente_da_404(): void
    {
        $this->actingAs($this->usuario())->put('/monitoreo-oficial/fuentes/999999999', $this->datos())->assertNotFound();
    }

    public function test_eliminar_fuente_deja_source_id_en_null_en_sus_expedientes(): void
    {
        $u = $this->usuario();
        $id = $this->fuente();
        $caso = DB::table('monitoring_cases')->insertGetId([
            'source_id' => $id, 'name' => 'Expediente 3830', 'authority' => 'AUT3830',
            'case_number' => 'T3830', 'monitoring_status' => 'activo', 'is_demo' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($u)->delete("/monitoreo-oficial/fuentes/$id")
            ->assertRedirect(route('monitoreo-oficial.configuracion'));

        $this->assertDatabaseMissing('monitoring_sources', ['id' => $id]);
        $this->assertDatabaseHas('monitoring_cases', ['id' => $caso, 'source_id' => null]);
    }

    public function test_eliminar_fuente_inexistente_da_404(): void
    {
        $this->actingAs($this->usuario())->delete('/monitoreo-oficial/fuentes/999999999')->assertNotFound();
    }
}
