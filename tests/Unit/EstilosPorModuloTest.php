<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Cada página baja solo el JS de lo que usa (registro/<modulo>.js): los estilos que comparte con otras van en un
 * .css que importa cada una. Si viven dentro de otra página, no le llegan (21-dic: Sandbox, Config. VoIP de Campañas,
 * la IA de VoIP y el panel de documentos de Flotas se quedaron sin colores).
 */
class EstilosPorModuloTest extends TestCase
{
    private const JS = __DIR__ . '/../../resources/js/';

    /** @return array<string, array{string, string, string[]}> marca que usa la página, dónde se define, quién la importa */
    public static function compartidos(): array
    {
        return [
            'campañas' => ['/class="[^"]*\bcp-raiz\b/', '/^ *--cp-superficie:/m', ['campanas.css', 'ia-kit.css']],
            'tarjetas de flotas' => ['/class="[^"]*\bflt-mini-/', '/^\.flt-mini-/m', ['flotas-tarjetas.css']],
        ];
    }

    /** @dataProvider compartidos */
    public function test_cada_pagina_importa_los_estilos_compartidos_que_usa(string $usa, string $define, array $archivos): void
    {
        // Solo las que una página usa como etiqueta («raiz»): las demás van dentro de una de esas.
        $registradas = implode('', array_map(fn ($f) => strstr(file_get_contents($f) . 'export const globales', 'export const globales', true), glob(self::JS . 'registro/*.js')));
        $importa = '/^import [\'"][^\'"]*(' . implode('|', array_map('preg_quote', $archivos)) . ')[\'"];/m';
        $paginas = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::JS . 'components', \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() !== 'vue') {
                continue;
            }
            $vue = file_get_contents($f->getPathname());
            $this->assertDoesNotMatchRegularExpression($define, $vue, "{$f->getFilename()}: ese estilo va en " . $archivos[0]);
            if (preg_match($usa, $vue) && str_contains($registradas, '/' . $f->getFilename() . '"')) {
                $paginas++;
                $this->assertMatchesRegularExpression($importa, $vue, "{$f->getFilename()} usa estilos compartidos y no importa {$archivos[0]}");
            }
        }
        $this->assertGreaterThan(0, $paginas);
    }
}
