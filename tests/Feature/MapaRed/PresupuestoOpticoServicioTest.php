<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Services\OpticalBudgetService;
use App\Modules\Addons\MapaRed\Services\RedGraphService;
use PHPUnit\Framework\TestCase;

/**
 * #4076 — OpticalBudgetService::calcular(): suma de pérdidas por cable, empalme y splitter
 * contra un valor calculado a mano. El trazo se simula (RedGraphService falso) con datos
 * inventados; sin BD (sin puerto PON ni serie de ONT no se consulta nada).
 */
class PresupuestoOpticoServicioTest extends TestCase
{
    private function servicioCon(array $segmentos): OpticalBudgetService
    {
        $grafo = $this->createMock(RedGraphService::class);
        $grafo->method('trazar')->willReturn([
            'completa' => true,
            'motivo_corte' => null,
            'longitud_total_metros' => 3500.0,
            'puerto_pon' => null,
            'segmentos' => $segmentos,
        ]);

        return new OpticalBudgetService($grafo);
    }

    private function segmentos(): array
    {
        return [
            ['tipo' => 'cable', 'metros' => 2000],
            ['tipo' => 'empalme', 'perdida_db' => 0.1],
            ['tipo' => 'splitter', 'perdida_db' => 10.5],
            ['tipo' => 'cable', 'metros' => 1500],
            ['tipo' => 'empalme', 'perdida_db' => 0.1],
            ['tipo' => 'nodo', 'perdida_db' => 9.9], // tipo desconocido: no suma
        ];
    }

    public function test_suma_cable_empalme_y_splitter_en_ventana_1490(): void
    {
        $r = $this->servicioCon($this->segmentos())->calcular(new MapaRedEnlaceServicio(), '1490');

        // 3.5 km × 0.25 = 0.875 + empalmes 0.2 + splitter 10.5 = 11.575
        $this->assertEqualsWithDelta(11.575, $r['total_perdida_db'], 0.0001);
        $this->assertSame([0.5, 0.1, 10.5, 0.375, 0.1, 0.0], array_column($r['desglose'], 'perdida_db'));
        // TX default 5.0 − 11.575 = −6.575 (dentro de −28…−8? no: es mayor que −8 → no cierra)
        $this->assertEqualsWithDelta(-6.575, $r['rx_estimado_dbm'], 0.0001);
        $this->assertFalse($r['cierra']);
        $this->assertFalse($r['tx_olt_es_real']);
        $this->assertNull($r['rx_real_dbm']);
        $this->assertNull($r['dentro_de_tolerancia']);
    }

    public function test_la_ventana_1310_atenua_mas_que_1490(): void
    {
        $r = $this->servicioCon($this->segmentos())->calcular(new MapaRedEnlaceServicio(), '1310');

        // 3.5 km × 0.35 = 1.225 + 0.2 + 10.5 = 11.925
        $this->assertEqualsWithDelta(11.925, $r['total_perdida_db'], 0.0001);
        $this->assertSame('1310', $r['ventana']);
    }

    public function test_ventana_invalida_cae_a_la_default(): void
    {
        $r = $this->servicioCon($this->segmentos())->calcular(new MapaRedEnlaceServicio(), '9999');

        $this->assertSame(OpticalBudgetService::VENTANA_DEFAULT, $r['ventana']);
        $this->assertEqualsWithDelta(11.575, $r['total_perdida_db'], 0.0001);
    }

    public function test_enlace_que_cierra_cuando_el_rx_cae_en_rango(): void
    {
        $r = $this->servicioCon([
            ['tipo' => 'cable', 'metros' => 4000],
            ['tipo' => 'splitter', 'perdida_db' => 13.0],
        ])->calcular(new MapaRedEnlaceServicio());

        // 4 km × 0.25 = 1.0 + 13.0 = 14.0 → RX = 5.0 − 14.0 = −9.0
        $this->assertEqualsWithDelta(14.0, $r['total_perdida_db'], 0.0001);
        $this->assertEqualsWithDelta(-9.0, $r['rx_estimado_dbm'], 0.0001);
        $this->assertTrue($r['cierra']);
    }
}
