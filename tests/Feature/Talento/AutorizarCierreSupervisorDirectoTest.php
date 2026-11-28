<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/** #1918 (S4.4): autoriza el cierre en rojo el supervisor DIRECTO del técnico. Datos sintéticos; solo contra megaisp_test. */
class AutorizarCierreSupervisorDirectoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        foreach (['talento.evidencia_cierre.autorizar', 'talento.evidencia_cierre.autorizar_equipo', 'talento.evidencia_alertas.editar'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
    }

    private function usuario(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->givePermissionTo($permisos);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** @return array{0:int,1:User} alerta roja abierta sobre la orden del técnico */
    private function alertaDe(User $tecnico): int
    {
        $tarea = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'InProgress', 'start_date' => now()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $tarea, 'user_id' => $tecnico->id]);

        return DB::table('talento_evidencia_alertas')->insertGetId([
            'origen' => 'task', 'orden_id' => $tarea, 'regla' => 'ubicacion', 'semaforo' => 'rojo', 'mensaje' => 'Alerta sintética',
            'estado' => 'abierta', 'detectada_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function autorizar(User $u, int $alerta)
    {
        return $this->actingAs($u)->postJson("/talento/api/evidencia-alertas/{$alerta}/resolver", ['estado' => 'autorizada', 'motivo' => 'Motivo sintético']);
    }

    public function test_supervisor_directo_200_otro_supervisor_403_sin_permiso_403_y_doble_idempotente(): void
    {
        $alcance = app(AlcanceSupervisionService::class);
        $tecnico = $this->usuario();
        $otroTecnico = $this->usuario();
        $perm = ['talento.evidencia_alertas.editar', 'talento.evidencia_cierre.autorizar_equipo'];
        $directo = $this->usuario($perm);
        $ajeno = $this->usuario($perm);
        $sinPermiso = $this->usuario(['talento.evidencia_alertas.editar']);
        $alcance->asignar($tecnico, $directo);
        $alcance->asignar($otroTecnico, $ajeno);
        $alcance->asignar($tecnico, $directo); // sin cambios
        $alerta = $this->alertaDe($tecnico);

        $this->autorizar($ajeno, $alerta)->assertStatus(403);
        $alcance->asignar($otroTecnico, $sinPermiso);
        $alcance->asignar($tecnico, $directo);
        $this->autorizar($sinPermiso, $alerta)->assertStatus(403);
        $this->assertSame('abierta', DB::table('talento_evidencia_alertas')->where('id', $alerta)->value('estado'));

        $this->autorizar($directo, $alerta)->assertOk();
        $this->assertSame('autorizada', DB::table('talento_evidencia_alertas')->where('id', $alerta)->value('estado'));
        $this->assertSame($directo->id, (int) DB::table('talento_evidencia_alertas')->where('id', $alerta)->value('resuelta_por'));
        $this->autorizar($directo, $alerta)->assertOk(); // idempotente
        $this->assertSame(1, DB::table('talento_order_events')->where('evento', 'evidencia_autorizada')->where('orden_id', DB::table('talento_evidencia_alertas')->where('id', $alerta)->value('orden_id'))->count());
    }

    public function test_rol_con_permiso_de_R4_sigue_autorizando_y_tecnico_sin_supervisor_cae_a_R4(): void
    {
        $tecnico = $this->usuario();
        $r4 = $this->usuario(['talento.evidencia_alertas.editar', 'talento.evidencia_cierre.autorizar']);
        $this->autorizar($r4, $this->alertaDe($tecnico))->assertOk();
    }

    public function test_descartar_no_cambia_con_equipo(): void
    {
        $tecnico = $this->usuario();
        $u = $this->usuario(['talento.evidencia_alertas.editar']);
        $this->actingAs($u)->postJson('/talento/api/evidencia-alertas/' . $this->alertaDe($tecnico) . '/resolver', ['estado' => 'descartada', 'motivo' => 'x'])->assertOk();
    }
}
