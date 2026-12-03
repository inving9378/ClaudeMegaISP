<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 3-dic-2026 (jefe de planta externa): la nota de una orden la editan quien la creó y su jefe, en la web y en la
 * app, mientras no esté validada; cada cambio queda en la bitácora de la orden. Datos sintéticos; correr SOLO por
 * nombre de archivo contra megaisp_test.
 */
class NotaOrdenEditableTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoArea $area;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->area = TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético', 'category' => 'campo', 'area' => 'instalaciones',
            'talento_area_id' => $this->area->id, 'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->tecnico = $this->colaborador();
    }

    private function colaborador(array $datos = []): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(array_merge(['user_id' => $id, 'type' => 'interno', 'status' => 'active'], $datos));
    }

    /** Usuario que ve órdenes (como cualquiera del personal), sin editar órdenes ni gestionarlas. */
    private function usuario(?TalentoColaborador $c = null): User
    {
        $u = User::find(($c ?? $this->colaborador())->user_id);
        $u->givePermissionTo('talento.work_orders.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function orden(int $creadorId, array $extra = []): int
    {
        $id = DB::table('tasks')->insertGetId(array_merge([
            'title' => '[Tipo sintético] Nota vieja', 'description' => 'Nota vieja', 'status' => 'ToDo',
            'talento_type_id' => $this->tipo->id, 'start_date' => now()->toDateString(), 'created_by' => $creadorId,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $this->tecnico->user_id]);

        return $id;
    }

    private function eventosNota(int $orden)
    {
        return DB::table('talento_order_events')->where('orden_id', $orden)->where('evento', 'order.edited')->get()
            ->map(fn ($e) => json_decode($e->datos ?? '{}', true))
            ->filter(fn ($m) => ($m['campo'] ?? null) === 'notas')->values();
    }

    public function test_quien_la_creo_edita_la_nota_en_la_web_y_queda_en_la_bitacora(): void
    {
        $creador = $this->usuario();
        $orden = $this->orden($creador->id);

        $this->actingAs($creador)->putJson("/talento/api/ordenes/{$orden}/nota", ['nota' => 'Llevar escalera de 8 m'])->assertOk();

        $task = DB::table('tasks')->find($orden);
        $this->assertSame('Llevar escalera de 8 m', $task->description);
        $this->assertSame('[Tipo sintético] Llevar escalera de 8 m', $task->title);
        $ev = $this->eventosNota($orden);
        $this->assertCount(1, $ev);
        $this->assertSame('Nota vieja', $ev[0]['de']);
        $this->assertSame('Llevar escalera de 8 m', $ev[0]['a']);
    }

    public function test_el_jefe_del_area_y_el_supervisor_del_tecnico_tambien_y_otro_no(): void
    {
        $orden = $this->orden($this->usuario()->id);

        $jefeFicha = $this->colaborador();
        $this->area->update(['supervisor_colaborador_id' => $jefeFicha->id]);
        $this->actingAs($this->usuario($jefeFicha))->putJson("/talento/api/ordenes/{$orden}/nota", ['nota' => 'Del jefe del área'])->assertOk();

        $supFicha = $this->colaborador();
        $this->tecnico->forceFill(['supervisor_id' => $supFicha->id])->save();
        $this->actingAs($this->usuario($supFicha))->putJson("/talento/api/ordenes/{$orden}/nota", ['nota' => 'Del supervisor'])->assertOk();

        $this->actingAs($this->usuario())->putJson("/talento/api/ordenes/{$orden}/nota", ['nota' => 'De otro'])->assertStatus(403);
        $this->assertSame('Del supervisor', DB::table('tasks')->where('id', $orden)->value('description'));
    }

    public function test_validada_ya_no_se_edita_pero_completada_sin_validar_si(): void
    {
        $creador = $this->usuario();
        $completada = $this->orden($creador->id, ['status' => 'Done']);
        $validada = $this->orden($creador->id, ['status' => 'Done', 'validated_at' => now()]);

        $this->actingAs($creador)->putJson("/talento/api/ordenes/{$completada}/nota", ['nota' => 'Se me olvidó el poste'])->assertOk();
        $this->actingAs($creador)->putJson("/talento/api/ordenes/{$validada}/nota", ['nota' => 'Tarde'])->assertStatus(422);
        $this->assertSame('Nota vieja', DB::table('tasks')->where('id', $validada)->value('description'));
    }

    public function test_con_plantilla_solo_cambia_el_bloque_de_notas(): void
    {
        $creador = $this->usuario();
        $orden = $this->orden($creador->id, ['description' => "NOTAS:\nNota vieja"]);
        DB::table('talento_work_order_data')->insert([
            'tarea_id' => $orden, 'schema_snapshot' => '[]', 'values' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->actingAs($creador)->putJson("/talento/api/ordenes/{$orden}/nota", ['nota' => 'Nota nueva'])->assertOk();
        $this->assertSame('Nota nueva', $r->json('nota_orden'));
        $this->assertStringContainsString("NOTAS:\nNota nueva", DB::table('tasks')->where('id', $orden)->value('description'));
        $this->assertSame('[Tipo sintético] Nota vieja', DB::table('tasks')->where('id', $orden)->value('title'));
    }

    public function test_el_detalle_web_dice_quien_puede_editar_la_nota(): void
    {
        // Administrador ve todas las órdenes, pero editar la nota depende de haberla creado (o ser su jefe).
        $creador = $this->usuario();
        $creador->assignRole('Administrador');
        $otro = $this->usuario();
        $otro->assignRole('Administrador');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $orden = $this->orden($creador->id);

        $this->actingAs($creador)->getJson("/talento/api/ordenes/{$orden}")->assertOk()
            ->assertJsonPath('puede_editar_nota', true)->assertJsonPath('nota_orden', 'Nota vieja');
        $this->actingAs($otro)->getJson("/talento/api/ordenes/{$orden}")->assertOk()->assertJsonPath('puede_editar_nota', false);
    }

    public function test_la_app_ofrece_editar_la_nota_y_la_guarda_con_la_misma_regla(): void
    {
        $creadorFicha = $this->colaborador();
        $creador = $this->usuario($creadorFicha);
        $orden = $this->orden($creador->id);

        Sanctum::actingAs($creador);
        $this->putJson("/talento/api/ots/{$orden}/nota-orden", ['nota' => 'Desde la app'])
            ->assertOk()->assertJsonPath('cambio', true)->assertJsonPath('nota_orden', 'Desde la app');

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->getJson("/talento/api/ots/{$orden}")->assertOk()->assertJsonPath('ot.puede_editar_nota', false);
        $this->putJson("/talento/api/ots/{$orden}/nota-orden", ['nota' => 'Del técnico'])->assertStatus(403);
    }
}
