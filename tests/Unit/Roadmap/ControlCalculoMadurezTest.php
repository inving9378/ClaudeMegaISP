<?php

namespace Tests\Unit\Roadmap;

use App\Modules\Addons\Roadmap\Services\Control\CalculadoraMadurez;
use App\Modules\Addons\Roadmap\Services\Control\MetodologiaInicial;
use PHPUnit\Framework\TestCase;

/** #2201 — cálculo puro de madurez, sin base de datos. */
class ControlCalculoMadurezTest extends TestCase
{
    private function criterio(string $clave, string $dimension, array $extra = []): array
    {
        return $extra + [
            'clave' => $clave, 'dimension' => $dimension, 'nombre' => $clave, 'peso' => 1, 'tipos' => null,
            'nivel' => null, 'bloqueante' => false, 'produccion' => false, 'comercializacion' => false,
            'terminado' => false, 'huella' => "h-{$clave}",
        ];
    }

    private function metodologia(array $criterios, bool $aprobados = false): array
    {
        return [
            'version'           => 1,
            'niveles_aprobados' => $aprobados,
            'niveles'           => [
                ['nivel' => 'M0', 'nombre' => 'Cero', 'umbral' => null],
                ['nivel' => 'M1', 'nombre' => 'Uno', 'umbral' => null],
                ['nivel' => 'M2', 'nombre' => 'Dos', 'umbral' => 90],
            ],
            'dimensiones'       => [
                ['clave' => 'a', 'nombre' => 'A', 'peso' => 80],
                ['clave' => 'b', 'nombre' => 'B', 'peso' => 20],
            ],
            'criterios'         => $criterios,
        ];
    }

    private function eval(string $clave, string $resultado, array $extra = []): array
    {
        return $extra + ['resultado' => $resultado, 'justificacion' => null, 'huella' => "h-{$clave}"];
    }

    private function calcular(array $m, array $evaluaciones, array $funcionalidades = [], string $tipo = 'modulo'): array
    {
        return (new CalculadoraMadurez())->calcular($m, $tipo, $evaluaciones, $funcionalidades);
    }

    private function base(): array
    {
        return [$this->criterio('a1', 'a'), $this->criterio('a2', 'a'), $this->criterio('b1', 'b')];
    }

    public function test_sin_evaluaciones_es_sin_informacion_y_no_cero(): void
    {
        $m = $this->metodologia([
            $this->criterio('a1', 'a', ['produccion' => true]), $this->criterio('b1', 'b'),
        ], true);

        foreach ([[], ['a1' => $this->eval('a1', 'no_evaluado')]] as $evaluaciones) {
            $r = $this->calcular($m, $evaluaciones);

            foreach (['avance_funcional', 'madurez', 'cobertura', 'confianza'] as $k) {
                $this->assertSame('sin_informacion', $r[$k]['estado'], $k);
                $this->assertNull($r[$k]['porcentaje'], $k);
            }
            $this->assertSame('sin_informacion', $r['preparacion_produccion']['estado']);
            $this->assertNull($r['preparacion_produccion']['porcentaje']);
            $this->assertSame('sin_informacion', $r['nivel']['estado']);
        }
    }

    public function test_un_incumplimiento_evaluado_si_es_cero(): void
    {
        $r = $this->calcular($this->metodologia($this->base()), ['a1' => $this->eval('a1', 'no_cumple')]);

        $this->assertSame('calculado', $r['madurez']['estado']);
        $this->assertSame(0.0, $r['madurez']['porcentaje']);
    }

    public function test_no_evaluado_cuenta_como_no_demostrado_y_las_dimensiones_ponderan(): void
    {
        $r = $this->calcular($this->metodologia($this->base()), [
            'a1' => $this->eval('a1', 'cumple'),
            'b1' => $this->eval('b1', 'parcial'),
        ]);

        // a: 1 de 2 → 80 × 0.5 = 40; b: 0.5 → 20 × 0.5 = 10
        $this->assertSame(50.0, $r['madurez']['porcentaje']);
        $this->assertSame(66.67, $r['cobertura']['porcentaje']);
        $this->assertSame([40.0, 10.0], array_column($r['madurez']['dimensiones'], 'aporte'));
        $this->assertSame('no_evaluado', $r['detalle'][1]['resultado']);
    }

    public function test_no_aplica_sale_del_denominador_solo_con_justificacion(): void
    {
        $m = $this->metodologia($this->base());
        $cumple = $this->eval('a1', 'cumple');

        $sin = $this->calcular($m, ['a1' => $cumple, 'a2' => $this->eval('a2', 'no_aplica', ['justificacion' => '  '])]);
        $this->assertSame(40.0, $sin['madurez']['porcentaje']);
        $this->assertSame('no_evaluado', $sin['detalle'][1]['resultado']);
        $this->assertSame('no_aplica', $sin['detalle'][1]['resultado_guardado']);

        $con = $this->calcular($m, ['a1' => $cumple, 'a2' => $this->eval('a2', 'no_aplica', ['justificacion' => 'No usa datos'])]);
        $this->assertSame(80.0, $con['madurez']['porcentaje']);
        $this->assertSame(1, $con['cobertura']['criterios_no_aplican']);
    }

    public function test_una_dimension_completa_sin_aplicar_no_penaliza_y_una_sin_criterios_si(): void
    {
        $r = $this->calcular($this->metodologia($this->base()), [
            'a1' => $this->eval('a1', 'cumple'),
            'a2' => $this->eval('a2', 'cumple'),
            'b1' => $this->eval('b1', 'no_aplica', ['justificacion' => 'Sin pantalla']),
        ]);
        $this->assertSame(100.0, $r['madurez']['porcentaje']);

        $m = $this->metodologia([$this->criterio('a1', 'a'), $this->criterio('b1', 'b', ['tipos' => ['integracion']])]);
        $r = $this->calcular($m, ['a1' => $this->eval('a1', 'cumple')]);
        $this->assertSame(80.0, $r['madurez']['porcentaje']);
        $this->assertSame('sin_criterios', $r['madurez']['dimensiones'][1]['estado']);
        $this->assertSame(100.0, $this->calcular($m, [
            'a1' => $this->eval('a1', 'cumple'), 'b1' => $this->eval('b1', 'cumple'),
        ], [], 'integracion')['madurez']['porcentaje']);
    }

    public function test_si_el_criterio_cambio_la_evaluacion_anterior_no_demuestra(): void
    {
        $r = $this->calcular($this->metodologia($this->base()), [
            'a1' => $this->eval('a1', 'cumple'),
            'a2' => $this->eval('a2', 'cumple', ['huella' => 'otro-texto']),
        ]);

        $this->assertSame(40.0, $r['madurez']['porcentaje']);
        $this->assertSame('no_evaluado', $r['detalle'][1]['resultado']);
        $this->assertSame('cumple', $r['detalle'][1]['resultado_guardado']);
    }

    public function test_un_bloqueante_incumplido_impide_el_nivel_y_la_preparacion(): void
    {
        $criterios = [
            $this->criterio('a1', 'a', ['nivel' => 'M1', 'produccion' => true, 'peso' => 99]),
            $this->criterio('a2', 'a', ['bloqueante' => true]),
            $this->criterio('b1', 'b', ['nivel' => 'M2']),
        ];
        $r = $this->calcular($this->metodologia($criterios, true), [
            'a1' => $this->eval('a1', 'cumple'),
            'a2' => $this->eval('a2', 'parcial'),
            'b1' => $this->eval('b1', 'cumple'),
        ]);

        $this->assertGreaterThan(99, $r['madurez']['porcentaje']);
        $this->assertSame('M0', $r['nivel']['nivel']);
        $this->assertSame(['a2'], $r['nivel']['siguiente']['bloqueos']);
        $this->assertSame('no_listo', $r['preparacion_produccion']['estado']);
        $this->assertSame(['a2'], $r['bloqueos']);
    }

    public function test_los_niveles_exigen_obligatorios_en_orden_y_umbral(): void
    {
        $m = $this->metodologia([
            $this->criterio('a1', 'a', ['nivel' => 'M1']),
            $this->criterio('b1', 'b', ['nivel' => 'M2']),
        ], true);

        $solo2 = $this->calcular($m, ['b1' => $this->eval('b1', 'cumple')]);
        $this->assertSame('M0', $solo2['nivel']['nivel']);
        $this->assertSame(['a1'], $solo2['nivel']['siguiente']['faltan']);

        $solo1 = $this->calcular($m, ['a1' => $this->eval('a1', 'cumple')]);
        $this->assertSame('M1', $solo1['nivel']['nivel']);
        $this->assertTrue($solo1['nivel']['siguiente']['bajo_umbral']);

        $todo = $this->calcular($m, ['a1' => $this->eval('a1', 'cumple'), 'b1' => $this->eval('b1', 'cumple')]);
        $this->assertSame('M2', $todo['nivel']['nivel']);
    }

    public function test_sin_niveles_aprobados_no_sale_ningun_dato_de_niveles(): void
    {
        $r = $this->calcular(
            $this->metodologia([$this->criterio('a1', 'a', ['nivel' => 'M1'])]),
            ['a1' => $this->eval('a1', 'cumple')]
        );

        $this->assertSame(['estado' => 'pendiente_aprobacion', 'nivel' => null], $r['nivel']);
        $this->assertArrayNotHasKey('nivel', $r['detalle'][0]);
        $this->assertDoesNotMatchRegularExpression('/\bM[0-5]\b/', json_encode($r));
    }

    public function test_preparacion_distingue_listo_pendiente_y_no_listo(): void
    {
        $m = $this->metodologia([
            $this->criterio('a1', 'a', ['produccion' => true, 'comercializacion' => true]),
            $this->criterio('a2', 'a', ['produccion' => true]),
        ]);
        $cumple = $this->eval('a1', 'cumple');

        $r = $this->calcular($m, ['a1' => $cumple]);
        $this->assertSame('pendiente', $r['preparacion_produccion']['estado']);
        $this->assertSame(['a2'], $r['preparacion_produccion']['pendientes']);
        $this->assertSame('listo', $r['preparacion_comercial']['estado']);

        $r = $this->calcular($m, ['a1' => $cumple, 'a2' => $this->eval('a2', 'cumple')]);
        $this->assertSame('listo', $r['preparacion_produccion']['estado']);

        $r = $this->calcular($m, ['a1' => $cumple, 'a2' => $this->eval('a2', 'no_cumple')]);
        $this->assertSame('no_listo', $r['preparacion_produccion']['estado']);
    }

    public function test_el_avance_funcional_cuenta_solo_lo_comprometido(): void
    {
        $f = fn (string $estado, bool $c = true) => ['comprometida' => $c, 'estado' => $estado];
        $m = $this->metodologia($this->base());

        $r = $this->calcular($m, [], [
            $f('entregada'), $f('en_desarrollo'), $f('sin_informacion'), $f('descartada'), $f('entregada', false),
        ]);
        $this->assertSame(33.33, $r['avance_funcional']['porcentaje']);
        $this->assertSame(3, $r['avance_funcional']['comprometidas']);
        // El avance no es madurez.
        $this->assertSame('sin_informacion', $r['madurez']['estado']);

        $this->assertSame(0.0, $this->calcular($m, [], [$f('pendiente')])['avance_funcional']['porcentaje']);
        $this->assertNull($this->calcular($m, [], [$f('sin_informacion')])['avance_funcional']['porcentaje']);
        $this->assertNull($this->calcular($m, [], [$f('entregada', false)])['avance_funcional']['porcentaje']);
    }

    public function test_la_confianza_depende_de_evidencia_vigente(): void
    {
        $m = $this->metodologia($this->base());
        $r = $this->calcular($m, ['a1' => $this->eval('a1', 'cumple')]);
        $this->assertNull($r['confianza']['porcentaje']);

        $r = $this->calcular($m, [
            'a1' => $this->eval('a1', 'cumple', ['evidencia' => 'vigente']),
            'a2' => $this->eval('a2', 'cumple', ['evidencia' => 'historica']),
        ]);
        $this->assertSame(50.0, $r['confianza']['porcentaje']);
    }

    public function test_la_metodologia_inicial_trae_los_pesos_pedidos_y_cubre_cada_dimension(): void
    {
        $d = MetodologiaInicial::definicion();

        $this->assertSame([20, 15, 15, 10, 10, 10, 5, 5, 5, 5], array_column($d['dimensiones'], 'peso'));
        $generales = array_filter($d['criterios'], fn ($c) => $c['tipos_componente'] === null);
        $this->assertSame(
            [],
            array_diff(array_column($d['dimensiones'], 'clave'), array_column($generales, 'dimension'))
        );
        $this->assertSame(['M0', 'M1', 'M2', 'M3', 'M4', 'M5'], array_column($d['niveles'], 'nivel'));
    }
}
