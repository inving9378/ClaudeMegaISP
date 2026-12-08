<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas as E;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Dashboard de Campañas/Blaster por campaña (4-dic): de la bitácora de cada llamada a los intentos
 * y sus cuentas. Sin BD. Los casos raros son los que hay en la bitácora real de dev.
 */
class EstadisticasCampanasTest extends TestCase
{
    private int $id = 0;

    private function ev(int $llamada, string $evento, string $hora, ?string $uid = null, $exito = null): array
    {
        return ['id' => ++$this->id, 'llamada_id' => $llamada, 'evento' => $evento,
            'ocurrido_at' => "2026-11-25 {$hora}", 'uniqueid' => $uid, 'exito' => $exito];
    }

    private function llamadas(array $extra = []): array
    {
        $base = fn (int $id, int $campana, int $cliente) => ['campana_id' => $campana, 'client_id' => $cliente,
            'cliente' => "Cliente {$cliente}", 'telefono' => '55000000' . str_pad((string) $cliente, 2, '0', STR_PAD_LEFT),
            'estado' => 'no_contesto', 'ami_uniqueid' => null];

        return array_replace_recursive([
            1 => $base(1, 10, 1), 2 => $base(2, 10, 2), 3 => $base(3, 20, 3), 4 => $base(4, 20, 4),
        ], $extra);
    }

    public function test_cada_marcado_es_un_intento_con_su_resultado(): void
    {
        $intentos = collect(E::armarIntentos([
            // Llamada 1: no contestó y al reintento contestó (OriginateResponse y Newstate: una sola contestada) y marcó 1.
            $this->ev(1, 'Originate', '10:00:00', 'cob-1-100', 'true'),
            $this->ev(1, 'NOANSWER', '10:00:31', 'cob-1-100'),
            $this->ev(1, 'Originate', '13:00:00', 'cob-1-200', 'true'),
            $this->ev(1, 'ANSWER', '13:00:08', 'cob-1-200'),
            $this->ev(1, 'ANSWER', '13:00:08', 'cob-1-200'),
            $this->ev(1, 'DTMF', '13:00:20', 'cob-1-200'),
            // Llamada 2: ocupado que llegó ANTES que la fila del Originate (mismo segundo, id menor).
            $this->ev(2, 'BUSY', '10:00:01', 'cob-2-100'),
            $this->ev(2, 'Originate', '10:00:01', 'cob-2-100', 'true'),
            // Llamada 3: el Originate no salió (sin CallerID) → fallida; luego uno que resolvió el CDR sin Uniqueid.
            $this->ev(3, 'Originate', '10:00:02', 'cob-3-100', 'false'),
            $this->ev(3, 'Originate', '13:00:02', 'cob-3-200', 'true'),
            $this->ev(3, 'NOANSWER', '13:20:00', null),
            // Llamada 4: FAILED y NOANSWER del mismo intento (código viejo) → sin contestar.
            $this->ev(4, 'Originate', '10:00:03', 'cob-4-100', 'true'),
            $this->ev(4, 'FAILED', '10:00:04', 'cob-4-100'),
            $this->ev(4, 'NOANSWER', '10:00:34', 'cob-4-100'),
        ], $this->llamadas()))->keyBy('id');

        $this->assertCount(6, $intentos, 'seis marcados, no doce eventos');
        $this->assertSame('no_contesto', $intentos['cob-1-100']['resultado']);
        $this->assertSame('contestada', $intentos['cob-1-200']['resultado']);
        $this->assertSame(2, $intentos['cob-1-200']['numero'], 'segundo intento');
        $this->assertTrue($intentos['cob-1-200']['marco_1']);
        $this->assertFalse($intentos['cob-1-100']['marco_1']);
        $this->assertSame('ocupado', $intentos['cob-2-100']['resultado'], 'el resultado que llegó antes que el Originate cuenta');
        $this->assertSame('fallida', $intentos['cob-3-100']['resultado']);
        $this->assertSame('no_contesto', $intentos['cob-3-200']['resultado'], 'el del CDR es del último intento');
        $this->assertSame('no_contesto', $intentos['cob-4-100']['resultado']);
        $this->assertSame(10, $intentos['cob-1-200']['campana_id']);
        $this->assertSame('Cliente 1', $intentos['cob-1-200']['cliente']);
        $this->assertSame('2026-11-25 13:00:00', $intentos['cob-1-200']['inicio']);
    }

    public function test_la_que_se_esta_marcando_va_en_curso_y_sin_noticia_sin_dato(): void
    {
        $intentos = collect(E::armarIntentos([
            $this->ev(1, 'Originate', '10:00:00', 'cob-1-100', 'true'),
            $this->ev(2, 'Originate', '10:00:00', 'cob-2-100', 'true'),
            // Un resultado sin su Originate (bitácora de antes del 25-nov): no inventa un intento.
            $this->ev(3, 'NOANSWER', '10:00:00', null),
        ], $this->llamadas([1 => ['estado' => 'marcando', 'ami_uniqueid' => 'cob-1-100']])))->keyBy('id');

        $this->assertCount(2, $intentos);
        $this->assertSame('en_curso', $intentos['cob-1-100']['resultado']);
        $this->assertSame('sin_dato', $intentos['cob-2-100']['resultado']);
    }

    public function test_resumen_de_los_intentos(): void
    {
        $i = fn (array $c) => $c + ['id' => 'x', 'llamada_id' => 1, 'campana_id' => 10, 'client_id' => 1, 'cliente' => null,
            'telefono' => null, 'inicio' => '2026-11-25 10:00:00', 'numero' => 1, 'resultado' => 'no_contesto',
            'marco_1' => false, 'segundos' => null, 'grabacion' => null];

        $r = E::resumen(collect([
            $i(['resultado' => 'contestada', 'segundos' => 30, 'grabacion' => 'g1', 'marco_1' => true]),
            $i(['resultado' => 'contestada', 'client_id' => 2, 'segundos' => 10]),
            $i(['resultado' => 'contestada', 'client_id' => 2]),            // sin CDR: no entra al promedio
            $i(['resultado' => 'no_contesto', 'client_id' => 3]),
            $i(['resultado' => 'ocupado', 'client_id' => 3]),
            $i(['resultado' => 'fallida', 'client_id' => 4]),
            $i(['resultado' => 'en_curso', 'client_id' => 5]),
        ]));

        $this->assertSame(7, $r['realizadas']);
        $this->assertSame(3, $r['contestadas']);
        $this->assertSame(1, $r['no_contesto']);
        $this->assertSame(1, $r['ocupado']);
        $this->assertSame(1, $r['fallida']);
        $this->assertSame(1, $r['en_curso']);
        $this->assertSame(50, $r['contestadas_pct'], '3 de 6 terminadas; la que sigue marcando no cuenta');
        $this->assertSame(5, $r['clientes_llamados']);
        $this->assertSame(2, $r['clientes_contestaron']);
        $this->assertSame(40, $r['clientes_pct']);
        $this->assertSame(1, $r['marcaron_1']);
        $this->assertSame(40, $r['segundos_total']);
        $this->assertSame(20, $r['duracion_prom']);
        $this->assertSame(1, $r['con_grabacion']);

        $vacio = E::resumen(collect());
        $this->assertSame(0, $vacio['realizadas']);
        $this->assertNull($vacio['contestadas_pct']);
        $this->assertNull($vacio['duracion_prom']);
    }

    public function test_por_campana_por_dia_y_por_hora(): void
    {
        $i = fn (array $c) => $c + ['id' => 'x', 'llamada_id' => 1, 'client_id' => 1, 'cliente' => null, 'telefono' => null,
            'numero' => 1, 'marco_1' => false, 'segundos' => null, 'grabacion' => null];
        $intentos = collect([
            $i(['campana_id' => 10, 'inicio' => '2026-11-24 10:15:00', 'resultado' => 'contestada']),
            $i(['campana_id' => 10, 'inicio' => '2026-11-24 10:45:00', 'resultado' => 'no_contesto']),
            $i(['campana_id' => 20, 'inicio' => '2026-11-26 18:05:00', 'resultado' => 'contestada']),
        ]);

        $filas = E::porCampana($intentos, [
            ['id' => 20, 'nombre' => 'B'], ['id' => 10, 'nombre' => 'A'], ['id' => 30, 'nombre' => 'Activa sin llamadas'],
        ], [10 => ['contestada' => 1, 'pendiente' => 2, 'marcando' => 1, 'pagada' => 1], 30 => ['pendiente' => 4]]);

        $this->assertSame([20, 10, 30], array_column($filas, 'id'), 'en el orden dado');
        $this->assertSame(2, $filas[1]['rango']['realizadas']);
        $this->assertSame(50, $filas[1]['rango']['contestadas_pct']);
        $this->assertSame(5, $filas[1]['hoy']['clientes']);
        $this->assertSame(3, $filas[1]['hoy']['por_marcar']);
        $this->assertSame(1, $filas[1]['hoy']['pagaron']);
        $this->assertSame(40, $filas[1]['hoy']['avance_pct']);
        $this->assertSame(0, $filas[2]['rango']['realizadas']);
        $this->assertSame(0, $filas[2]['hoy']['avance_pct']);

        $dias = E::porDia($intentos, Carbon::parse('2026-11-24'), Carbon::parse('2026-11-26')->endOfDay());
        $this->assertSame(['2026-11-24', '2026-11-25', '2026-11-26'], array_column($dias, 'fecha'));
        $this->assertSame([10 => 2], $dias[0]['realizadas']);
        $this->assertSame([10 => 1], $dias[0]['contestadas']);
        $this->assertSame([], $dias[1]['realizadas'], 'día sin llamadas, en cero');
        $this->assertSame([20 => 1], $dias[2]['contestadas']);

        $horas = E::porHora($intentos);
        $this->assertCount(24, $horas);
        $this->assertSame(2, $horas[10]['realizadas']);
        $this->assertSame(50, $horas[10]['contestadas_pct']);
        $this->assertSame(100, $horas[18]['contestadas_pct']);
        $this->assertNull($horas[3]['contestadas_pct']);
    }

    public function test_buscar_por_cliente_o_telefono(): void
    {
        $i = fn (array $c) => $c + ['client_id' => 1, 'cliente' => null, 'telefono' => null];
        $intentos = collect([
            $i(['cliente' => 'Ana Ruiz', 'telefono' => '5512345678', 'client_id' => 77]),
            $i(['cliente' => 'Luis Gómez', 'telefono' => '5587654321']),
        ]);

        $this->assertCount(1, E::buscar($intentos, 'ruiz'));
        $this->assertCount(1, E::buscar($intentos, '55 8765'));
        $this->assertCount(1, E::buscar($intentos, '77'), 'número de cliente');
        $this->assertCount(2, E::buscar($intentos, '  '));
    }

    public function test_color_de_una_campana_nueva(): void
    {
        $this->assertSame(1, CobranzaCampana::colorMenosUsado([]));
        $this->assertSame(3, CobranzaCampana::colorMenosUsado([1, 2]));
        $this->assertSame(2, CobranzaCampana::colorMenosUsado([1, 1, 3, 4, 5, 6, 7, 8]), 'el que falta');
        $this->assertSame(2, CobranzaCampana::colorMenosUsado([1, 1, 2, 3, 3, 4, 5, 6, 7, 8]), 'el menos usado; empate → el primero');
        $this->assertSame(1, CobranzaCampana::colorMenosUsado([null, 0, 9, '']), 'basura no cuenta');
    }
}
