<?php

namespace Tests\Feature\Scheduling;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3763: GET /scheduling/task/horario (franjas ocupadas), rechazo de choque al guardar una tarea de ticket
 * (agendaDelTicket) y plantilla de descripción en store. Datos inventados, todo en una transacción que se revierte.
 */
class HorarioChoqueTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $rol = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Horario', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $rol && $user->assignRole($rol);

        return $user;
    }

    /** Orden abierta con hora, asignada al usuario (la que ocupa la franja). */
    private function ordenAbierta(User $u, string $fecha, string $hora): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'tipo' => 'interna', 'status' => 'ToDo', 'talento_type_id' => 2,
            'start_date' => $fecha, 'start_time' => "$fecha $hora:00",
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $u->id]);

        return $id;
    }

    private function payload(User $asignado, string $fecha, string $hora, string $descripcion = 'Revisión en sitio'): array
    {
        return [
            'project_id' => 1, 'title' => 'Tarea sintética de ticket', 'status' => 'ToDo', 'priority' => 'Medium',
            'description' => $descripcion, 'assigned_to' => [$asignado->id],
            'ticket_id' => DB::table('tickets')->insertGetId(['created_at' => now(), 'updated_at' => now()]),
            'start_date' => $fecha, 'start_time' => $hora,
        ];
    }

    public function test_horario_valida_fecha_y_usuario(): void
    {
        $admin = $this->usuario('super-administrator');
        $this->actingAs($admin)->getJson('/scheduling/task/horario')->assertStatus(422);
        $this->actingAs($admin)->getJson('/scheduling/task/horario?fecha=30-12-2026&user_id=' . $admin->id)->assertStatus(422);
        $this->actingAs($admin)->getJson('/scheduling/task/horario?fecha=2031-01-05&user_id=99999999')->assertStatus(422);
    }

    public function test_horario_marca_la_franja_ocupada(): void
    {
        $admin = $this->usuario('super-administrator');
        $tecnico = $this->usuario();
        $fecha = now()->addDays(40)->toDateString();
        $id = $this->ordenAbierta($tecnico, $fecha, '10:00');

        $franjas = collect($this->actingAs($admin)->getJson("/scheduling/task/horario?fecha=$fecha&user_id={$tecnico->id}")
            ->assertOk()->json('franjas'));

        $this->assertSame('07:00', $franjas->first()['hora']);
        $this->assertSame('20:00', $franjas->last()['hora']);
        $this->assertTrue($franjas->firstWhere('hora', '10:00')['ocupada']);
        $this->assertTrue($franjas->firstWhere('hora', '10:30')['ocupada']);
        $this->assertStringContainsString("#$id", $franjas->firstWhere('hora', '10:00')['por']);
        $this->assertFalse($franjas->firstWhere('hora', '09:00')['ocupada']);
        $this->assertFalse($franjas->firstWhere('hora', '11:00')['ocupada']);
    }

    public function test_store_rechaza_tarea_de_ticket_que_choca(): void
    {
        $admin = $this->usuario('super-administrator');
        $tecnico = $this->usuario();
        $fecha = now()->addDays(41)->toDateString();
        $this->ordenAbierta($tecnico, $fecha, '10:00');

        $antes = DB::table('tasks')->count();
        $this->actingAs($admin)->postJson('/scheduling/task/add', $this->payload($tecnico, $fecha, '10:30'))
            ->assertStatus(422)
            ->assertJsonPath('errors.start_time.0', fn ($m) => str_contains($m, 'Choque de agenda'));
        $this->assertSame($antes, DB::table('tasks')->count(), 'no se guardó la tarea que choca');
    }

    public function test_store_rechaza_hora_que_no_es_en_punto_ni_a_la_media(): void
    {
        $admin = $this->usuario('super-administrator');
        $tecnico = $this->usuario();
        $fecha = now()->addDays(42)->toDateString();

        $this->actingAs($admin)->postJson('/scheduling/task/add', $this->payload($tecnico, $fecha, '10:07'))
            ->assertStatus(422)
            ->assertJsonPath('errors.start_time.0', \App\Modules\Addons\Talento\Services\ChoqueAgendaOrdenes::MENSAJE_HORA);
    }

    public function test_store_con_franja_libre_guarda_y_con_plantilla_invalida_falla(): void
    {
        $admin = $this->usuario('super-administrator');
        $tecnico = $this->usuario();
        $fecha = now()->addDays(43)->toDateString();
        $this->ordenAbierta($tecnico, $fecha, '10:00');

        $this->actingAs($admin)->postJson('/scheduling/task/add', $this->payload($tecnico, $fecha, '12:00', '<div style="display: block">x</div>'))
            ->assertOk()->assertJsonPath('status', 'fail');

        $r = $this->actingAs($admin)->postJson('/scheduling/task/add', $this->payload($tecnico, $fecha, '12:00', 'Visita de revisión'));
        $r->assertCreated();
        $this->assertTrue(DB::table('task_user')->where('task_id', $r->json('id'))->where('user_id', $tecnico->id)->exists());
    }
}
