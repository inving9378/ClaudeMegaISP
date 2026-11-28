<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * UNI-T N3.1 (#2190): «Mis tareas» del portal. Solo las asignadas al usuario de la sesión, filtros por
 * estado y fecha, enlace solo si puede abrir la tarea e interruptor apagado = 404. Usuarios sintéticos
 * en una transacción. Correr SOLO por nombre (megaisp_test).
 */
class MisTareasPortalTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const URL = '/talento/portal/mis-tareas';

    protected function setUp(): void
    {
        parent::setUp();
        config(['unificacion.interruptores.mi_espacio_listas_n3' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(array $permisos = [], bool $conFicha = true, ?string $rol = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'MisTareas', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'mis_tareas_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        foreach (array_merge(['portal.colaborador'], $permisos) as $permiso) {
            $user->givePermissionTo(Permission::findOrCreate($permiso, 'web'));
        }
        if ($rol) {
            $user->assignRole(Role::findOrCreate($rol, 'web'));
        }
        if ($conFicha) {
            DB::table('talento_colaboradores')->insert([
                'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function tarea(User $de, string $dia, array $extra = []): int
    {
        $id = DB::table('tasks')->insertGetId($extra + [
            'title' => 'Tarea de prueba', 'status' => 'ToDo', 'tipo' => 'interna', 'start_date' => $dia,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $de->id]);

        return $id;
    }

    private function ids(User $u, array $query = []): array
    {
        $r = $this->actingAs($u)->getJson(self::URL . '?' . http_build_query($query))->assertOk();

        return collect($r->json('data'))->pluck('id')->all();
    }

    public function test_solo_salen_las_propias_aunque_pueda_ver_todas(): void
    {
        $otro = $this->usuario();
        $ajena = $this->tarea($otro, '2026-11-20');

        foreach ([$this->usuario(), $this->usuario(['task_view_full_task']), $this->usuario([], true, 'super-administrator')] as $yo) {
            $propia = $this->tarea($yo, '2026-11-20');

            $this->assertSame([$propia], $this->ids($yo));
        }
        $this->assertSame([$ajena], $this->ids($otro));
    }

    public function test_ignora_el_usuario_o_colaborador_que_venga_en_la_peticion(): void
    {
        $yo = $this->usuario();
        $otro = $this->usuario();
        $propia = $this->tarea($yo, '2026-11-20');
        $this->tarea($otro, '2026-11-20');
        $fichaAjena = DB::table('talento_colaboradores')->where('user_id', $otro->id)->value('id');

        $this->assertSame([$propia], $this->ids($yo, ['user_id' => $otro->id, 'colaborador_id' => $fichaAjena]));
    }

    public function test_sin_ficha_activa_no_devuelve_nada(): void
    {
        $yo = $this->usuario([], false);
        $this->tarea($yo, '2026-11-20');

        $this->actingAs($yo)->getJson(self::URL)->assertForbidden()->assertJsonMissingPath('data');
    }

    public function test_incluye_ordenes_de_talento_y_deja_fuera_las_archivadas_y_eliminadas(): void
    {
        $yo = $this->usuario();
        $tipo = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'points' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $general = $this->tarea($yo, '2026-11-19', ['start_time' => '2026-11-19 16:30:00']);
        $orden = $this->tarea($yo, '2026-11-20', ['tipo' => 'campo', 'talento_type_id' => $tipo]);
        $this->tarea($yo, '2026-11-20', ['archived' => 1]);
        $this->tarea($yo, '2026-11-20', ['deleted_at' => now()]);

        $data = $this->actingAs($yo)->getJson(self::URL)->assertOk()->json('data');

        $this->assertSame([$orden, $general], array_column($data, 'id'));
        $this->assertSame([false, true], array_column($data, 'es_tarea_general'));
        $this->assertSame('Tarea', $data[1]['tipo']);
        $this->assertSame('Tarea de prueba', $data[1]['titulo']);
        $this->assertSame(['2026-11-19', '16:30'], [$data[1]['fecha'], $data[1]['hora']]);
        $this->assertNull($data[0]['hora']);
    }

    public function test_filtra_por_estado_y_por_fecha(): void
    {
        $yo = $this->usuario();
        $pendiente = $this->tarea($yo, '2026-11-10');
        $enCurso = $this->tarea($yo, '2026-11-15', ['status' => 'InProgress']);
        $terminada = $this->tarea($yo, '2026-11-18', ['status' => 'Done']);
        $validada = $this->tarea($yo, '2026-11-20', ['status' => 'Done', 'validated_at' => now()]);

        $this->assertSame([$pendiente], $this->ids($yo, ['estado' => 'pending']));
        $this->assertSame([$enCurso], $this->ids($yo, ['estado' => 'in_progress']));
        $this->assertSame([$terminada], $this->ids($yo, ['estado' => 'completed']));
        $this->assertSame([$validada], $this->ids($yo, ['estado' => 'validated']));
        $this->assertSame([$validada, $terminada, $enCurso], $this->ids($yo, ['desde' => '2026-11-15']));
        $this->assertSame([$enCurso, $pendiente], $this->ids($yo, ['hasta' => '2026-11-15']));
        $this->assertSame([$terminada], $this->ids($yo, ['desde' => '2026-11-16', 'hasta' => '2026-11-19']));

        $this->actingAs($yo)->getJson(self::URL . '?estado=otro')->assertStatus(422);
        $this->actingAs($yo)->getJson(self::URL . '?desde=20/11/2026')->assertStatus(422);
        $this->actingAs($yo)->getJson(self::URL . '?desde=2026-11-20&hasta=2026-11-01')->assertStatus(422);
    }

    public function test_pagina_el_listado(): void
    {
        $yo = $this->usuario();
        $vieja = $this->tarea($yo, '2026-11-01');
        $this->tarea($yo, '2026-11-02');
        $this->tarea($yo, '2026-11-03');

        $r = $this->actingAs($yo)->getJson(self::URL . '?per_page=2&page=2')->assertOk();

        $r->assertJsonPath('total', 3)->assertJsonPath('last_page', 2)->assertJsonPath('current_page', 2);
        $this->assertSame([$vieja], array_column($r->json('data'), 'id'));
    }

    public function test_el_enlace_solo_sale_si_puede_abrir_la_tarea(): void
    {
        foreach ([[[], null, false], [['task_edit_task'], null, true], [['task_view_full_task'], null, true], [[], 'super-administrator', true]] as [$permisos, $rol, $abre]) {
            $yo = $this->usuario($permisos, true, $rol);
            $id = $this->tarea($yo, '2026-11-20');

            $this->actingAs($yo)->getJson(self::URL)->assertOk()
                ->assertJsonPath('data.0.url', $abre ? "/scheduling/task/editar/{$id}" : null);
        }
    }

    public function test_con_el_interruptor_apagado_responde_404(): void
    {
        config(['unificacion.interruptores.mi_espacio_listas_n3' => false]);

        $this->actingAs($this->usuario())->getJson(self::URL)->assertNotFound();
    }
}
