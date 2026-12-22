<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Addons\Tickets\Controllers\DashboardController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Gráfica «tickets por responsable» del panel de Tickets (/tickets).
 * Antes: un ticket sin responsable, o de un usuario borrado, tiraba un 500, y cada ticket salía como
 * rebanada propia porque se agrupaba también por la hora de creación.
 */
class TicketsPanelResponsablesTest extends TestCase
{
    use DatabaseTransactions;

    private const DIA = '2031-03-10';

    private function ticket(?int $responsable, string $estado = 'Nuevo', string $hora = '10:00:00'): void
    {
        DB::table('tickets')->insert([
            'topic' => 'Prueba del panel', 'estado' => $estado, 'assigned_to' => $responsable,
            'created_at' => self::DIA . ' ' . $hora, 'updated_at' => self::DIA . ' ' . $hora,
        ]);
    }

    private function panel(string $estado = 'Todo'): array
    {
        return app(DashboardController::class)->getTicketsByDateAndStatus(self::DIA, self::DIA, $estado);
    }

    public function test_suma_por_responsable_y_junta_los_que_no_tienen_responsable(): void
    {
        $tecnico = User::factory()->create(['name' => 'Técnico de prueba']);
        $borrado = User::factory()->create(['name' => 'Usuario que se borra']);
        $idBorrado = $borrado->id;
        $borrado->forceDelete();

        $this->ticket($tecnico->id, 'Nuevo', '09:00:00');
        $this->ticket($tecnico->id, 'Nuevo', '11:30:00');
        $this->ticket($tecnico->id, 'Cerrado', '12:00:00');
        $this->ticket(null, 'Nuevo', '13:00:00');
        $this->ticket($idBorrado, 'Nuevo', '14:00:00');

        $filas = collect($this->panel())->keyBy('asignado');

        $this->assertCount(2, $filas, 'una rebanada por responsable, no una por ticket');
        $this->assertSame(3, $filas['Técnico de prueba']['cantidad']);
        $this->assertSame(2, $filas['Sin asignar']['cantidad']);
        $this->assertEqualsWithDelta(60.0, $filas['Técnico de prueba']['porcentaje'], 0.001);
        $this->assertEqualsWithDelta(40.0, $filas['Sin asignar']['porcentaje'], 0.001);
    }

    public function test_filtra_por_estado(): void
    {
        $tecnico = User::factory()->create(['name' => 'Técnico de prueba']);
        $this->ticket($tecnico->id, 'Nuevo');
        $this->ticket($tecnico->id, 'Cerrado');
        $this->ticket(null, 'Cerrado');

        $filas = collect($this->panel('Nuevo'))->keyBy('asignado');

        $this->assertSame(['Técnico de prueba'], $filas->keys()->all());
        $this->assertSame(1, $filas['Técnico de prueba']['cantidad']);
        $this->assertEqualsWithDelta(100.0, $filas['Técnico de prueba']['porcentaje'], 0.001);
    }

    public function test_sin_tickets_en_el_rango_devuelve_vacio(): void
    {
        $this->assertSame([], $this->panel());
    }
}
