<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 7-dic-2026: pantalla de Administración → Roles. La lista trae cuántos permisos y usuarios tiene cada rol, y los
 * roles que el sistema busca por su nombre no se renombran ni se borran. Datos sintéticos; correr SOLO por nombre
 * de archivo contra megaisp_test.
 */
class RolesPantallaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    private function usuario(?string $rol = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $rol && $u->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_la_lista_trae_conteos_y_marca_los_roles_del_sistema(): void
    {
        $this->actingAs($this->usuario('super-administrator'));
        $propio = Role::create(['name' => 'Rol sintético ' . Str::random(5), 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Mostrador', 'guard_name' => 'web']);
        $this->usuario($propio->name);

        $lista = collect($this->getJson('/administracion/rol/get-all')->assertOk()->json())->keyBy('name');

        $this->assertSame(1, $lista[$propio->name]['users_count']);
        $this->assertSame(0, $lista[$propio->name]['permissions_count']);
        $this->assertFalse($lista[$propio->name]['del_sistema']);
        $this->assertTrue($lista['Mostrador']['del_sistema']);
        $this->assertArrayHasKey('permissions_count', $lista['Mostrador']);
    }

    public function test_un_rol_del_sistema_no_se_renombra_ni_se_borra_y_uno_propio_si(): void
    {
        $this->actingAs($this->usuario('super-administrator'));
        $sistema = Role::firstOrCreate(['name' => 'TECNICO_PLANTA', 'guard_name' => 'web']);
        $propio = Role::create(['name' => 'Rol sintético ' . Str::random(5), 'guard_name' => 'web']);

        $this->postJson("/administracion/rol/update-role/{$sistema->id}", ['name' => 'Técnico de planta'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'El sistema usa el rol «TECNICO_PLANTA» por su nombre y no se puede renombrar. Crea un rol nuevo si necesitas otro nombre.']);
        $this->assertSame('TECNICO_PLANTA', $sistema->fresh()->name);
        // Guardar el mismo nombre no es renombrar.
        $this->postJson("/administracion/rol/update-role/{$sistema->id}", ['name' => 'TECNICO_PLANTA'])->assertOk();

        $this->deleteJson("/administracion/rol/destroy/{$sistema->id}")->assertStatus(422);
        $this->assertNotNull($sistema->fresh());

        // Un nombre que ya existe no se repite.
        $this->postJson("/administracion/rol/update-role/{$propio->id}", ['name' => 'TECNICO_PLANTA'])
            ->assertStatus(422)->assertJsonFragment(['name' => ['Ya existe un rol con ese nombre.']]);

        $nuevo = 'Rol sintético renombrado ' . Str::random(4);
        $this->postJson("/administracion/rol/update-role/{$propio->id}", ['name' => $nuevo])->assertOk();
        $this->assertSame($nuevo, $propio->fresh()->name);

        $this->deleteJson("/administracion/rol/destroy/{$propio->id}")->assertOk();
        $this->assertNull(Role::find($propio->id));
    }

    public function test_un_rol_con_usuarios_no_se_borra_y_lo_dice(): void
    {
        $this->actingAs($this->usuario('super-administrator'));
        $propio = Role::create(['name' => 'Rol sintético ' . Str::random(5), 'guard_name' => 'web']);
        $this->usuario($propio->name);

        $this->deleteJson("/administracion/rol/destroy/{$propio->id}")
            ->assertStatus(422)->assertJsonFragment(['message' => 'El rol tiene usuarios asignados y no se puede eliminar. Cámbialos de rol primero.']);
        $this->assertNotNull(Role::find($propio->id));
    }

    // 8-dic-2026: «Para qué es» se escribe al crear y al editar, también en un rol del sistema (su nombre no cambia).
    public function test_la_descripcion_se_guarda_y_el_alta_devuelve_el_id(): void
    {
        $this->actingAs($this->usuario('super-administrator'));
        $nombre = 'Rol sintético ' . Str::random(5);

        $alta = $this->postJson('/administracion/rol/add', ['name' => $nombre, 'descripcion' => '  Para probar la pantalla  '])
            ->assertOk()->json();
        $rol = Role::findByName($nombre, 'web');
        $this->assertSame($rol->id, $alta['id']);
        $this->assertSame('Para probar la pantalla', $rol->descripcion);

        $sistema = Role::firstOrCreate(['name' => 'Mostrador', 'guard_name' => 'web']);
        $this->postJson("/administracion/rol/update-role/{$sistema->id}", ['name' => 'Mostrador', 'descripcion' => 'Cobra en caja'])
            ->assertOk();
        $this->assertSame('Cobra en caja', $sistema->fresh()->descripcion);

        $lista = collect($this->getJson('/administracion/rol/get-all')->assertOk()->json())->keyBy('name');
        $this->assertSame('Cobra en caja', $lista['Mostrador']['descripcion']);

        // Vacía la borra; sin el campo no se toca.
        $this->postJson("/administracion/rol/update-role/{$sistema->id}", ['name' => 'Mostrador', 'descripcion' => ''])->assertOk();
        $this->assertNull($sistema->fresh()->descripcion);
        $sistema->forceFill(['descripcion' => 'Sigue'])->save();
        $this->postJson("/administracion/rol/update-role/{$sistema->id}", ['name' => 'Mostrador'])->assertOk();
        $this->assertSame('Sigue', $sistema->fresh()->descripcion);

        $this->postJson('/administracion/rol/add', ['name' => 'Otro ' . Str::random(5), 'descripcion' => str_repeat('a', 501)])
            ->assertStatus(422)->assertJsonFragment(['descripcion' => ['La descripción admite hasta 500 letras.']]);
    }
}
