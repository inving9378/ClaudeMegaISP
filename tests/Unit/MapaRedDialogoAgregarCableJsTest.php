<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2060 — «Agregar cable al Ducto»: monta el componente Vue real ya abierto. */
class MapaRedDialogoAgregarCableJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/dialogoAgregarCable.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_montado_ya_abierto_consulta_una_vez_y_dice_buscando(): void
    {
        $r = $this->r()['cargando'];
        $this->assertSame(1, $r['llamadas']);
        $this->assertStringContainsString('Buscando', $r['texto']);
    }

    public function test_vacio_muestra_el_motivo(): void
    {
        $this->assertStringContainsString('Sin troncales cerca.', $this->r()['vacio']['texto']);
        $this->assertStringContainsString('No hay troncales', $this->r()['vacioSinMensaje']['texto']);
    }

    public function test_error_del_servidor_o_por_defecto(): void
    {
        $this->assertStringContainsString('El site no tiene coordenadas.', $this->r()['error']['texto']);
        $this->assertStringContainsString('No se pudieron buscar las troncales', $this->r()['errorSinMensaje']['texto']);
        $this->assertStringContainsString('No se pudieron buscar las troncales', $this->r()['excepcion']['texto']);
    }

    public function test_vacio_ofrece_ampliar_la_distancia(): void
    {
        $r = $this->r()['vacio'];
        $this->assertStringContainsString('Ampliar a 500 m', $r['texto']);
        $this->assertStringContainsString('Ampliar a 1 km', $r['texto']);
        $this->assertSame([200, 500], array_column($r['filtros'], 'radio_m'));
        $this->assertStringNotContainsString('Ampliar a 500 m', $r['despues']);
    }

    public function test_marcas_y_filtro_por_nombre(): void
    {
        $r = $this->r()['filtro'];
        $this->assertStringContainsString('fuera de rango', $r['texto']);
        $this->assertStringContainsString('ya en Ducto 2', $r['texto']);
        $this->assertStringContainsString('FO12 · 12 hilos · 40 m', $r['texto']);
        $this->assertSame('lejos', $r['filtro']);
        $this->assertStringContainsString('Troncal Lejos', $r['despues']);
        $this->assertStringNotContainsString('Troncal Cerca', $r['despues']);
    }

    public function test_fuera_de_rango_pide_confirmacion_y_las_ocupadas_no_se_eligen(): void
    {
        $r = $this->r()['agregar'];
        $this->assertFalse($r['ocupadaElegible']);
        $this->assertSame(0, $r['antes']);
        $this->assertStringContainsString('¿Agregarla de todos modos?', $r['aviso']);
        $this->assertSame([['ruta_id' => 12], ['ruta_id' => 10]], $r['agregados']);
    }
}
