<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas as E;
use PHPUnit\Framework\TestCase;

/**
 * Página de cada campaña y Dashboard (6-dic, pedido de Irving): cuánto tiempo y saldo consumió
 * cada llamada, y los clientes que contestaron y los que no. Sin BD; datos inventados.
 */
class CostoYClientesCampanasTest extends TestCase
{
    private const TARIFA = ['minuto' => 0.30, 'cobro_segundos' => 60];

    private function intento(array $x): array
    {
        $i = $x + [
            'id' => 'cob-' . ($x['llamada_id'] ?? 1) . '-' . ($x['numero'] ?? 1), 'llamada_id' => 1, 'campana_id' => 7,
            'client_id' => 101, 'cliente' => 'Cliente Inventado', 'telefono' => '5500000101', 'saldo' => null,
            'inicio' => '2026-12-05 10:00:00', 'numero' => 1, 'resultado' => 'no_contesto', 'marco_1' => false,
            'segundos' => null, 'grabacion' => null,
        ];
        $i['costo'] ??= E::costoDelIntento($i, self::TARIFA);

        return $i;
    }

    public function test_el_costo_redondea_al_paso_de_cobro_del_proveedor(): void
    {
        $this->assertNull(E::costo(65, null), 'sin tarifa no se calcula');
        $this->assertNull(E::costo(null, 0.30), 'sin saber cuánto duró no se calcula');
        $this->assertSame(0.0, E::costo(0, 0.30), 'sin hablar no cuesta');

        $this->assertSame(0.6, E::costo(65, 0.30, 60), '1:05 por minuto completo son 2 minutos');
        $this->assertSame(0.3, E::costo(60, 0.30, 60), 'un minuto justo es uno');
        $this->assertSame(0.3, E::costo(1, 0.30, 60), 'un segundo cobra el primer minuto');
        $this->assertSame(0.325, E::costo(65, 0.30, 1), 'por segundo: 65 segundos');
        $this->assertSame(0.33, E::costo(65, 0.30, 6), 'cada 6 segundos: 66 segundos');
        $this->assertSame(0.45, E::costo(65, 0.30, 30), 'cada 30 segundos: 90 segundos');
    }

    public function test_cuanto_cuesta_cada_intento_segun_como_termino(): void
    {
        $this->assertSame(0.6, E::costoDelIntento(['resultado' => 'contestada', 'segundos' => 65], self::TARIFA));
        $this->assertNull(E::costoDelIntento(['resultado' => 'contestada', 'segundos' => null], self::TARIFA), 'contestada sin CDR');
        foreach (['no_contesto', 'ocupado', 'fallida'] as $r) {
            $this->assertSame(0.0, E::costoDelIntento(['resultado' => $r, 'segundos' => null], self::TARIFA), $r);
        }
        $this->assertNull(E::costoDelIntento(['resultado' => 'en_curso', 'segundos' => null], self::TARIFA));
        $this->assertNull(E::costoDelIntento(['resultado' => 'sin_dato', 'segundos' => null], self::TARIFA));
        $this->assertNull(E::costoDelIntento(['resultado' => 'contestada', 'segundos' => 65], ['minuto' => null, 'cobro_segundos' => 60]));
    }

    public function test_el_resumen_suma_el_saldo_consumido(): void
    {
        $intentos = collect([
            $this->intento(['resultado' => 'contestada', 'segundos' => 65]),                        // 0.60
            $this->intento(['resultado' => 'contestada', 'segundos' => 30, 'client_id' => 102]),   // 0.30
            $this->intento(['resultado' => 'contestada', 'segundos' => null, 'client_id' => 103]), // sin CDR
            $this->intento(['resultado' => 'no_contesto', 'client_id' => 104]),                     // 0
        ]);
        $r = E::resumen($intentos);

        $this->assertSame(0.9, $r['costo_total']);
        $this->assertSame(0.45, $r['costo_prom'], 'promedio de las contestadas que tienen costo');
        $this->assertSame(1, $r['contestadas_sin_costo']);

        // Sin tarifa: no hay costo, ni en cero.
        $sin = collect([$this->intento(['resultado' => 'contestada', 'segundos' => 65, 'costo' => null])])
            ->map(fn ($i) => ['costo' => null] + $i);
        $this->assertNull(E::resumen($sin)['costo_total']);
        $this->assertNull(E::resumen($sin)['costo_prom']);
        $this->assertNull(E::resumen(collect())['costo_total']);
    }

    public function test_si_una_contestada_no_tiene_duracion_el_costo_del_cliente_no_se_sabe(): void
    {
        $c = E::porCliente(collect([
            $this->intento(['numero' => 1, 'resultado' => 'no_contesto']),                                         // $0
            $this->intento(['numero' => 2, 'inicio' => '2026-12-05 11:00:00', 'resultado' => 'contestada', 'segundos' => null]), // sin CDR
        ]))->first();

        $this->assertTrue($c['contesto']);
        $this->assertNull($c['costo'], 'no es $0: falta la duración de la contestada');
        $this->assertNull($c['segundos']);
    }

    public function test_un_renglon_por_cliente_y_campana_con_si_contesto(): void
    {
        $intentos = collect([
            // Cliente 101: no contestó, luego sí (2 intentos).
            $this->intento(['numero' => 1, 'inicio' => '2026-12-05 10:00:00', 'resultado' => 'no_contesto']),
            $this->intento(['numero' => 2, 'inicio' => '2026-12-05 11:00:00', 'resultado' => 'contestada', 'segundos' => 65, 'marco_1' => true, 'saldo' => 450.0]),
            // Cliente 102: dos intentos, ninguno contestado; el último fue ocupado.
            $this->intento(['llamada_id' => 2, 'client_id' => 102, 'telefono' => '5500000102', 'numero' => 1, 'inicio' => '2026-12-05 10:05:00', 'resultado' => 'no_contesto']),
            $this->intento(['llamada_id' => 2, 'client_id' => 102, 'telefono' => '5500000102', 'numero' => 2, 'inicio' => '2026-12-05 12:00:00', 'resultado' => 'ocupado']),
            // El mismo cliente 101 en otra campaña: es otro renglón.
            $this->intento(['llamada_id' => 3, 'campana_id' => 8, 'inicio' => '2026-12-05 09:00:00', 'resultado' => 'fallida']),
            // Sin cliente (solo teléfono).
            $this->intento(['llamada_id' => 4, 'client_id' => null, 'cliente' => null, 'telefono' => '5500000199', 'inicio' => '2026-12-05 08:00:00', 'resultado' => 'contestada', 'segundos' => 10]),
        ]);

        $clientes = E::porCliente($intentos)->keyBy('id');
        $this->assertCount(4, $clientes);
        $this->assertSame(['7-102', '7-101', '8-101', '7-t5500000199'], $clientes->keys()->all(), 'lo más reciente primero');

        $a = $clientes['7-101'];
        $this->assertTrue($a['contesto']);
        $this->assertSame('contestada', $a['resultado']);
        $this->assertSame(2, $a['intentos']);
        $this->assertSame(1, $a['contestadas']);
        $this->assertTrue($a['marco_1']);
        $this->assertSame(65, $a['segundos']);
        $this->assertSame(0.6, $a['costo'], '0.60 de la contestada + 0 de la que no');
        $this->assertSame('2026-12-05 11:00:00', $a['ultimo']);
        $this->assertSame(450.0, $a['saldo']);

        $b = $clientes['7-102'];
        $this->assertFalse($b['contesto']);
        $this->assertSame('ocupado', $b['resultado'], 'cómo terminó la última');
        $this->assertNull($b['segundos']);
        $this->assertSame(0.0, $b['costo']);

        $this->assertSame('fallida', $clientes['8-101']['resultado']);
        $this->assertSame(0.0, $clientes['8-101']['costo'], 'la que falló no cuesta');
        $this->assertTrue($clientes['7-t5500000199']['contesto']);
        $this->assertNull($clientes['7-t5500000199']['client_id']);
    }
}
