<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #1434 — la pestaña Dispositivos y conexiones termina de cargar y no deja capas encima.
 * Corre el `loadData` real de SiteConfiguration.vue en Node (tests/Unit/js/cargaSite.harness.mjs).
 */
class MapaRedCargaSiteJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/cargaSite.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $r = json_decode($salida, true);
        $this->assertIsArray($r, $salida);
        $this->assertArrayNotHasKey('error', $r, $salida);

        return self::$r = $r;
    }

    public function test_ninguna_carga_deja_la_capa_pegada(): void
    {
        foreach (['exito', 'vacio', 'falla_dibujo', 'falla_red'] as $caso) {
            $this->assertSame(0, $this->r()[$caso]['capas_al_terminar'], "El caso «{$caso}» dejó la capa de carga encima");
        }
    }

    public function test_los_errores_avisan_en_vez_de_quedarse_callados(): void
    {
        $this->assertSame(0, $this->r()['exito']['avisos']);
        foreach (['vacio', 'falla_dibujo', 'falla_red'] as $caso) {
            $this->assertSame(1, $this->r()[$caso]['avisos'], $caso);
        }
    }

    public function test_la_carga_exitosa_deja_las_marcas_de_rendimiento(): void
    {
        $this->assertSame(['mapared:site:inicio', 'mapared:site:datos', 'mapared:site:lienzo'], $this->r()['exito']['marcas']);
    }
}
