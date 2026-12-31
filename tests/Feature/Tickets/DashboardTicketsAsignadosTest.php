<?php

namespace Tests\Feature\Tickets;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4059: dashboard de Tickets, bloques «asignados a mí» y «asignados por persona»
 * (DashboardController::getTicketAssignedToMe / getTicketAssignedTo).
 * Solo pruebas, datos inventados dentro de una transacción.
 */
class DashboardTicketsAsignadosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        \App\Models\Module::firstOrCreate(['name' => 'Ticket']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $user->assignRole('super-administrator');

        return $user;
    }

    private function ticket(array $extra = []): int
    {
        return DB::table('tickets')->insertGetId(array_merge([
            'topic' => 'Prueba 4059', 'estado' => 'Nuevo', 'priority' => 3,
            'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function enviar(User $user, string $ruta, string $estado)
    {
        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)
            ->post($ruta, ['value' => $estado]);
    }

    public function test_asignados_a_mi_con_interruptor_usa_assigned_to_y_filtra_por_estado(): void
    {
        config(['unificacion.interruptores.tickets_g1' => true]);
        $yo = $this->usuario();
        $otro = User::factory()->create();
        $a = $this->ticket(['assigned_to' => $yo->id, 'estado' => 'Nuevo', 'priority' => 2]);
        $b = $this->ticket(['assigned_to' => $yo->id, 'estado' => 'Cerrado', 'priority' => 1]);
        $this->ticket(['assigned_to' => $otro->id, 'estado' => 'Nuevo']);
        $this->ticket(['customer_lead' => $yo->id, 'estado' => 'Nuevo']);

        $todo = $this->enviar($yo, '/tickets/request-ticket-assigned-to-me', 'Todo')->assertOk()->json();
        $this->assertSame([$b, $a], array_column($todo, 'id'));

        $nuevo = $this->enviar($yo, '/tickets/request-ticket-assigned-to-me', 'Nuevo')->assertOk()->json();
        $this->assertSame([$a], array_column($nuevo, 'id'));
    }

    public function test_asignados_a_mi_sin_interruptor_usa_customer_lead(): void
    {
        config(['unificacion.interruptores.tickets_g1' => false]);
        $yo = $this->usuario();
        $a = $this->ticket(['customer_lead' => $yo->id]);
        $this->ticket(['assigned_to' => $yo->id]);

        $todo = $this->enviar($yo, '/tickets/request-ticket-assigned-to-me', 'Todo')->assertOk()->json();
        $this->assertSame([$a], array_column($todo, 'id'));
    }

    public function test_asignados_por_persona_cuenta_y_calcula_porcentaje(): void
    {
        $yo = $this->usuario();
        $otro = User::factory()->create();
        $this->ticket(['assigned_to' => $yo->id, 'estado' => 'Nuevo']);
        $this->ticket(['assigned_to' => $yo->id, 'estado' => 'Cerrado']);
        $this->ticket(['assigned_to' => $otro->id, 'estado' => 'Nuevo']);
        $total = DB::table('tickets')->count();

        foreach (['Todo' => [2, 1], 'Nuevo' => [1, 1]] as $estado => [$cantYo, $cantOtro]) {
            $filas = collect($this->enviar($yo, '/tickets/request-ticket-assigned-to', $estado)->assertOk()->json());
            $fYo = $filas->firstWhere('asignado', $yo->name);
            $fOtro = $filas->firstWhere('asignado', $otro->name);
            $this->assertSame($cantYo, $fYo['cantidad'], "cantidad de yo con $estado");
            $this->assertSame($cantOtro, $fOtro['cantidad'], "cantidad de otro con $estado");
            $this->assertEqualsWithDelta($cantYo * 100 / $total, $fYo['porcentaje'], 0.001);
        }
    }
}
