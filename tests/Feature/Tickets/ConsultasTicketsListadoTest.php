<?php

namespace Tests\Feature\Tickets;

use App\Http\HelpersModule\module\ticket\TicketsDatatableHelper;
use App\Models\ColumnDatatableModule;
use App\Models\Module;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3533 (patrón de las pruebas de consultas constantes de Inventario, #2528): el listado de tickets
 * (consulta + armado de filas del helper de /tickets/table) no debe hacer consultas por fila.
 * Se mide con 1 y con 30 tickets. Solo pruebas, datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasTicketsListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const COLUMNAS = ['id', 'topic', 'customer_lead', 'priority', 'estado', 'group', 'type', 'assigned_to', 'date_time', 'phone'];

    private function sembrarModulo(): void
    {
        $modulo = Module::firstOrCreate(['name' => 'Ticket'], ['slug' => 'ticket']);
        if ($modulo->columnsDatatable()->count() === 0) {
            foreach (self::COLUMNAS as $i => $c) {
                ColumnDatatableModule::create(['module_id' => $modulo->id, 'name' => $c, 'label' => $c, 'order' => (string) ($i + 1)]);
            }
        }
    }

    private function sembrarTickets(int $n): void
    {
        $filas = [];
        for ($i = 1; $i <= $n; $i++) {
            $filas[] = [
                'topic' => "Prueba 3533 #$i", 'estado' => 'Nuevo', 'priority' => 3,
                'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('tickets')->insert($filas);
    }

    /** @return array{0:int,1:int} [filas armadas, consultas] */
    private function medir(): array
    {
        $helper = app(TicketsDatatableHelper::class);
        $req = Request::create('/tickets/table', 'POST', ['draw' => 1, 'buttons' => json_encode([])]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $filas = $helper->ordering_query(0, 100, 'id', 'desc', [['estado' => 'Nuevo']]);
        $r = $helper->transform(collect(['array' => $filas, 'totalData' => $filas->count(), 'totalFiltered' => $filas->count(), 'request' => $req]));
        $helper->count([['estado' => 'Nuevo']]);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [count($r['data']), $consultas];
    }

    public function test_listado_de_tickets_no_hace_consultas_por_fila(): void
    {
        $this->sembrarModulo();
        DB::table('tickets')->delete(); // dentro de la transacción: se deshace sola

        $this->sembrarTickets(1);
        [$filas1, $q1] = $this->medir();
        $this->sembrarTickets(29);
        [$filas30, $q30] = $this->medir();

        fwrite(STDERR, "\n[#3533] listado de tickets: 1 fila = $q1 consultas; 30 filas = $q30 consultas\n");
        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        $this->assertSame($q1, $q30, "Con 30 tickets hizo $q30 consultas y con 1 hizo $q1: no deben crecer con las filas");
    }
}
