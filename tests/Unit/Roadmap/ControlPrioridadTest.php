<?php

namespace Tests\Unit\Roadmap;

use App\Modules\Addons\Roadmap\Services\Control\CalculadoraPrioridad;
use App\Modules\Addons\Roadmap\Services\Control\ConfiguracionPrioridad;
use App\Modules\Addons\Roadmap\Services\Control\PlanInicial;
use App\Modules\Addons\Roadmap\Services\Control\SiguienteAccion;
use PHPUnit\Framework\TestCase;

/** #2206 — motor de prioridades y «siguiente mejor acción»: cálculo puro, sin base ni framework. */
class ControlPrioridadTest extends TestCase
{
    private function config(array $extra = []): array
    {
        return array_replace(ConfiguracionPrioridad::inicial(), ['version' => 1], $extra);
    }

    private function calcular(array $declarado = [], ?string $criticidad = null, ?int $desbloquea = null): array
    {
        return (new CalculadoraPrioridad())->calcular($this->config(), $criticidad, $desbloquea, $declarado);
    }

    private function factores(array $niveles): array
    {
        return array_map(fn ($n) => ['nivel' => $n, 'justificacion' => 'Revisado'], $niveles);
    }

    private function componente(int $id, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'nombre' => "C{$id}", 'clasificacion' => 'confirmado', 'nivel' => 'P2', 'puntaje' => 50.0,
            'desbloquea' => null, 'orden_etapa' => null, 'congelada' => false, 'escalado' => false,
            'items_abiertos' => [], 'evaluado' => false, 'certificado' => false,
        ];
    }

    private function arista(int $de, int $a, array $extra = []): array
    {
        return $extra + [
            'de' => $de, 'a' => $a, 'exigencia' => 'obligatoria', 'estado' => 'confirmada', 'situacion' => 'pendiente',
        ];
    }

    public function test_los_pesos_iniciales_suman_100(): void
    {
        $this->assertSame(
            [25, 20, 20, 20, 10, 5],
            array_values(ConfiguracionPrioridad::inicial()['pesos'])
        );
    }

    public function test_la_explicacion_reproduce_el_puntaje(): void
    {
        $r = $this->calcular(['factores' => $this->factores([
            'impacto_economico' => 'alto', 'seguridad_cumplimiento' => 'medio',
            'impacto_clientes' => 'critico', 'urgencia' => 'ninguno',
        ])], 'critica', 2);

        // 25 + 15 + 10 + 8 + 10 + 0
        $this->assertSame(68.0, $r['puntaje']);
        $this->assertSame($r['puntaje'], round(array_sum(array_column($r['factores'], 'aporte')), 2));
        foreach ($r['factores'] as $f) {
            $this->assertSame(round($f['peso'] * $f['valor'], 2), $f['aporte'], $f['clave']);
            $this->assertStringContainsString("= {$f['aporte']}", implode("\n", $r['explicacion']));
        }
        $this->assertSame(['P1', 'puntaje', false, []], [$r['nivel'], $r['origen_nivel'], $r['provisional'], $r['sin_dato']]);
    }

    public function test_un_factor_sin_dato_se_declara_y_no_se_inventa(): void
    {
        $r = $this->calcular(['factores' => $this->factores(['impacto_economico' => 'critico'])]);

        $this->assertSame(20.0, $r['puntaje']);
        $this->assertSame(100.0, $r['puntaje_maximo']);
        $this->assertCount(5, $r['sin_dato']);
        $this->assertTrue($r['provisional']);
        $sinDato = array_filter($r['factores'], fn ($f) => $f['estado'] === 'sin_dato');
        foreach ($sinDato as $f) {
            $this->assertNull($f['valor']);
            $this->assertNull($f['aporte']);
        }
        $this->assertStringContainsString('sin dato', implode("\n", $r['explicacion']));
    }

    public function test_sin_ningun_dato_es_sin_informacion_y_no_cero(): void
    {
        $r = $this->calcular([], 'sin_informacion', null);

        $this->assertNull($r['puntaje']);
        $this->assertNull($r['nivel']);
        $this->assertSame('sin_informacion', $r['estado']);

        // Cero conocido sí es un dato.
        $cero = $this->calcular([], null, 0);
        $this->assertSame([0.0, 'P4'], [$cero['puntaje'], $cero['nivel']]);
    }

    public function test_el_escalamiento_gana_al_promedio_y_al_ajuste(): void
    {
        $bajo = ['factores' => $this->factores(['urgencia' => 'bajo'])];

        $r = $this->calcular($bajo + ['escalamientos' => ['seguridad' => 'Acceso sin permiso']]);
        $this->assertSame(['P0', 'escalamiento', 'P4'], [$r['nivel'], $r['origen_nivel'], $r['nivel_por_puntaje']]);

        $sinPuntaje = $this->calcular(['escalamientos' => ['facturacion' => 'Cobro doble']]);
        $this->assertSame(['P1', null], [$sinPuntaje['nivel'], $sinPuntaje['puntaje']]);

        $ajustado = $this->calcular($bajo + [
            'escalamientos' => ['perdida_datos' => 'Sin respaldo'], 'ajuste_nivel' => 'P3', 'motivo' => 'Puede esperar',
        ]);
        $this->assertSame('P0', $ajustado['nivel']);
        $this->assertFalse($ajustado['ajuste']['aplicado']);
    }

    public function test_el_ajuste_reemplaza_al_puntaje_y_el_esfuerzo_no_cuenta(): void
    {
        $base = ['factores' => $this->factores(['urgencia' => 'critico'])];
        $r = $this->calcular($base + ['ajuste_nivel' => 'P1', 'motivo' => 'Compromiso con fecha']);

        $this->assertSame(['P1', 'ajuste', true], [$r['nivel'], $r['origen_nivel'], $r['ajuste']['aplicado']]);
        $this->assertSame($this->calcular($base + ['esfuerzo' => 'xl'])['puntaje'], $this->calcular($base)['puntaje']);
    }

    public function test_la_persona_manda_sobre_la_criticidad_del_inventario(): void
    {
        $del = $this->calcular([], 'alta')['factores'][0];
        $de = $this->calcular(['factores' => $this->factores(['criticidad_operativa' => 'bajo'])], 'alta')['factores'][0];

        $this->assertSame(['inventario', 0.75], [$del['fuente'], $del['valor']]);
        $this->assertSame(['persona', 0.25], [$de['fuente'], $de['valor']]);
    }

    public function test_desbloqueos_distingue_cero_de_desconocido(): void
    {
        $d = (new SiguienteAccion())->desbloqueos([
            $this->arista(1, 2), $this->arista(2, 3),
            $this->arista(4, 5, ['situacion' => 'sin_informacion']),
            $this->arista(6, 7, ['estado' => 'por_confirmar']),
        ]);

        $this->assertSame(2, $d[3]);      // 2 y, detrás, 1
        $this->assertSame(0, $d[1]);
        $this->assertNull($d[5]);         // no se sabe si está resuelta
        $this->assertArrayNotHasKey(7, $d); // sin confirmar no dice nada
    }

    public function test_si_nadie_tiene_prioridad_propone_calificar(): void
    {
        $s = (new SiguienteAccion())->elegir([$this->componente(1, ['nivel' => null, 'puntaje' => null])], []);

        $this->assertSame('calificar_prioridad', $s['accion']);
        $this->assertSame('descubrir_inventario', (new SiguienteAccion())->elegir([], [])['accion']);
    }

    public function test_lo_bloqueado_manda_a_la_raiz_de_la_cadena(): void
    {
        $s = (new SiguienteAccion())->elegir(
            [$this->componente(1, ['nivel' => 'P0']), $this->componente(2, ['nivel' => null]), $this->componente(3, ['nivel' => 'P4'])],
            [$this->arista(1, 2), $this->arista(2, 3)]
        );

        $this->assertSame(['destrabar', 3, 1], [$s['accion'], $s['componente']['id'], $s['para']['id']]);
    }

    public function test_un_ciclo_pide_revision_sin_colgarse(): void
    {
        $s = (new SiguienteAccion())->elegir(
            [$this->componente(1), $this->componente(2)], [$this->arista(1, 2), $this->arista(2, 1)]
        );

        $this->assertSame('revisar_bloqueo', $s['accion']);
    }

    public function test_congelada_se_omite_salvo_escalamiento_y_las_alternativas_siguen_el_orden(): void
    {
        $servicio = new SiguienteAccion();
        $congelado = $this->componente(1, ['nivel' => 'P0', 'congelada' => true]);
        $otro = $this->componente(2, ['items_abiertos' => [10], 'nivel' => 'P1']);
        $ultimo = $this->componente(3, ['nivel' => 'P3', 'evaluado' => true]);

        $s = $servicio->elegir([$ultimo, $congelado, $otro], []);
        $this->assertSame(['avanzar_items', 2], [$s['accion'], $s['componente']['id']]);
        $this->assertSame(['completar_certificacion'], array_column($s['alternativas'], 'accion'));

        $s = $servicio->elegir([array_replace($congelado, ['escalado' => true]), $otro], []);
        $this->assertSame(['evaluar', 1], [$s['accion'], $s['componente']['id']]);
    }

    public function test_cada_componente_sugerido_va_a_una_sola_area(): void
    {
        $todos = array_merge(...array_values(array_map(fn ($e) => $e['componentes'], PlanInicial::ETAPAS)));

        $this->assertCount(12, PlanInicial::ETAPAS);
        $this->assertSame(count($todos), count(array_unique($todos)));
        $this->assertSame('facturacion-cobranza', PlanInicial::sugerida('ext:facturacion'));
        $this->assertNull(PlanInicial::sugerida('addon-inversiones'));
    }
}
