<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3843: estadísticas de ventas de SaleController (salesByMedium, salesByMonth, rankingSales,
 * totales). Solo se prueba; datos inventados en megaisp_test y DatabaseTransactions.
 * Ejecutar: php artisan test tests/Feature/Vendedores/VentasEstadisticasTest.php
 */
class VentasEstadisticasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const DESDE = '2001-03-01';

    private const HASTA = '2001-03-31';

    private const VACIO_DESDE = '1999-01-01';

    private const VACIO_HASTA = '1999-01-31';

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        config(['unificacion.interruptores.ranking_ventas_i2' => false]);

        $this->vendedor = User::forceCreate([
            'name' => 'Vendedor sintético ventas',
            'login_user' => 'prueba_ventas_' . uniqid(),
            'estado' => 'activo',
        ]);
        $this->actingAs($this->vendedor);

        $medio = DB::table('medium_sales')->insertGetId(['name' => 'Medio sintético']);
        $this->venta($medio, '2001-03-10', 'Activo');
        $this->venta($medio, '2001-03-10', 'Activo');
        $this->venta(null, '2001-03-20', 'Perdido');
        $this->medio = $medio;
    }

    private int $medio;

    private function venta(?int $medio, string $fecha, string $estado): void
    {
        DB::table('client_main_information')->insert([
            'client_id' => random_int(900000000, 999999999),
            'name' => 'Cliente sintético',
            'seller_id' => $this->vendedor->id,
            'medium_id' => $medio,
            'activation_date' => $fecha,
            'estado' => $estado,
        ]);
    }

    public function test_ventas_por_medio_con_rango_valido(): void
    {
        $r = $this->getJson('/vendedores/ventas/salesByMedium/' . self::DESDE . '/' . self::HASTA)->assertOk();

        $fila = collect($r->json())->firstWhere('name', 'Medio sintético');
        $this->assertNotNull($fila);
        $this->assertSame(2, (int) $fila['total']);
        $this->assertEqualsWithDelta(200 / 3, (float) $fila["percentage"], 0.01);
    }

    public function test_ventas_por_medio_con_rango_vacio(): void
    {
        $this->getJson('/vendedores/ventas/salesByMedium/' . self::VACIO_DESDE . '/' . self::VACIO_HASTA)
            ->assertOk()->assertExactJson([]);
    }

    public function test_ventas_por_mes_devuelve_las_dos_series(): void
    {
        $this->getJson('/vendedores/ventas/salesByMonth')
            ->assertOk()
            ->assertJsonStructure(['current_month', 'previous_month']);
    }

    public function test_ventas_y_prospectos_por_rango(): void
    {
        $r = $this->getJson('/vendedores/ventas/salesAndProspectsByDateRange/' . self::DESDE . '/' . self::HASTA)
            ->assertOk()->assertJsonStructure(['sales', 'prospects']);
        $this->assertSame(3, (int) collect($r->json('sales'))->sum('sales'));

        $this->getJson('/vendedores/ventas/salesAndProspectsByDateRange/' . self::VACIO_DESDE . '/' . self::VACIO_HASTA)
            ->assertOk()->assertExactJson(['sales' => [], 'prospects' => []]);
    }

    public function test_ranking_con_rango_valido_y_vacio(): void
    {
        $r = $this->getJson('/vendedores/ventas/rankingSales/' . self::DESDE . '/' . self::HASTA)->assertOk();
        $fila = collect($r->json())->firstWhere('name', 'Vendedor sintético ventas');
        $this->assertNotNull($fila);
        $this->assertSame(3, (int) $fila['sales']);

        $this->getJson('/vendedores/ventas/rankingSales/' . self::VACIO_DESDE . '/' . self::VACIO_HASTA)
            ->assertOk()->assertExactJson([]);
    }

    public function test_totales_de_ventas_prospectos_y_perdidas(): void
    {
        $ventas = (int) $this->getJson('/vendedores/ventas/total-sales')->assertOk()->json();
        $perdidas = (int) $this->getJson('/vendedores/ventas/total-lost-sales')->assertOk()->json();
        $this->getJson('/vendedores/ventas/total-prospects')->assertOk();

        $this->assertGreaterThanOrEqual(3, $ventas);
        $this->assertGreaterThanOrEqual(1, $perdidas);
        $this->assertSame($ventas, DB::table('client_main_information')->count());
    }
}
