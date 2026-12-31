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

/** Salud del sistema (#3818). Datos sintéticos; correr SOLO por nombre (megaisp_test). */
class SaludSistemaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(bool $conPermiso): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($conPermiso) {
            Permission::firstOrCreate(['name' => 'centro-proyecto.view', 'guard_name' => 'web']);
            $u->givePermissionTo('centro-proyecto.view');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_con_permiso_responde_200_json(): void
    {
        $r = $this->actingAs($this->usuario(true))->getJson('/centro-proyecto/salud');
        $r->assertOk()->assertJsonStructure(['error', 'data']);
    }

    public function test_sin_permiso_responde_403(): void
    {
        $this->actingAs($this->usuario(false))->getJson('/centro-proyecto/salud')->assertForbidden();
    }
}
