<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use App\Modules\Core\CRM\Models\CrmLeadInformation;
use App\Modules\Core\Dashboard\Controllers\StaticsController;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3686: caracteriza los endpoints /statics/* (ventas y prospectos del Dashboard).
 * Datos inventados; cada prueba filtra por vendedores propios y rangos en 2031 para no
 * mezclarse con lo que ya haya en la base. Correr SOLO por nombre de archivo (megaisp_test).
 */
class StaticsControllerTest extends LaravelTestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $ana;
    private User $beto;
    private int $medioA;
    private int $medioB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Vendedora Ana Prueba']);
        $this->beto = User::factory()->create(['name' => 'Vendedor Beto Prueba']);
        $this->medioA = DB::table('medium_sales')->insertGetId(['name' => 'Medio Prueba A', 'created_at' => now(), 'updated_at' => now()]);
        $this->medioB = DB::table('medium_sales')->insertGetId(['name' => 'Medio Prueba B', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function venta(User $vendedor, string $fecha, ?int $medio = null, string $estado = 'Activo'): void
    {
        $c = Client::factory()->create();
        $m = ClientMainInformation::factory()->forClient($c)->create();
        DB::table('client_main_information')->where('id', $m->id)->update([
            'seller_id' => $vendedor->id,
            'activation_date' => $fecha,
            'medium_id' => $medio,
            'estado' => $estado,
        ]);
    }

    private function prospecto(User $dueno, string $contacto, string $estado, ?string $creado = null): void
    {
        $lead = CrmLeadInformation::create([
            'crm_id' => DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]),
            'crm_status' => $estado,
            'owner_id' => $dueno->id,
            'last_contacted' => $contacto,
        ]);
        if ($creado) {
            DB::table('crm_lead_information')->where('id', $lead->id)->update(['created_at' => $creado]);
        }
    }

    private function req(array $range = null): Request
    {
        return Request::create('/statics', 'POST', $range ? ['range' => $range] : []);
    }

    private function datos($resp)
    {
        return json_decode(json_encode($resp->getData()), true);
    }

    /** El modelo agrega atributos calculados a cada fila; la prueba solo compara las columnas del reporte. */
    private function solo(array $filas, array $llaves): array
    {
        return array_map(fn ($f) => array_intersect_key($f, array_flip($llaves)), $filas);
    }

    private function rango(): array
    {
        return ['2031-03-01', '2031-03-31'];
    }

    public function test_sales_and_prospects_agrupa_por_dia_y_filtra_por_vendedor(): void
    {
        $this->venta($this->ana, '2031-03-05');
        $this->venta($this->ana, '2031-03-05');
        $this->venta($this->ana, '2031-03-09');
        $this->venta($this->beto, '2031-03-05');
        $this->prospecto($this->ana, '2031-03-05 10:00:00', 'nuevo');
        $this->prospecto($this->beto, '2031-03-06 10:00:00', 'nuevo');

        $ctl = new StaticsController();
        $ana = $this->datos($ctl->salesAndProspects($this->req($this->rango()), $this->ana->id));

        $this->assertSame([['date' => '2031-03-05', 'sales' => 2], ['date' => '2031-03-09', 'sales' => 1]], $this->solo($ana['sales'], ['date', 'sales']));
        $this->assertSame([['date' => '2031-03-05', 'prospects' => 1]], $this->solo($ana['prospects'], ['date', 'prospects']));

        $todos = $this->datos($ctl->salesAndProspects($this->req($this->rango())));
        $dia5 = collect($todos['sales'])->firstWhere('date', '2031-03-05');
        $this->assertGreaterThanOrEqual(3, $dia5['sales']);
    }

    public function test_sales_and_prospects_con_un_solo_valor_de_rango_toma_ese_dia(): void
    {
        $this->venta($this->ana, '2031-04-10');
        $this->venta($this->ana, '2031-04-11');

        $r = $this->datos((new StaticsController())->salesAndProspects($this->req(['2031-04-10T00:00:00']), $this->ana->id));

        $this->assertSame([['date' => '2031-04-10', 'sales' => 1]], $this->solo($r['sales'], ['date', 'sales']));
        $this->assertSame([], $r['prospects']);
    }

    public function test_sales_by_medium_cuenta_y_calcula_porcentaje(): void
    {
        $this->venta($this->ana, '2031-03-02', $this->medioA);
        $this->venta($this->ana, '2031-03-03', $this->medioA);
        $this->venta($this->ana, '2031-03-04', $this->medioA);
        $this->venta($this->ana, '2031-03-05', $this->medioB);

        $r = collect($this->datos((new StaticsController())->salesByMedium($this->req($this->rango()), $this->ana->id)))->keyBy('name');

        $this->assertSame(3, $r['Medio Prueba A']['total']);
        $this->assertEquals(75, $r['Medio Prueba A']['percentage']);
        $this->assertSame(1, $r['Medio Prueba B']['total']);
        $this->assertEquals(25, $r['Medio Prueba B']['percentage']);
    }

    public function test_compare_sales_separa_mes_actual_y_anterior(): void
    {
        $hoy = Carbon::now();
        $anterior = Carbon::now()->startOfMonth()->subMonth();
        $this->venta($this->ana, $hoy->format('Y-m-') . '01');
        $this->venta($this->ana, $hoy->format('Y-m-') . '01');
        $this->venta($this->ana, $anterior->format('Y-m-') . '15');

        $r = $this->datos((new StaticsController())->compareSales($this->ana->id));

        $this->assertSame([['day' => 1, 'sales' => 2]], $this->solo($r['current_month'], ['day', 'sales']));
        $this->assertSame([['day' => 15, 'sales' => 1]], $this->solo($r['previous_month'], ['day', 'sales']));
    }

    public function test_prospects_by_status_agrupa_con_porcentaje_redondeado(): void
    {
        $this->prospecto($this->ana, '2031-05-01 09:00:00', 'nuevo', '2031-05-02 09:00:00');
        $this->prospecto($this->ana, '2031-05-01 09:00:00', 'nuevo', '2031-05-03 09:00:00');
        $this->prospecto($this->ana, '2031-05-01 09:00:00', 'cerrado', '2031-05-04 09:00:00');
        $this->prospecto($this->beto, '2031-05-01 09:00:00', 'nuevo', '2031-05-04 09:00:00');

        $r = collect($this->datos((new StaticsController())->prospectsByStatus($this->req(['2031-05-01', '2031-05-31 23:59:59']), $this->ana->id)))->keyBy('crm_status');

        $this->assertSame(2, $r['nuevo']['total']);
        $this->assertEquals(67, $r['nuevo']['percentage']);
        $this->assertSame(1, $r['cerrado']['total']);
        $this->assertEquals(33, $r['cerrado']['percentage']);
    }

    public function test_ranking_sales_ordena_por_ventas_descendente(): void
    {
        $this->venta($this->ana, '2031-06-01');
        $this->venta($this->beto, '2031-06-02');
        $this->venta($this->beto, '2031-06-03');

        $r = collect($this->datos((new StaticsController())->rankingSales($this->req(['2031-06-01', '2031-06-30']))));

        $this->assertSame('Vendedor Beto Prueba', $r[0]['name']);
        $this->assertSame(2, $r[0]['sales']);
        $this->assertSame('Vendedora Ana Prueba', $r[1]['name']);
        $this->assertSame(1, $r[1]['sales']);
    }

    public function test_totales_y_perdidas_cuentan_desde_junio_2024_y_perdidas_filtran_por_vendedor(): void
    {
        $ctl = new StaticsController();
        $ventas0 = $this->datos($ctl->getTotalSales());
        $pros0 = $this->datos($ctl->getTotalProspects());
        $perd0 = $this->datos($ctl->getLostSales());
        $perdAna0 = $this->datos($ctl->getLostSales($this->ana->id));

        $this->venta($this->ana, '2031-07-01', null, 'Perdido');
        $this->venta($this->beto, '2031-07-01', null, 'Activo');
        $this->venta($this->ana, '2023-01-01', null, 'Perdido'); // anterior al corte: no cuenta
        $this->prospecto($this->ana, '2031-07-01 08:00:00', 'nuevo');
        $this->prospecto($this->ana, '2023-01-01 08:00:00', 'nuevo'); // anterior al corte: no cuenta

        $this->assertSame($ventas0 + 2, $this->datos($ctl->getTotalSales()));
        $this->assertSame($pros0 + 1, $this->datos($ctl->getTotalProspects()));
        $this->assertSame($perd0 + 1, $this->datos($ctl->getLostSales()));
        $this->assertSame($perdAna0 + 1, $this->datos($ctl->getLostSales($this->ana->id)));
        $this->assertSame(0, $this->datos($ctl->getLostSales($this->beto->id)));
    }
}
