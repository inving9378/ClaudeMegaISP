<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Item #1943 (S3-a). Fixtures genéricos; correr SOLO por nombre contra megaisp_test. */
class SupervisionS3aBackendTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_19_130000_create_supervision_equipos_tables', '2026_11_19_130100_create_rol_supervisor_de_area',
            '2026_11_19_140000_create_supervision_permissions', '2026_11_20_200000_create_supervision_capacidades_permissions'] as $m) {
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

    public function test_activar_y_desactivar_rol_y_aviso_con_equipo(): void
    {
        $a = $this->admin();
        $s = $this->u();
        $this->actingAs($a)->postJson("/supervision/api/supervisores/{$s->id}/marcar")->assertOk();
        $this->assertTrue($s->fresh()->hasRole('Supervisor de área'));
        $sub = $this->u();
        $this->actingAs($a)->postJson('/supervision/api/asignar', ['subalterno_id' => $sub->id, 'supervisor_id' => $s->id])->assertOk();
        $this->actingAs($a)->postJson("/supervision/api/supervisores/{$s->id}/quitar")->assertStatus(422);
        $this->assertTrue($s->fresh()->hasRole('Supervisor de área'));
        $this->actingAs($a)->postJson("/supervision/api/subalternos/{$sub->id}/quitar")->assertOk();
        $this->actingAs($a)->postJson("/supervision/api/supervisores/{$s->id}/quitar")->assertOk();
        $this->assertFalse($s->fresh()->hasRole('Supervisor de área'));
    }

    public function test_capacidades_aditivas_y_ficha(): void
    {
        $a = $this->admin();
        $s = $this->u(true);
        $this->actingAs($a)->postJson("/supervision/api/capacidades/{$s->id}", ['capacidades' => [
            'supervision.ordenes.reprogramar' => true, 'supervision.reportes.ver' => true]])->assertOk();
        $s = $s->fresh();
        $this->assertTrue($s->hasDirectPermission('supervision.ordenes.reprogramar'));
        $this->assertTrue($s->hasRole('Supervisor de área'), 'no debe quitar roles');
        $this->actingAs($a)->postJson("/supervision/api/capacidades/{$s->id}", ['capacidades' => ['supervision.ordenes.reprogramar' => false]])->assertOk();
        $this->assertFalse($s->fresh()->hasDirectPermission('supervision.ordenes.reprogramar'));
        $this->actingAs($a)->postJson("/supervision/api/capacidades/{$s->id}", ['capacidades' => ['inventada' => true]])->assertStatus(422);
        $f = $this->actingAs($a)->getJson("/supervision/api/ficha/{$s->id}")->assertOk()->json();
        $this->assertTrue($f['es_supervisor']);
    }

    public function test_supervisor_directo_ciclo_y_tu_supervisor(): void
    {
        $a = $this->admin();
        $s = $this->u(true);
        $c = $this->u();
        $this->actingAs($a)->postJson("/supervision/api/supervisor-directo/{$c->id}", ['supervisor_id' => $s->id])->assertOk();
        $this->actingAs($c)->getJson('/supervision/api/mi-supervisor')->assertOk()->assertJsonPath('supervisor.id', $s->id);
        $this->actingAs($a)->postJson("/supervision/api/supervisor-directo/{$s->id}", ['supervisor_id' => $c->id])->assertStatus(422);
        $this->assertGreaterThan(0, DB::table('supervision_asignaciones_historial')->count());
        $this->actingAs($this->u())->postJson("/supervision/api/capacidades/{$s->id}", ['capacidades' => []])->assertStatus(403);
    }
}
