<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3840: id inexistente = 404 y estado inválido = 422 (datos inventados). */
class EstadoIdInexistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function post_(string $url, array $datos)
    {
        \App\Models\Module::firstOrCreate(['name' => 'Ticket']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $user->assignRole('super-administrator');

        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)->postJson($url, $datos);
    }

    private function ticket(): int
    {
        return DB::table('tickets')->insertGetId([
            'topic' => 'Prueba 3840', 'estado' => 'Nuevo', 'priority' => 3,
            'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_estado_con_id_inexistente_da_404(): void
    {
        $this->post_('/tickets/set-status-ticket-by-id/99999999', ['statusTicket' => 'Cerrado'])->assertStatus(404);
    }

    public function test_tiempo_transcurrido_con_id_inexistente_da_404(): void
    {
        $this->post_('/tickets/get-time-lapsed/99999999', [])->assertStatus(404);
    }

    public function test_estado_invalido_da_422_y_no_cambia_el_ticket(): void
    {
        $id = $this->ticket();
        $this->post_("/tickets/set-status-ticket-by-id/$id", ['statusTicket' => 'Inventado'])->assertStatus(422);
        $this->post_("/tickets/set-status-ticket-by-id/$id", [])->assertStatus(422);
        $this->assertSame('Nuevo', Ticket::find($id)->estado);
    }

    public function test_estados_conocidos_se_aceptan(): void
    {
        foreach (['Cerrado', 'Reciclado', 'Resuelto'] as $e) {
            $id = $this->ticket();
            $this->post_("/tickets/set-status-ticket-by-id/$id", ['statusTicket' => $e])->assertOk();
            $this->assertSame($e, Ticket::find($id)->estado);
        }
    }
}
