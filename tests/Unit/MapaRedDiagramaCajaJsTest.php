<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2014 — lógica del dibujo de la caja de servicio (hormigas, orden por puerto, color por estado): corre el helper JS real. */
class MapaRedDiagramaCajaJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/diagramaCaja.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_puertos_en_orden_con_color_por_estado(): void
    {
        $this->assertSame([[1, 'activo', 'mr-caja-ok'], [2, 'suspendido', 'mr-caja-susp'], [5, 'libre', 'mr-caja-libre'], [8, 'activo', 'mr-caja-ok']], $this->r()['orden']);
        $this->assertSame('cortado', $this->r()['cortado']);
    }

    public function test_hormigas_solo_con_luz_y_direccion_por_mitad_del_splitter(): void
    {
        $this->assertSame([-1, -1, 1, 1, 0], $this->r()['dir']);
        $this->assertSame([true, false, false], $this->r()['luz']);
    }

    public function test_empalme_clicable_con_tipo_y_perdida(): void
    {
        $p = $this->r()['punto'];
        $this->assertSame('Fusión · Hilo con puerto de splitter', $p['titulo']);
        $this->assertSame('0.10 dB', $p['perdida']);
        $this->assertTrue($p['estimado']);
    }

    public function test_misma_troncal_en_dos_entradas_es_un_solo_cable(): void
    {
        $this->assertSame([['Troncal A', 'AB'], ['Troncal B', 'B']], $this->r()['cables']);
        $this->assertSame([1, 2], $this->r()['lados']);
    }

    public function test_corte_con_distancia(): void
    {
        $this->assertSame([['hilo_id' => 1, 'buffer' => 1, 'numero' => 12, 'distancia' => '35.5 m']], $this->r()['cortes']);
    }
}
