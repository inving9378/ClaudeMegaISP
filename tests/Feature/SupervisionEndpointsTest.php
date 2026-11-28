<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Item #1876 (S1b). Fixtures genéricos; correr SOLO por nombre contra megaisp_test. */
class SupervisionEndpointsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_19_130000_create_supervision_equipos_tables', '2026_11_19_130100_create_rol_supervisor_de_area', '2026_11_19_140000_create_supervision_permissions'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
    }

    private function u(bool $supervisor = false): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($supervisor) {
            $u->assignRole('Supervisor de área');
        }
        return $u;
    }

    private function admin(): User
    {
        $a = $this->u();
        $a->givePermissionTo(Permission::where('name', 'supervision.asignar')->first());
        return $a;
    }

    public function test_sin_permiso_da_403(): void
    {
        $r = $this->actingAs($this->u())->postJson('/supervision/api/asignar', ['subalterno_id' => 1, 'supervisor_id' => 2]);
        $this->assertSame(403, $r->status());
    }

    public function test_mover_en_una_operacion_con_bitacora(): void
    {
        $a = $this->admin();
        $sa = $this->u(true);
        $sb = $this->u(true);
        $x = $this->u();
        $y = $this->u();
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $x->id, 'supervisor_id' => $sa->id])->assertOk();
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $y->id, 'supervisor_id' => $sa->id])->assertOk();
        // ya tiene supervisor: ofrece mover
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $x->id, 'supervisor_id' => $sb->id])->assertStatus(409);

        $this->actingAs($a)->postJson('/supervision/api/mover', ['de_supervisor_id' => $sa->id, 'a_supervisor_id' => $sb->id])
            ->assertOk()->assertJsonPath('movidos', 2);
        $this->assertSame(2, DB::table('supervision_asignaciones')->where('supervisor_user_id', $sb->id)->count());
        $this->assertSame(2, DB::table('supervision_asignaciones_historial')
            ->where('de_supervisor_user_id', $sa->id)->where('a_supervisor_user_id', $sb->id)->where('cambiado_por', $a->id)->count());
    }

    public function test_rechaza_ciclo_autosupervision_y_quitar_con_equipo(): void
    {
        $a = $this->admin();
        $s1 = $this->u(true);
        $s2 = $this->u(true);
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $s1->id, 'supervisor_id' => $s1->id])->assertStatus(422);
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $s2->id, 'supervisor_id' => $s1->id])->assertOk();
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $s1->id, 'supervisor_id' => $s2->id])->assertStatus(422);
        $this->actingAs($a)->postJson("/supervision/api/supervisores/{$s1->id}/quitar")->assertStatus(422);
        $this->assertTrue($s1->fresh()->hasRole('Supervisor de área'));
    }
}
