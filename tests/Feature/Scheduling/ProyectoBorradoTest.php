<?php

namespace Tests\Feature\Scheduling;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** #3759: un proyecto con tareas (activas o archivadas) no se borra; uno vacío sí. */
class ProyectoBorradoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class, \App\Http\Middleware\VerifyCsrfToken::class]);
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Prueba', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::find($id);
    }

    private function proyecto(): int
    {
        return DB::table('projects')->insertGetId([
            'title' => 'Proyecto sintético', 'description' => 'x', 'type' => 'x', 'project_lead' => 1, 'category' => 'x', 'workflow' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tarea(int $proyecto, bool $archivada): void
    {
        DB::table('tasks')->insert([
            'title' => 'Tarea sintética', 'tipo' => 'interna', 'status' => 'Open', 'project_id' => $proyecto,
            'deleted_at' => $archivada ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_con_tarea_activa_rechaza(): void
    {
        $p = $this->proyecto();
        $this->tarea($p, false);
        $this->actingAs($this->usuario())->from('/scheduling/project')
            ->post("/scheduling/project/destroy/$p")->assertSessionHas("error");
        $this->assertNotNull(DB::table('projects')->where('id', $p)->first());
    }

    public function test_con_tarea_archivada_rechaza(): void
    {
        $p = $this->proyecto();
        $this->tarea($p, true);
        $this->actingAs($this->usuario())->from('/scheduling/project')
            ->post("/scheduling/project/destroy/$p")->assertSessionHas("error");
        $this->assertNotNull(DB::table('projects')->where('id', $p)->first());
    }

    public function test_vacio_borra(): void
    {
        $p = $this->proyecto();
        $this->actingAs($this->usuario())->from('/scheduling/project')
            ->post("/scheduling/project/destroy/$p")->assertSessionHas('message');
        $this->assertNull(DB::table('projects')->where('id', $p)->whereNull('deleted_at')->first());
    }
}
