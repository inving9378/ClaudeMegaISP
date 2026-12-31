<?php

namespace Tests\Feature\Tickets;

use App\Modules\Addons\Tickets\Controllers\DashboardController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #4060: dashboard de Tickets, conteos por estado (tarjetas) y por rango de fechas
 * (DashboardController::getStatisticsForTarjetsByStatus / getTicketsByDateAndStatus).
 * Solo pruebas, datos inventados dentro de una transacción. Los conteos de tarjetas son
 * globales, así que se comparan como diferencia contra la línea base previa.
 */
class DashboardTicketsEstadosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function ticket(array $extra = []): int
    {
        return DB::table('tickets')->insertGetId(array_merge([
            'topic' => 'Prueba 4060', 'estado' => 'Nuevo', 'priority' => 3,
            'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    public function test_tarjetas_cuentan_por_estado(): void
    {
        $antes = (new DashboardController())->getStatisticsForTarjetsByStatus();

        $this->ticket(['estado' => 'Nuevo']);
        $this->ticket(['estado' => 'Nuevo']);
        $this->ticket(['estado' => 'Cerrado']);
        $this->ticket(['estado' => 'Reciclado']);

        $despues = (new DashboardController())->getStatisticsForTarjetsByStatus();

        $this->assertSame(2, (int) $despues['Nuevo']['total'] - (int) $antes['Nuevo']['total']);
        $this->assertSame(1, (int) $despues['Cerrado']['total'] - (int) $antes['Cerrado']['total']);
        $this->assertSame(1, (int) $despues['Reciclado']['total'] - (int) $antes['Reciclado']['total']);
        $this->assertSame(0, (int) $despues['Resueltos']['total'] - (int) $antes['Resueltos']['total']);
        $this->assertSame('/tickets/cerrados', $despues['Cerrado']['link']);
    }

    public function test_rango_de_fechas_es_inclusivo_en_los_bordes(): void
    {
        // Rango lejano para aislarse de datos existentes.
        $dentroInicio = $this->ticket(['created_at' => '2001-03-04 00:00:00']);
        $dentroFin = $this->ticket(['created_at' => '2001-03-06 23:59:59']);
        $this->ticket(['created_at' => '2001-03-03 23:59:59']);
        $this->ticket(['created_at' => '2001-03-07 00:00:00']);
        $this->ticket(['created_at' => '2001-03-05 12:00:00', 'estado' => 'Cerrado']);

        $c = new DashboardController();

        $todo = $c->getTicketsByDateAndStatus('2001-03-04', '2001-03-06', 'Todo');
        $this->assertSame(3, array_sum(array_column($todo, 'cantidad')));
        $this->assertSame('Sin asignar', $todo[0]['asignado']);
        $this->assertEquals(100, $todo[0]['porcentaje']);

        $nuevo = $c->getTicketsByDateAndStatus('2001-03-04', '2001-03-06', 'Nuevo');
        $this->assertSame(2, array_sum(array_column($nuevo, 'cantidad')));

        $cerrado = $c->getTicketsByDateAndStatus('2001-03-04', '2001-03-06', 'Cerrado');
        $this->assertSame(1, array_sum(array_column($cerrado, 'cantidad')));

        $vacio = $c->getTicketsByDateAndStatus('2001-03-10', '2001-03-11', 'Todo');
        $this->assertSame([], $vacio);
        $this->assertNotNull($dentroInicio + $dentroFin);
    }
}
