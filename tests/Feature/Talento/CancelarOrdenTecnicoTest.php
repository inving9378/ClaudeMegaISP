<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 21-nov-2026 (David): el técnico cancela la orden desde la app («No puedo completar») con el motivo escrito; la
 * orden pasa al supervisor (bandeja + aviso al teléfono) y sale de las listas del técnico hasta que se la regresen.
 * Datos sintéticos; los avisos al técnico no salen.
 */
class CancelarOrdenTecnicoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo',
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->supervisor = $this->usuario();
        $this->supervisor->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.ordenes.editar']);
        $fichaSupervisor = TalentoColaborador::query()->forceCreate(['user_id' => $this->supervisor->id, 'type' => 'interno', 'status' => 'active']);
        $this->tecnico = TalentoColaborador::query()->forceCreate([
            'user_id' => $this->usuario()->id, 'type' => 'interno', 'status' => 'active', 'supervisor_id' => $fichaSupervisor->id,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function idsDe(array $lista): array
    {
        return collect($lista)->pluck('id')->map(fn ($id) => (int) preg_replace('/\D/', '', (string) $id))->all();
    }

    public function test_el_tecnico_cancela_y_la_orden_sale_de_sus_listas_hasta_que_se_la_regresan(): void
    {
        $taskId = (int) $this->actingAs($this->supervisor)->postJson('/talento/api/ordenes', [
            'type_id' => $this->tipo->id, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'notes' => 'Instalar',
        ])->assertCreated()->json('id');
        DB::table('tasks')->where('id', $taskId)->update(['geo_data' => '19.73,-99.09']);
        DB::table('talento_device_tokens')->insert(['user_id' => $this->supervisor->id, 'token' => 'tok_sup', 'platform' => 'android', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('talento_device_tokens')->insert(['user_id' => $this->tecnico->user_id, 'token' => 'tok_tec', 'platform' => 'android', 'created_at' => now(), 'updated_at' => now()]);
        config(['services.firebase.server_key' => 'clave-de-prueba']);
        Http::fake();

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $hoy = now()->toDateString();
        $this->assertContains($taskId, $this->idsDe($this->getJson('/talento/api/ots/hoy')->assertOk()->json('ots')));

        $this->postJson("/talento/api/ots/{$taskId}/incidencia", ['motivo' => 'cliente_cancelo', 'nota' => 'El cliente ya no quiere el servicio'])
            ->assertCreated();

        $this->assertNotContains($taskId, $this->idsDe($this->getJson('/talento/api/ots/hoy')->json('ots')), 'Sale de Hoy.');
        $this->assertNotContains($taskId, $this->idsDe($this->getJson("/talento/api/calendario?desde={$hoy}&hasta={$hoy}")->assertOk()->json('eventos')), 'Sale del calendario.');
        $this->assertNotContains($taskId, collect($this->getJson('/talento/api/mapa/ordenes')->json('ordenes'))->pluck('id')->all(), 'Sale del mapa.');
        $this->getJson("/talento/api/ots/{$taskId}")->assertOk()->assertJsonPath('ot.incidencia.nota', 'El cliente ya no quiere el servicio');

        Http::assertSent(fn ($r) => $r['to'] === 'tok_sup' && $r['notification']['title'] === 'Orden cancelada por el técnico'
            && str_contains($r['notification']['body'], 'El cliente canceló: El cliente ya no quiere el servicio'));

        // El supervisor rechaza la cancelación: vuelve a salirle al técnico y se le avisa.
        $this->actingAs($this->supervisor)->postJson("/talento/api/ordenes/{$taskId}/incidencia/regresar")->assertOk();
        Http::assertSent(fn ($r) => $r['to'] === 'tok_tec' && $r['notification']['title'] === 'No se aprobó la cancelación');
        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->assertContains($taskId, $this->idsDe($this->getJson('/talento/api/ots/hoy')->json('ots')));
    }
}
