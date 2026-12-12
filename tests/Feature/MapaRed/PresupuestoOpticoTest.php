<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Optica\PresupuestoOptico;
use PHPUnit\Framework\TestCase;

/** #1706 (S10) — presupuesto óptico: núcleo puro, datos ficticios (sin BD). */
class PresupuestoOpticoTest extends TestCase
{
    private function nodo(string $id, string $tipo, ?string $padre, array $extra = []): array
    {
        return array_merge(['id' => $id, 'tipo' => $tipo, 'padre' => $padre, 'caja_id' => null, 'relacion' => null, 'nivel' => null, 'distancia' => null, 'puerto_id' => null, 'cable_id' => null], $extra);
    }

    /** OLT → organizador → troncal 2 km → empalme sin caja → caja 77 (splitter 1:8 → cascada 1:4 → cliente). */
    private function cadena(): array
    {
        return [
            $this->nodo('n1', 'olt_pon', null),
            $this->nodo('n2', 'organizador', 'n1', ['puerto_id' => 501]),
            $this->nodo('n3', 'tramo', 'n2', ['cable_id' => 9, 'distancia' => ['tramo' => 2000.0]]),
            $this->nodo('n4', 'empalme', 'n3'),
            $this->nodo('n5', 'splitter', 'n4', ['caja_id' => 77, 'relacion' => '1:8']),
            $this->nodo('n6', 'splitter', 'n5', ['caja_id' => 77, 'relacion' => '1:4']),
            $this->nodo('n7', 'puerto_cliente', 'n6', ['caja_id' => 77]),
        ];
    }

    public function test_cadena_completa_con_cascada(): void
    {
        $r = (new PresupuestoOptico())->calcular($this->cadena());
        // 5.0 − latiguillo .30 − frontal-trasera .30 − fusión .10 − troncal 2 km×.25=.50 − empalme .10 − 10.5 − 7.2 − drop .6
        $this->assertSame(5.0, $r['potencia_inicial_dbm']);
        $this->assertEqualsWithDelta(0.30 + 0.30 + 0.10 + 0.50 + 0.10 + 10.5 + 7.2 + 0.6, $r['perdida_total_db'], 0.0001);
        $this->assertEqualsWithDelta(5.0 - 19.6, $r['potencia_final_dbm'], 0.0001);
        $this->assertTrue($r['exacta']);
        $conceptos = array_column($r['pasos'], 'concepto');
        $this->assertSame(['pon', 'latiguillo_olt', 'frontal_trasera', 'fusion_pigtail', 'troncal', 'empalme_intermedio', 'splitter', 'splitter', 'drop'], $conceptos);
        // entra a la caja 77 al terminar su primer nodo (el splitter 1:8)
        $this->assertEqualsWithDelta(5.0 - 0.3 - 0.3 - 0.1 - 0.5 - 0.1 - 10.5, PresupuestoOptico::esperadaEnCaja($r, 77), 0.0001);
        $this->assertNull(PresupuestoOptico::esperadaEnCaja($r, 1));
    }

    public function test_jumper_hibrido_suma_su_perdida_solo_si_se_indica(): void
    {
        $p = new PresupuestoOptico();
        $base = $p->calcular($this->cadena());
        $con = $p->calcular($this->cadena(), ['pon' => ['jumper_hibrido' => true]]);
        $this->assertEqualsWithDelta($base['perdida_total_db'] + 0.30, $con['perdida_total_db'], 0.0001);
        $this->assertContains('jumper_hibrido', array_column($con['pasos'], 'concepto'));
        $this->assertNotContains('jumper_hibrido', array_column($base['pasos'], 'concepto'));
    }

    public function test_aviso_apc_upc_solo_si_la_union_es_directa(): void
    {
        $L = \App\Modules\Addons\MapaRed\Support\Latiguillos::class;
        $this->assertNotNull($L::avisoPulido('SC/APC', 'SC/UPC'));
        $this->assertNull($L::avisoPulido('LC/UPC', 'SC/APC'));   // jumper híbrido: normal
        $this->assertNull($L::avisoPulido('SC/APC', 'SC/APC'));
        $this->assertTrue($L::requiereJumperHibrido('LC/UPC', 'SC/APC'));
        $this->assertFalse($L::requiereJumperHibrido('SC/UPC', 'SC/APC'));
    }

    public function test_excepcion_de_puerto_gana_a_la_del_organizador(): void
    {
        $p = new PresupuestoOptico();
        $org = ['organizador' => ['frontal_trasera_db' => 0.5, 'fusion_pigtail_db' => 0.2]];
        $r = $p->calcular($this->cadena(), ['organizadores' => [501 => $org]]);
        $this->assertSame(0.5, $r['pasos'][2]['perdida_db']);
        $this->assertSame('capturado', $r['pasos'][2]['origen']);

        $org['puerto'] = ['frontal_trasera_db' => 0.9, 'motivo' => 'conector sucio'];
        $r = $p->calcular($this->cadena(), ['organizadores' => [501 => $org]]);
        $this->assertSame(0.9, $r['pasos'][2]['perdida_db']);       // el puerto gana en frontal-trasera
        $this->assertSame('conector sucio', $r['pasos'][2]['detalle']['motivo']);
        $this->assertSame(0.2, $r['pasos'][3]['perdida_db']);       // y la fusión sigue la del organizador
        $r = $p->calcular($this->cadena());
        $this->assertSame('catalogo', $r['pasos'][2]['origen']);
    }

    public function test_longitud_manual_gana_a_la_automatica(): void
    {
        $p = new PresupuestoOptico();
        $auto = $p->calcular($this->cadena())['pasos'][4];
        $this->assertSame(0.5, $auto['perdida_db']);
        $this->assertSame('automatico', $auto['origen']);
        $man = $p->calcular($this->cadena(), ['troncales' => [9 => ['longitud_manual_m' => 3000, 'atenuacion_db_km' => 0.4]]])['pasos'][4];
        $this->assertSame(1.2, $man['perdida_db']);                 // 3 km × 0.4
        $this->assertSame('capturado', $man['origen']);
        $this->assertSame('capturado', $man['detalle']['longitud_origen']);
        $this->assertSame(3000.0, $man['detalle']['longitud_m']);
    }

    /** #2787 — la fibra extra de las raquetas se suma a la longitud automática; sin raquetas no cambia nada. */
    public function test_reserva_de_raquetas_suma_a_la_longitud_automatica(): void
    {
        $p = new PresupuestoOptico();
        $base = $p->calcular($this->cadena())['pasos'][4];
        $this->assertArrayNotHasKey('reserva_raquetas_m', $base['detalle']);
        $con = $p->calcular($this->cadena(), ['troncales' => [9 => ['reserva_m' => 500.0]]])['pasos'][4];
        $this->assertSame(2500.0, $con['detalle']['longitud_m']);
        $this->assertSame(500.0, $con['detalle']['reserva_raquetas_m']);
        $this->assertSame(0.625, $con['perdida_db']);
        $man = $p->calcular($this->cadena(), ['troncales' => [9 => ['reserva_m' => 500.0, 'longitud_manual_m' => 3000]]])['pasos'][4];
        $this->assertSame(3000.0, $man['detalle']['longitud_m']); // la medida a mano ya incluye la reserva
    }

    public function test_tramo_sin_longitud_no_se_inventa(): void
    {
        $c = $this->cadena();
        $c[2]['distancia'] = ['tramo' => null];
        $r = (new PresupuestoOptico())->calcular($c);
        $this->assertFalse($r['exacta']);
        $this->assertSame('sin_dato', $r['pasos'][4]['origen']);
    }

    public function test_pon_capturado_u_olt_frente_al_catalogo(): void
    {
        $p = new PresupuestoOptico();
        $this->assertSame('catalogo', $p->calcular($this->cadena())['pasos'][0]['origen']);
        $r = $p->calcular($this->cadena(), ['pon' => ['dbm' => 3.5, 'origen' => 'capturado']]);
        $this->assertSame(3.5, $r['potencia_inicial_dbm']);
        $this->assertSame('capturado', $r['pasos'][0]['origen']);
        $r = $p->calcular($this->cadena(), ['pon' => ['dbm' => 4.2, 'origen' => 'olt']]);
        $this->assertSame('olt', $r['pasos'][0]['origen']);
        $this->assertSame(4.2, $r['pasos'][0]['detalle']['potencia_salida_dbm']);
    }

    public function test_semaforo_en_los_bordes(): void
    {
        $p = new PresupuestoOptico();
        $casos = [[-20.0, -21.0, 'verde'], [-19.0, -20.0, 'verde'], [-18.99, -20.0, 'ambar'], [-18.0, -20.0, 'ambar'], [-17.99, -20.0, 'rojo'],
            [-21.0, -20.0, 'verde'], [-21.01, -20.0, 'ambar'], [-22.0, -20.0, 'ambar'], [-22.01, -20.0, 'rojo'], [-20.0, -20.0, 'verde']];
        foreach ($casos as [$decl, $esp, $esperado]) {
            $this->assertSame($esperado, $p->desviacion($decl, $esp)['semaforo'], "declarada {$decl} esperada {$esp}");
        }
        $this->assertSame(['desviacion_db' => null, 'semaforo' => null], $p->desviacion(null, -20.0));
        $this->assertSame(1.0, $p->desviacion(-19.0, -20.0)['desviacion_db']);
    }
}
