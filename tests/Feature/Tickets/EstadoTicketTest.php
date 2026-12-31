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
 * #3564: cambios de estado válidos de un ticket (setStatusTicketById):
 * Nuevo → Trabajo en curso → Cerrado, con su registro de cierre (closed_at).
 * Solo pruebas, datos inventados.
 */
class EstadoTicketTest extends TestCase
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

    private function ticket(): int
    {
        return DB::table('tickets')->insertGetId([
            'topic' => 'Prueba 3564', 'estado' => 'Nuevo', 'priority' => 3,
            'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_recorre_nuevo_en_proceso_cerrado_y_deja_registro_de_cierre(): void
    {
        // El único rastro que deja hoy el cambio de estado es closed_at (el modelo
        // no registra `estado` en activity_log). Se fija al cerrar con el interruptor.
        config(['unificacion.interruptores.tickets_fechas_g3a' => true]);
        $id = $this->ticket();
        $this->assertNull(Ticket::find($id)->closed_at);

        $this->cambiar($id, 'Trabajo en curso')->assertOk();
        $t = Ticket::find($id);
        $this->assertSame('Trabajo en curso', $t->estado);
        $this->assertNull($t->closed_at);

        $this->cambiar($id, 'Cerrado')->assertOk();
        $t = Ticket::find($id);
        $this->assertSame('Cerrado', $t->estado);
        $this->assertNotNull($t->closed_at);
    }

    /** @dataProvider estadosNoPermitidos */
    public function test_estado_no_permitido_desde_cerrado_se_rechaza_sin_tocar_estado_ni_historial($valor): void
    {
        $id = DB::table('tickets')->insertGetId([
            'topic' => 'Prueba 3565', 'estado' => 'Cerrado', 'priority' => 3,
            'phone' => '5550000000', 'closed_at' => '2026-01-02 03:04:05',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $historial = DB::table('activity_log')->where('subject_type', Ticket::class)->where('subject_id', $id)->count();

        $this->cambiar($id, $valor)->assertStatus(302);

        $t = Ticket::find($id);
        $this->assertSame('Cerrado', $t->estado);
        $this->assertStringStartsWith('2026-01-02 03:04:05', (string) $t->closed_at);
        $this->assertSame($historial, DB::table('activity_log')->where('subject_type', Ticket::class)->where('subject_id', $id)->count());
    }

    public static function estadosNoPermitidos(): array
    {
        return [
            'minúsculas' => ['cerrado'],
            'inexistente' => ['Reabierto'],
            'vacío' => [''],
        ];
    }

    public function test_estado_invalido_se_rechaza_y_no_cambia_nada(): void
    {
        $id = $this->ticket();

        $this->cambiar($id, 'Inventado')->assertStatus(302);

        $this->assertSame('Nuevo', Ticket::find($id)->estado);
        $this->assertNull(Ticket::find($id)->closed_at);
    }
}
