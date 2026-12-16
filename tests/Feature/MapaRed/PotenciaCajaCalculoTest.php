<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PresupuestoCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #2809 (F1b de #2806) — caso típico del dibujo: OLT +3.0; 14 km×0.25; 5 empalmes×0.1; 4 conectores×0.3;
 * splitters 1:4 (7.2) y 1:8 (10.5) => -19.9 dBm. Presupuesto inyectado; solo megaisp_test.
 */
class PotenciaCajaCalculoTest extends TestCase
{
    use DatabaseTransactions;

    private function paso(string $nodo, string $concepto, float $perdida, float $acum, ?int $caja = null): array
    {
        return ['nodo' => $nodo, 'tipo' => 'x', 'concepto' => $concepto, 'perdida_db' => $perdida, 'origen' => 'catalogo',
            'detalle' => [], 'caja_id' => $caja, 'perdida_acumulada_db' => $acum, 'potencia_dbm' => round(3.0 - $acum, 3)];
    }

    private function inyectar(): void
    {
        $pasos = [
            $this->paso('pon', 'pon', 0.0, 0.0),
            $this->paso('tr', 'troncal', 3.5, 3.5),
            $this->paso('e1', 'empalme_intermedio', 0.5, 4.0),
            $this->paso('c1', 'frontal_trasera', 0.6, 4.6),
            $this->paso('c2', 'fusion_pigtail', 0.6, 5.2),
            $this->paso('s1', 'splitter', 7.2, 12.4),
            $this->paso('s2', 'splitter', 10.5, 22.9, 777),
        ];
        $this->mock(PresupuestoCajaService::class)->shouldReceive('presupuesto')->with(777)->andReturn([
            'pasos' => $pasos, 'esperada_dbm' => -19.9, 'potencia_inicial_dbm' => 3.0, 'pon' => ['origen' => 'capturado', 'dbm' => 3.0, 'puerto_id' => 1], 'avisos' => [],
        ]);
    }

    public function test_esperada_tipica_menos_19_9_dbm(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->inyectar();
        $r = app(PotenciaCajaCalculoService::class)->calcular(777);
        $this->assertEquals(-19.9, $r['esperada_dbm']);
        $this->assertEquals(22.9, $r['desglose']['total_db']);
        $this->assertEquals(3.0, $r['desglose']['potencia_inicial_dbm']);
        $this->assertEquals(17.7, $r['desglose']['filas']['splitters']);
        $this->assertEquals(3.5, $r['desglose']['filas']['fibra']);
        $this->assertSame(1, $r['desglose']['detalle']['empalmes']);
        $this->assertSame(2, $r['desglose']['detalle']['conectores']);
        $this->assertCount(2, $r['desglose']['detalle']['splitters']);
        $this->assertNull($r['real_dbm']);
        $this->assertContains('clientes', array_column($r['faltantes'], 'clave'));
    }

    public function test_endpoint_json(): void
    {
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
        $this->inyectar();
        $this->getJson('/mapa-red/api/service-box/777/potencia-calculo')->assertOk()
            ->assertJsonPath('caja_id', 777)->assertJsonPath('esperada_dbm', -19.9)
            ->assertJsonStructure(['desglose' => ['filas', 'total_db', 'potencia_inicial_dbm'], 'faltantes', 'tolerancias_db', 'origen_olt']);
    }
}
