<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Modules\Addons\Tickets\Controllers\TicketController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #4068 (seguimiento de #3846): plazo de atención con el interruptor tickets_plazos_g3c.
 * Encendido el cálculo trae en_tiempo/por_vencer/vencido; apagado no aparece. Datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class PlazoEnBandejaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function ticketConEdad(int $horas): int
    {
        DB::table('ticket_plazos')->delete();
        DB::table('ticket_plazos')->insert([
            'type' => null, 'priority' => null, 'horas_resolucion' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('tickets')->insertGetId([
            'topic' => 'Prueba 4068', 'estado' => 'Nuevo', 'priority' => 3, 'phone' => '5550000000',
            'created_at' => now()->subHours($horas), 'updated_at' => now(),
        ]);
    }

    private function plazo(int $id): ?array
    {
        return app(TicketController::class)->getTimeLapsed($id)['plazo'] ?? null;
    }

    public function test_encendido_trae_los_tres_estados(): void
    {
        config(['unificacion.interruptores.tickets_plazos_g3c' => true]);

        $this->assertSame('en_tiempo', $this->plazo($this->ticketConEdad(2))['estado']);
        $this->assertSame('por_vencer', $this->plazo($this->ticketConEdad(9))['estado']);
        $this->assertSame('vencido', $this->plazo($this->ticketConEdad(11))['estado']);
    }

    public function test_apagado_no_trae_plazo(): void
    {
        config(['unificacion.interruptores.tickets_plazos_g3c' => false]);

        $this->assertArrayNotHasKey('plazo', app(TicketController::class)->getTimeLapsed($this->ticketConEdad(11)));
    }

    public function test_sin_plazo_configurado_no_inventa_nada(): void
    {
        config(['unificacion.interruptores.tickets_plazos_g3c' => true]);
        $id = $this->ticketConEdad(11);
        DB::table('ticket_plazos')->delete();

        $this->assertNull($this->plazo($id));
    }
}
