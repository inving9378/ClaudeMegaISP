<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3252 — catálogo «Tipos de caja»: guardar devuelve el registro completo. Correr SOLO por nombre de archivo. */
class CatalogoTiposCajaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $usuario = User::forceCreate([
            'name' => 'Prueba tipos caja', 'login_user' => 'prueba_tipos_caja',
            'email' => 'prueba_tipos_caja@sistema.local', 'estado' => 'activo',
        ]);
        foreach (['mapa_red_view', 'mapa_red_catalogo_view', 'mapa_red_catalogo_manage'] as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $usuario->givePermissionTo($permiso);
        }
        $this->actingAs($usuario);
    }

    /** La pantalla pone en la tabla la respuesta del guardado sin volver a pedir el catálogo. */
    public function test_alta_y_edicion_devuelven_lo_mismo_que_la_lista(): void
    {
        $campos = [
            'nombre' => 'PRUEBA-TIPO', 'capacidad_puertos' => 16, 'capacidad_fusiones' => 48,
            'ip_rating' => 'IP65', 'ik_rating' => null,
        ];
        $alta = $this->postJson('/mapa-red/api/catalogos/cajas', $campos)->assertCreated()->json();
        $this->assertEquals($campos, array_intersect_key($alta, $campos));

        $cambios = ['nombre' => 'PRUEBA-TIPO-2', 'capacidad_fusiones' => 24] + $campos;
        $edicion = $this->putJson("/mapa-red/api/catalogos/cajas/{$alta['id']}", $cambios)->assertOk()->json();
        $this->assertEquals($cambios, array_intersect_key($edicion, $cambios));

        $fila = collect($this->getJson('/mapa-red/api/catalogos/cajas')->assertOk()->json())->firstWhere('id', $alta['id']);
        $this->assertEquals($fila, $edicion);
    }
}
