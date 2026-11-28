<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\DisposicionLienzo;
use PHPUnit\Framework\TestCase;

/**
 * #1332 — reglas puras del lienzo del site (racks y entradas, arrastre directo). Sin Laravel ni base.
 * MapaRedLienzoJsTest corre los mismos casos contra la copia JavaScript.
 */
class DisposicionLienzoTest extends TestCase
{
    private function rack(int $id, int $x, int $y, int $ancho = 200, int $alto = 300): array
    {
        return ['clave' => "rack-{$id}", 'tipo' => 'rack', 'nombre' => "Rack - {$id}", 'x' => $x, 'y' => $y, 'ancho' => $ancho, 'alto' => $alto];
    }

    private function entrada(int $id, int $x, int $y): array
    {
        return ['clave' => "entrada-{$id}", 'tipo' => 'entrada', 'nombre' => "Entrada {$id}", 'x' => $x, 'y' => $y, 'ancho' => 150, 'alto' => 100];
    }

    private function revisar(array $cajas, array $movidas, ?array $cuarto = null): array
    {
        return DisposicionLienzo::conflictos($cajas, $movidas, 80, 10, 20, $cuarto);
    }

    public function test_un_rack_encima_de_otro_se_rechaza(): void
    {
        $e = $this->revisar([$this->rack(1, 20, 20), $this->rack(2, 100, 20)], ['rack-2']);
        $this->assertCount(1, $e);
        $this->assertStringContainsString('encima de «Rack - 1»', $e[0]['motivo']);
    }

    public function test_entre_racks_debe_quedar_el_pasillo_de_80(): void
    {
        // Rack 1 termina en x = 220: a 79 px se rechaza, a 80 px se acepta.
        $this->assertStringContainsString('pasillo', $this->revisar([$this->rack(1, 20, 20), $this->rack(2, 299, 20)], ['rack-2'])[0]['motivo']);
        $this->assertSame([], $this->revisar([$this->rack(1, 20, 20), $this->rack(2, 300, 20)], ['rack-2']));
    }

    public function test_una_entrada_solo_pide_10_px(): void
    {
        $this->assertSame([], $this->revisar([$this->rack(1, 20, 20), $this->entrada(5, 230, 20)], ['entrada-5']));
        $this->assertStringContainsString('pegado', $this->revisar([$this->rack(1, 20, 20), $this->entrada(5, 225, 20)], ['entrada-5'])[0]['motivo']);
    }

    public function test_no_se_sale_de_la_orilla(): void
    {
        $this->assertStringContainsString('Se sale del lienzo', $this->revisar([$this->rack(1, 10, 20)], ['rack-1'])[0]['motivo']);
    }

    public function test_solo_se_revisa_lo_que_se_movio(): void
    {
        // Rack 1 y 2 ya estaban encimados (misma esquina): mover el 3 no tropieza con eso.
        $cajas = [$this->rack(1, 20, 20), $this->rack(2, 20, 20), $this->rack(3, 600, 20)];
        $this->assertSame([], $this->revisar($cajas, ['rack-3']));
    }

    public function test_cuarto_un_rack_no_sale_y_el_cuarto_no_deja_fuera_a_un_rack(): void
    {
        $cuarto = ['ancho' => 500, 'alto' => 400];
        $this->assertStringContainsString('Se sale del cuarto', $this->revisar([$this->rack(1, 400, 20)], ['rack-1'], $cuarto)[0]['motivo']);
        $this->assertSame([], $this->revisar([$this->rack(1, 280, 20)], ['rack-1'], $cuarto));
        // Las entradas pueden quedar fuera del cuarto.
        $this->assertSame([], $this->revisar([$this->entrada(5, 900, 20)], ['entrada-5'], $cuarto));
        // Achicar el cuarto dejando fuera a un rack se rechaza.
        $e = $this->revisar([$this->rack(1, 280, 20)], ['cuarto'], ['ancho' => 400, 'alto' => 400]);
        $this->assertStringContainsString('dejaría fuera a «Rack - 1»', $e[0]['motivo']);
    }
}
