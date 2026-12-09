<?php

namespace Tests\Feature\Inventario;

use App\Modules\Addons\Inventario\Services\StockMinimoService;
use Tests\TestCase;

/** #2486 — cálculo de estado y cantidad sugerida (sin tocar datos). */
class StockMinimoCalculoTest extends TestCase
{
    public function test_estado_normal_bajo_y_agotado(): void
    {
        $this->assertSame('agotado', StockMinimoService::estado(0, 5));
        $this->assertSame('bajo', StockMinimoService::estado(3, 5));
        $this->assertSame('normal', StockMinimoService::estado(5, 5));
    }

    public function test_sugerido_llega_al_maximo_mas_consumo_de_reposicion(): void
    {
        config(['inventario.alertas_minimo.semanas_reposicion' => 2]);
        $this->assertSame(20.0, StockMinimoService::sugerido(10, 20, 5));
        $this->assertSame(0.0, StockMinimoService::sugerido(50, 20, 0));
    }

    public function test_flag_apagada_por_defecto(): void
    {
        config(['inventario.alertas_minimo.activo' => false]);
        $this->assertFalse(StockMinimoService::activo());
    }
}
