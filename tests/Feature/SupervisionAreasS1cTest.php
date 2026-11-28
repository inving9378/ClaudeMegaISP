<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Item #1877 (S1c). Fixtures genéricos; correr SOLO por nombre contra megaisp_test. */
class SupervisionAreasS1cTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_11_19_130000_create_supervision_equipos_tables.php'))->up();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function u(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'S1c', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        foreach ($permisos as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $user->fresh();
    }

    public function test_sin_permiso_recibe_403(): void
    {
        $u = $this->u();
        $this->actingAs($u)->getJson('/supervision/areas')->assertStatus(403);
        $this->actingAs($u)->postJson('/supervision/areas', ['nombre' => 'X'])->assertStatus(403);
    }

    public function test_crud_y_asignacion(): void
    {
        $admin = $this->u(['supervision.areas.editar']);
        $sup = $this->u();

        $this->actingAs($admin)->postJson('/supervision/areas', ['nombre' => 'Área Prueba S1c'])->assertStatus(201);
        $this->actingAs($admin)->postJson('/supervision/areas', ['nombre' => 'Área Prueba S1c'])->assertStatus(422);
        $area = DB::table('supervision_areas')->where('slug', 'area-prueba-s1c')->first();

        $this->actingAs($admin)->postJson("/supervision/areas/supervisor/{$sup->id}/asignar", ['area_id' => $area->id])->assertOk();
        $this->assertTrue(DB::table('supervision_supervisor_areas')->where('supervisor_user_id', $sup->id)->where('area_id', $area->id)->exists());

        $this->actingAs($admin)->postJson("/supervision/areas/supervisor/{$sup->id}/quitar/{$area->id}")->assertOk();
        $this->assertFalse(DB::table('supervision_supervisor_areas')->where('supervisor_user_id', $sup->id)->exists());

        $this->actingAs($admin)->postJson("/supervision/areas/{$area->id}", ['activo' => false])->assertOk();
        $this->actingAs($admin)->postJson("/supervision/areas/supervisor/{$sup->id}/asignar", ['area_id' => $area->id])
            ->assertStatus(422)->assertJsonFragment(['message' => "El área «Área Prueba S1c» está desactivada; actívala antes de asignarla."]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'supervision', 'description' => 'Área de supervisión creada']);
    }
}
