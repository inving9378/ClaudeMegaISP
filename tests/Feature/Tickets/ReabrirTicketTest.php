<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3858: cerrar y reabrir un ticket (setStatusTicketById) con y sin el
 * interruptor tickets_fechas_g3a. Solo pruebas, datos inventados.
 */
class ReabrirTicketTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function cambiar(int $id, string $estado)
    {
        \App\Models\Module::firstOrCreate(['name' => 'Ticket']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $user->assignRole('super-administrator');

        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)
            ->post("/tickets/set-status-ticket-by-id/$id", ['statusTicket' => $estado]);
    }

    private function ticket(array $extra = []): int
    {
        return DB::table('tickets')->insertGetId(array_merge([
            'topic' => 'Prueba 3858', 'estado' => 'Nuevo', 'priority' => 3,
            'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    public function test_con_interruptor_cerrar_fija_closed_at_y_reabrir_lo_limpia(): void
    {
        config(['unificacion.interruptores.tickets_fechas_g3a' => true]);
        $id = $this->ticket();

        $this->cambiar($id, 'Cerrado')->assertOk();
        $t = Ticket::find($id);
        $this->assertSame('Cerrado', $t->estado);
        $this->assertNotNull($t->closed_at);

        $this->cambiar($id, 'Trabajo en curso')->assertOk();
        $t = Ticket::find($id);
        $this->assertSame('Trabajo en curso', $t->estado);
        $this->assertNull($t->closed_at);
    }

    public function test_con_interruptor_cerrar_de_nuevo_conserva_el_closed_at_original(): void
    {
        config(['unificacion.interruptores.tickets_fechas_g3a' => true]);
        $id = $this->ticket(['estado' => 'Cerrado', 'closed_at' => '2026-01-02 03:04:05']);

        $this->cambiar($id, 'Cerrado')->assertOk();

        $this->assertStringStartsWith('2026-01-02 03:04:05', (string) Ticket::find($id)->closed_at);
    }

    public function test_sin_interruptor_no_toca_las_fechas(): void
    {
        config(['unificacion.interruptores.tickets_fechas_g3a' => false]);
        $id = $this->ticket();

        $this->cambiar($id, 'Cerrado')->assertOk();
        $t = Ticket::find($id);
        $this->assertSame('Cerrado', $t->estado);
        $this->assertNull($t->closed_at);

        DB::table('tickets')->where('id', $id)->update(['closed_at' => '2026-01-02 03:04:05']);
        $this->cambiar($id, 'Trabajo en curso')->assertOk();
        $t = Ticket::find($id);
        $this->assertSame('Trabajo en curso', $t->estado);
        $this->assertStringStartsWith('2026-01-02 03:04:05', (string) $t->closed_at);
    }
}
