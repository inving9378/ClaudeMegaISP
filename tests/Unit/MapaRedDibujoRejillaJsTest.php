<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1986 — texto de U libres de los racks a escala: corre el helper JS real. */
class MapaRedDibujoRejillaJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/dibujoRejilla.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_u_libres(): void
    {
        $this->assertSame(['37 U libres de 42', '42 U libres de 42', '0 U libres de 42'], $this->r()['libres']);
    }
}
