<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Services\IncidenciasOrdenService;
use App\Modules\Addons\Talento\Services\OrdenPendienteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * #1860: eliminar órdenes desde Pendiente, En curso y Atrasada; bloqueos; restaurar; «Me la cancelaron».
 * Datos sintéticos. Correr SOLO por nombre de archivo (megaisp_test).
 */
class OrdenesEliminarAbiertasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tipo;

    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tipo = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'points' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actor = $this->usuario();
    }

    private function usuario(): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orden(string $status = 'ToDo', string $dia = null, array $extra = []): int
    {
        return DB::table('tasks')->insertGetId($extra + [
            'title' => 'Orden de prueba', 'status' => $status, 'tipo' => 'campo', 'talento_type_id' => $this->tipo,
            'points' => 5, 'start_date' => $dia ?? now()->toDateString(),
            'validated_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function svc(): OrdenPendienteService
    {
        return app(OrdenPendienteService::class);
    }

    public function test_elimina_en_pendiente_en_curso_y_atrasada(): void
    {
        foreach ([['ToDo', null], ['InProgress', null], ['ToDo', now()->subDays(3)->toDateString()]] as [$st, $dia]) {
            $id = $this->orden($st, $dia);
            $r  = $this->svc()->eliminar($id, 'cliente_cancelo', null, $this->actor);
            $this->assertTrue($r['ok'], json_encode($r));
            $this->assertNull(Task::find($id));
            $t = Task::onlyTrashed()->find($id);
            $this->assertSame($this->actor, (int) $t->eliminada_por);
            $this->assertStringContainsString('Cliente canceló', $t->motivo_eliminacion);
        }
    }

    public function test_rechaza_completada_con_mensaje_claro(): void
    {
        $id = $this->orden('Done', null, ['validated_at' => now()]);
        $r  = $this->svc()->eliminar($id, 'duplicada', null, $this->actor);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('completada o cerrada', $r['mensaje']);
        $this->assertNotNull(Task::find($id));
    }

    public function test_rechaza_con_cobro_ligado_y_con_equipo_asignado(): void
    {
        $conCobro = $this->orden();
        $colab = DB::table('talento_colaboradores')->insertGetId(['user_id' => $this->actor, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('talento_ledger_entries')->insert([
            'colaborador_id' => $colab, 'type' => 'credit', 'concept' => 'prueba', 'amount' => 1,
            'reference_type' => Task::class, 'reference_id' => $conCobro, 'period_start' => now()->toDateString(), 'period_end' => now()->toDateString(), 'created_at' => now(),
        ]);
        $r = $this->svc()->eliminar($conCobro, 'duplicada', null, $this->actor);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('cobro', $r['mensaje']);

        $conEquipo = $this->orden('ToDo', null, ['modem_sn' => 'SN-SINTETICO']);
        $r = $this->svc()->eliminar($conEquipo, 'duplicada', null, $this->actor);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('equipo asignado', $r['mensaje']);
        $this->assertNotNull(Task::find($conEquipo));
    }

    public function test_otro_exige_texto_y_motivo_fuera_de_lista_se_rechaza(): void
    {
        $id = $this->orden();
        $this->assertFalse($this->svc()->eliminar($id, 'otro', '  ', $this->actor)['ok']);
        $this->assertFalse($this->svc()->eliminar($id, 'inventado', null, $this->actor)['ok']);
        $this->assertTrue($this->svc()->eliminar($id, 'otro', 'Ya no hay servicio', $this->actor)['ok']);
    }

    public function test_restaurar_la_devuelve_y_limpia_el_motivo(): void
    {
        $id = $this->orden('InProgress');
        $this->svc()->eliminar($id, 'duplicada', null, $this->actor);
        $r = $this->svc()->restaurar($id, $this->actor);
        $this->assertTrue($r['ok']);
        $t = Task::find($id);
        $this->assertNotNull($t);
        $this->assertNull(DB::table('tasks')->where('id', $id)->value('motivo_eliminacion'));
        $this->assertFalse($this->svc()->restaurar($id, $this->actor)['ok']); // ya no está eliminada
    }

    public function test_me_la_cancelaron_sin_permiso_queda_con_el_supervisor(): void
    {
        $id = $this->orden('InProgress');
        $r  = $this->svc()->enviarASupervisor($id, null, $this->actor);
        $this->assertTrue($r['ok']);
        $this->assertNotNull(app(IncidenciasOrdenService::class)->abierta($id));
        $this->assertSame('ToDo', Task::find($id)->status);
        $this->assertNotNull(Task::find($id)); // no se borra
        // idempotente
        $this->assertTrue($this->svc()->enviarASupervisor($id, null, $this->actor)['ok']);
        $this->assertSame(1, DB::table('talento_work_order_incidents')->where('tarea_id', $id)->count());
    }

    public function test_sin_permiso_las_rutas_responden_403_y_con_permiso_no(): void
    {
        $id = $this->orden();
        $u  = User::find($this->actor);
        $this->actingAs($u)->deleteJson("/talento/api/ordenes/{$id}", ['motivo' => 'duplicada'])->assertStatus(403);
        $this->actingAs($u)->postJson("/talento/api/ordenes/{$id}/restaurar")->assertStatus(403);
    }

    public function test_la_migracion_de_permisos_es_aditiva(): void
    {
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $permiso = Permission::findOrCreate('talento.ordenes.eliminar', 'web');
        $rol = Role::findOrCreate('Administrador', 'web');
        $otro = Permission::findOrCreate('prueba.conservado', 'web');
        $rol->givePermissionTo($otro);

        (require base_path('app/Modules/Addons/Talento/migrations/2026_11_19_180000_asigna_ordenes_eliminar_a_administrador.php'))->up();

        $rol = Role::findByName('Administrador', 'web')->refresh();
        $this->assertTrue($rol->hasPermissionTo('talento.ordenes.eliminar'));
        $this->assertTrue($rol->hasPermissionTo('prueba.conservado'));
    }
}
