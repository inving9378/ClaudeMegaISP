<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Item #3101 — registro en bitácora de la vista del mapa. Correr por nombre de archivo. */
class VistaRegistroApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const URL = '/mapa-red/api/vista-registro';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function entrarCon(string ...$permisos): User
    {
        $login = 'prueba_vista_' . uniqid();
        $u = User::forceCreate(['name' => 'Prueba vista', 'login_user' => $login, 'email' => "{$login}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $u->givePermissionTo($permiso);
        }
        $this->actingAs($u);

        return $u;
    }

    public function test_registra_quien_y_cuando_con_solo_ids(): void
    {
        $u = $this->entrarCon('mapa_red_view');

        $this->postJson(self::URL, ['modo' => 'zona', 'zonas' => [7, 9], 'filtros' => ['tipos' => ['pole']]])
            ->assertOk()->assertJsonPath('por', 'Prueba vista')->assertJsonStructure(['por', 'en']);

        $fila = DB::table('activity_log')->where('log_name', 'mapared-vista')->orderByDesc('id')->first();
        $this->assertSame($u->id, (int) $fila->causer_id);
        $this->assertSame([7, 9], json_decode($fila->properties, true)['zonas']);
    }

    public function test_sin_permiso_de_ver_no_registra_y_el_modo_se_valida(): void
    {
        $this->entrarCon();
        $this->postJson(self::URL, ['modo' => 'todo'])->assertForbidden();

        $this->entrarCon('mapa_red_view');
        $this->postJson(self::URL, ['modo' => 'tarea'])->assertStatus(422);
    }
}
