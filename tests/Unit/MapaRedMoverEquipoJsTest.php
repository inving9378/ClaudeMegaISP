<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use PHPUnit\Framework\TestCase;

/**
 * #2182 — destino al mover un equipo entre racks (helper/moverEquipo.js): corre el JS real con Node y compara
 * «no cabe» con la copia PHP. Solo datos genéricos.
 */
class MapaRedMoverEquipoJsTest extends TestCase
{
    private static ?array $r = null;

    private function r(): array
    {
        if (self::$r !== null) {
            return self::$r;
        }
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/moverEquipo.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");

        return self::$r = json_decode($salida, true);
    }

    public function test_no_cabe_da_lo_mismo_que_php(): void
    {
        $otros = [['nombre' => 'A', 'rack_u' => 1, 'alto_u' => 1], ['nombre' => 'B', 'rack_u' => 5, 'alto_u' => 2]];
        $esperado = array_map(
            fn ($c) => DisposicionRack::motivoNoCabe($otros, $c[0], $c[1], 8),
            [[3, 2], [4, 2], [0, 1], [8, 2], [7, 2]]
        );
        $this->assertSame($esperado, $this->r()['motivos']);
        $this->assertNull($esperado[0]);
        $this->assertNotNull($esperado[1]);
    }

    public function test_la_lista_del_dialogo_solo_trae_lugares_donde_cabe(): void
    {
        $r = $this->r();
        $this->assertSame([2, 3, 7], array_column($r['posiciones'], 'u'));
        $this->assertSame('U2–3 · debajo de «A»', $r['posiciones'][0]['etiqueta']);
        $this->assertSame('U3–4 · arriba de «B»', $r['posiciones'][1]['etiqueta']);
        $this->assertSame([], $r['sinLugar']);
    }

    public function test_u_que_pide_el_arrastre(): void
    {
        $this->assertSame(
            ['arribaDeB' => 3, 'debajoDeB' => 7, 'debajoDeA' => 2, 'enLibres' => 3, 'enLibresSinSalirse' => 3, 'propioQuieto' => 5, 'propioSubeUno' => 4],
            $this->r()['arrastre']
        );
    }

    public function test_recuadro_rack_y_apilado(): void
    {
        $r = $this->r();
        $this->assertEquals(['y' => 76, 'h' => 40], $r['franja']);
        $this->assertSame([2, null], $r['rack']);
        $this->assertSame([true, false], $r['apilado']);
    }
}
