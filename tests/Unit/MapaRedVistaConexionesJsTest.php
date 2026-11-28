<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2161 — conexiones por vista y «solo por Atrás»: corre el helper JS real (helper/caraPuerto.js). */
class MapaRedVistaConexionesJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/vistaConexiones.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_cada_vista_dibuja_solo_sus_conexiones(): void
    {
        // [frente, atrás, pantalla sin vistas]
        $this->assertSame([true, false, true], $this->r()['vistas']['equipoEquipo']);
        $this->assertSame([true, true, true], $this->r()['vistas']['conOrganizador']);
        $this->assertSame([false, true, true], $this->r()['vistas']['declaradoAtras']);
    }

    public function test_cable_de_entrada_a_organizador_solo_por_atras(): void
    {
        $this->assertSame([[true, false], [true, false], [false, false]], $this->r()['bloqueo']);
        $this->assertSame('Los cables de entrada se conectan por Atrás', $this->r()['aviso']);
    }
}
