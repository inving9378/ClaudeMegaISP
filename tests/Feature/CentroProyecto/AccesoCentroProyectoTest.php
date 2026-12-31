<?php

namespace Tests\Feature\CentroProyecto;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Acceso a GET /centro-proyecto: con `centro-proyecto.view` entra, sin él 403, sin sesión va al login.
 * Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test).
 */
class AccesoCentroProyectoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_con_permiso_responde_200(): void
    {
        $this->actingAs($this->usuario(['centro-proyecto.view']))
            ->get('/centro-proyecto')
            ->assertOk();
    }

    public function test_sin_permiso_responde_403(): void
    {
        $this->actingAs($this->usuario())
            ->get('/centro-proyecto')
            ->assertForbidden();
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->get('/centro-proyecto')->assertRedirect();
        $this->assertStringContainsString('login', $this->get('/centro-proyecto')->headers->get('Location'));
    }
}
