<?php

namespace Tests\Feature\Scheduling;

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
 * #3760: notas, archivar/desarchivar y checklist de una tarea. Datos inventados, dentro de una transacción.
 * (basado en #698: cada usuario solo consulta lo que tiene autorizado. Perfiles: Técnico, Vendedor, Mostrador
 * (sin task_view_full_task), Administrador y usuario con task_view_full_task. Se prueba el acceso
 * por id a una tarea ajena en cada endpoint de Scheduling (404) y que lo legítimo se conserva.
 * El permiso de ruta (check_route_permission) se omite a propósito: aquí se prueba la autorización
 * por objeto. Todo dentro de una transacción que se revierte.)
 */
class NotasArchivadoChecklistTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(['check_route_permission', \App\Http\Middleware\VerifyCsrfToken::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $rol, array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => $rol ?? 'sin rol', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        if ($rol) {
            Role::findOrCreate($rol, 'web');
            $user->assignRole($rol);
        }
        foreach ($permisos as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $user->fresh();
    }

    private function tarea(User $asignado): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Tarea sintética', 'tipo' => 'interna', 'status' => 'Open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $asignado->id]);
        return $id;
    }

    private function plantilla(array $checks): int
    {
        return DB::table('list_template_verifications')->insertGetId([
            'name' => 'Plantilla sintética', 'checks' => json_encode($checks),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_agregar_nota_y_listarlas_mas_reciente_primero(): void
    {
        $u = $this->usuario('TECNICO');
        $id = $this->tarea($u);

        $this->actingAs($u)->postJson("/scheduling/task/add_note/$id", ['observation' => 'Primera nota'])->assertOk();
        $this->actingAs($u)->postJson("/scheduling/task/add_note/$id", ['observation' => 'Segunda nota'])->assertOk();

        $this->assertEquals(2, DB::table('observation_tasks')->where('task_id', $id)->count());
        $this->assertEquals($u->id, DB::table('observation_tasks')->where('task_id', $id)->value('created_by'));

        $r = $this->actingAs($u)->postJson("/scheduling/task/get-notes-by-task/$id")->assertOk();
        $notas = $r->json('observations');
        $this->assertCount(2, $notas);
        $this->assertEquals('Segunda nota', $notas[0]['observation']);
        $this->assertEquals('Primera nota', $notas[1]['observation']);
    }

    public function test_notas_de_una_tarea_no_se_mezclan_con_otra(): void
    {
        $u = $this->usuario('TECNICO');
        $a = $this->tarea($u);
        $b = $this->tarea($u);
        $this->actingAs($u)->postJson("/scheduling/task/add_note/$a", ['observation' => 'Solo de A'])->assertOk();

        $this->assertCount(1, $this->actingAs($u)->postJson("/scheduling/task/get-notes-by-task/$a")->json('observations'));
        $this->assertCount(0, $this->actingAs($u)->postJson("/scheduling/task/get-notes-by-task/$b")->json('observations'));
    }

    public function test_archivar_fuerza_status_done_y_desarchivar_conserva_el_status(): void
    {
        $u = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($u);

        $this->actingAs($u)->post("/scheduling/task/archive/$id");
        $t = DB::table('tasks')->where('id', $id)->first();
        $this->assertEquals(1, $t->archived);
        $this->assertEquals('Done', $t->status);
        $this->assertEquals($u->id, $t->archived_by);
        $this->assertNotNull($t->archived_at);
        $this->assertNotNull($t->finish_at);

        $this->actingAs($u)->post("/scheduling/task/unarchive/$id");
        $t = DB::table('tasks')->where('id', $id)->first();
        $this->assertEquals(0, $t->archived);
        $this->assertNull($t->archived_by);
        $this->assertEquals('Done', $t->status, 'desarchivar no regresa el status a Open');
    }

    public function test_checklist_devuelve_nombre_checks_y_marcados(): void
    {
        $u = $this->usuario('ADMINISTRADOR');
        $id = $this->tarea($u);
        $plantilla = $this->plantilla(['Revisar cable', 'Probar señal']);
        DB::table('tasks')->where('id', $id)->update(['template_verification' => $plantilla]);
        DB::table('list_template_verifications_tasks')->insert([
            'task_id' => $id, 'list_template_verification_id' => $plantilla,
            'checks' => json_encode(['Revisar cable']), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->actingAs($u)->postJson("/scheduling/task/get-list-template-verification-by-task/$id"); $r->assertOk();
        $this->assertEquals('Plantilla sintética', $r->json('list_template_verification_name'));
        $this->assertEquals(['Revisar cable', 'Probar señal'], json_decode($r->json('checks'), true));
        $this->assertEquals(['Revisar cable'], json_decode($r->json('checksChecked'), true));
    }

    public function test_usuario_sin_acceso_no_agrega_ni_lee_notas_ni_archiva(): void
    {
        $duenio = $this->usuario('TECNICO');
        $id = $this->tarea($duenio);
        $intruso = $this->usuario('Vendedor');

        $r = $this->actingAs($intruso)->postJson("/scheduling/task/add_note/$id", ['observation' => 'Intruso']);
        $this->assertContains($r->getStatusCode(), [403, 404]);
        $r = $this->actingAs($intruso)->postJson("/scheduling/task/get-notes-by-task/$id");
        $this->assertContains($r->getStatusCode(), [403, 404]);
        $r = $this->actingAs($intruso)->postJson("/scheduling/task/get-list-template-verification-by-task/$id");
        $this->assertContains($r->getStatusCode(), [403, 404]);
        $r = $this->actingAs($intruso)->postJson("/scheduling/task/archive/$id");
        $this->assertContains($r->getStatusCode(), [403, 404]);

        $this->assertEquals(0, DB::table('observation_tasks')->where('task_id', $id)->count());
        $t = DB::table('tasks')->where('id', $id)->first();
        $this->assertEquals(0, $t->archived);
        $this->assertEquals('Open', $t->status);
    }
}
