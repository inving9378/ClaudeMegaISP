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

/** Colas y respaldo (#4087/#4088). Datos sintéticos; correr SOLO por nombre (megaisp_test). */
class SaludColasTest extends TestCase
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

    public function test_cuenta_jobs_pendientes_y_fallidos(): void
    {
        // La transacción se deshace al terminar la prueba.
        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();
        foreach ([1, 2] as $n) {
            DB::table('jobs')->insert([
                'queue' => 'sintetica', 'payload' => '{"n":' . $n . '}', 'attempts' => 0,
                'available_at' => time(), 'created_at' => time(),
            ]);
        }
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'sintetica',
            'payload' => '{}', 'exception' => 'sintetica', 'failed_at' => now(),
        ]);

        $this->actingAs($this->usuario(true))->getJson('/centro-proyecto/colas')
            ->assertOk()->assertJsonPath('pendientes', 2)->assertJsonPath('fallidos', 1);
    }

    public function test_sin_permiso_responde_403(): void
    {
        $this->actingAs($this->usuario(false))->getJson('/centro-proyecto/colas')->assertForbidden();
    }
}
