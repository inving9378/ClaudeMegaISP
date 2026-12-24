<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2305 — formulario de «Información» de cajas: helper real en Node y montaje del componente compartido. */
class MapaRedCajaFormularioJsTest extends TestCase
{
    private const BASE = 'resources/js/components/module/mapared/components/';

    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/cajaFormulario.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>/dev/null', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_guardar_conserva_tipo_y_no_pisa_colores(): void
    {
        $r = $this->r();
        $this->assertTrue($r['sin_cambios']);
        $this->assertTrue($r['con_cambios']);
        $this->assertSame('segundo_nivel', $r['cambios']['data']['tipo_caja']);
        $this->assertSame(2, $r['cambios']['data']['nivel']);
        $this->assertSame('#9467bd', $r['cambios']['color']);
        $this->assertSame('CAJA-DEMO', $r['original_intacto']);
        $this->assertSame('CAJA-NUEVA', $r['locales']['text_node']);
    }

    public function test_ubicacion_y_resumen_solo_con_dato(): void
    {
        $r = $this->r();
        $this->assertSame(['lat' => 19.5, 'lng' => -99.1], $r['punto']);
        $this->assertSame(['lat' => null, 'lng' => null], $r['sin_punto']);
        $this->assertSame(['3 de 8', '2', '3 (2 activos)'], $r['resumen']);
        $this->assertNull($r['sin_resumen']);
    }

    public function test_site_y_cajas_usan_los_mismos_componentes(): void
    {
        $base = dirname(__DIR__, 2) . '/' . self::BASE . 'configuration/';
        foreach (['ServiceBoxConfiguration.vue', 'JunctionBoxConfiguration.vue'] as $archivo) {
            $this->assertStringContainsString('<caja-informacion-form :object="object" :has-edit="hasEdit" @cerrar="dialog = false" />', file_get_contents($base . $archivo));
        }
        foreach (['SiteInformacion.vue', 'CajaInformacionForm.vue'] as $archivo) {
            $codigo = file_get_contents($base . $archivo);
            // #3228: las cajas usan su propia apariencia (desplegables); el site conserva la compartida.
            $apariencia = $archivo === 'CajaInformacionForm.vue' ? '<apariencia-caja' : '<apariencia-mapa';
            foreach ([$apariencia, '<barra-guardar', '<mapa-punto', '../formulario/formulario.css'] as $pieza) {
                $this->assertStringContainsString($pieza, $codigo, "{$archivo}: falta {$pieza}");
            }
        }
    }
}
