<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * 6-dic: un grupo con respaldo «volver a timbrar» repetía sin pausa cuando nadie timbraba (extensiones
 * desconectadas, grupo sin miembros, cola sin agentes): en una Asterisk 22 fueron 8,564 vueltas en
 * 2 segundos. Ahora una vuelta dura como mínimo PAUSA_REPETIR segundos. Sin BD (la cola, que lee la
 * configuración de la asistente, se probó en la Asterisk aparte).
 */
class GrupoRespaldoRepetirTest extends TestCase
{
    protected function setUp(): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository([
            'requisitos-voip' => ['asterisk' => ['generados_dir' => '/tmp']],
            'voip'            => ['trunk_endpoint_id' => 'servnet'],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    private function contexto(string $respaldo, array $miembros, string $estrategia = 'ringall'): string
    {
        $g = new GrupoTimbrado(['nombre' => 'Atención', 'estrategia' => $estrategia, 'es_cola' => false, 'ring_time' => 20, 'destino_fallback' => $respaldo]);
        $g->id = 7;
        $g->setRelation('extensiones', collect(array_map(fn ($n) => new Extension(['numero' => $n]), $miembros)));
        $m = new \ReflectionMethod(DialplanGeneratorService::class, 'buildGrupoContext');
        $m->setAccessible(true);

        return $m->invoke(new DialplanGeneratorService(), $g);
    }

    /** Las líneas «same = n,…» de la extensión s, sin el prefijo. */
    private function pasos(string $plan): array
    {
        [, $s] = explode('exten = s,1,', $plan, 2);
        $s = explode("\nexten = ", $s)[0];

        return array_values(array_filter(array_map(
            fn ($l) => preg_replace('/^\s*same = n(\([a-z_]+\))?,/', '', trim($l)),
            array_slice(explode("\n", $s), 1)
        )));
    }

    public function test_si_nadie_timbro_espera_antes_de_repetir(): void
    {
        $pausa = DialplanGeneratorService::PAUSA_REPETIR;
        $this->assertGreaterThanOrEqual(3, $pausa);

        foreach (['ringall', 'hunt'] as $estrategia) {
            $pasos = $this->pasos($this->contexto('repetir', ['1001', '1002'], $estrategia));

            $this->assertSame('Set(GRUPO_INICIO=${EPOCH})', $pasos[0], 'la hora de la vuelta, antes de timbrar');
            $repite = array_search('Goto(grupo-7,s,1)', $pasos, true);
            $this->assertSame([
                "GotoIf(\$[\${EPOCH} - \${GRUPO_INICIO} >= {$pausa}]?grupo-7,s,1)",
                'Ringing()',
                "Wait({$pausa})",
                'Goto(grupo-7,s,1)',
            ], array_slice($pasos, $repite - 3, 4), $estrategia);
            $this->assertLessThan(array_search('Ringing()', $pasos), max(array_keys(array_filter($pasos, fn ($p) => str_starts_with($p, 'Dial(')))));
        }
    }

    public function test_sin_miembros_siempre_espera(): void
    {
        $pausa = DialplanGeneratorService::PAUSA_REPETIR;
        $pasos = $this->pasos($this->contexto('repetir', []));
        $this->assertSame(['Ringing()', "Wait({$pausa})", 'Goto(grupo-7,s,1)'], array_slice($pasos, 2, 3));
        $this->assertStringNotContainsString('GRUPO_INICIO', implode("\n", $pasos), 'sin miembros no hay hora de vuelta');
    }

    /**
     * 12-dic (decisión de Irving): «volver a timbrar» repetía para siempre. Ahora como mucho
     * VUELTAS_REPETIR vueltas de más por llamada; luego se le dice que nadie puede atenderle y, si es
     * de Campañas, vuelve a las opciones; si no, se cuelga. Con y sin miembros, y en la cola.
     */
    public function test_vuelve_a_timbrar_como_mucho_tres_veces_y_luego_avisa(): void
    {
        $this->assertSame(3, DialplanGeneratorService::VUELTAS_REPETIR);

        foreach (['con miembros' => ['1001', '1002'], 'sin miembros' => []] as $caso => $miembros) {
            $pasos = $this->pasos($this->contexto('repetir', $miembros));
            $cuenta = array_search('Set(GRUPO_VUELTAS=$[0${GRUPO_VUELTAS} + 1])', $pasos, true);
            $this->assertNotFalse($cuenta, "{$caso}: cuenta las vueltas (vacía = 0)");
            $this->assertSame('GotoIf($[${GRUPO_VUELTAS} > 3]?nadie)', $pasos[$cuenta + 1], $caso);
            $repite = array_search('Goto(grupo-7,s,1)', $pasos, true);
            $this->assertGreaterThan($cuenta + 1, $repite, "{$caso}: se cuenta antes de volver a timbrar");

            // Lo que sigue a la última vuelta: el aviso y, de Campañas, de vuelta a las opciones.
            $this->assertSame([
                'NoOp(Grupo 7: nadie contestó en 3 vueltas más)',
                'Set(AVISO_NADIE=${IF($["${COB_NADIE}" = ""]?vm-nobodyavail:${CUT(COB_NADIE,.,1)})})',
                'Playback(${AVISO_NADIE})',
                'GotoIf($["${COB_MENU}" != ""]?cobranza-blaster,s,menu)',
                'Hangup()',
            ], array_slice($pasos, $repite + 1), $caso);
            $this->assertStringContainsString(' same = n(nadie),NoOp(', $this->contexto('repetir', $miembros), $caso);
        }
    }

    /** La etiqueta a la que vuelve una llamada de Campañas existe en el plan del conmutador. */
    public function test_la_llamada_de_campanas_vuelve_a_una_etiqueta_que_existe(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 7, 'Atención');
        [, $blaster] = explode('[cobranza-blaster]', $plan);
        $s = explode("\nexten = ", explode('exten = s,1,', $blaster, 2)[1])[0];
        $this->assertStringContainsString(' same = n(menu),', $s);
    }

    /** Una vez por vuelta: la cola (con la asistente apagada) también cuenta y avisa. */
    public function test_la_cola_tambien_tiene_tope(): void
    {
        $g = new GrupoTimbrado(['nombre' => 'Cola', 'estrategia' => 'ringall', 'es_cola' => true, 'ring_time' => 20, 'destino_fallback' => 'repetir']);
        $g->id = 7;
        $m = new \ReflectionMethod(DialplanGeneratorService::class, 'lineasRespaldo');
        $m->setAccessible(true);
        $lineas = $m->invoke(new DialplanGeneratorService(), $g, false, 'fallback');

        $this->assertSame(' same = n(fallback),Set(GRUPO_VUELTAS=$[0${GRUPO_VUELTAS} + 1])', $lineas[0], 'la etiqueta de la cola sigue en la primera línea');
        $this->assertContains(' same = n(nadie),NoOp(Grupo 7: nadie contestó en 3 vueltas más)', $lineas);
    }

    public function test_los_otros_respaldos_no_cambian(): void
    {
        // «buzon» (dejar mensaje) tiene su prueba: RespaldoDejarMensajeTest.
        foreach (['colgar' => 'Hangup()'] as $respaldo => $ultima) {
            $pasos = $this->pasos($this->contexto($respaldo, ['1001']));
            $this->assertSame($ultima, end($pasos), $respaldo);
            $plan = $this->contexto($respaldo, ['1001']);
            $this->assertStringNotContainsString('GRUPO_INICIO', $plan, 'solo «volver a timbrar» mide la vuelta');
            $this->assertStringNotContainsString('Wait(', $plan);

            $this->assertSame([$ultima], $this->pasos($this->contexto($respaldo, [])), "{$respaldo} sin miembros");
        }
    }

    /** Ninguna línea del grupo queda sin «same = n»: un error así lo rechaza Asterisk al cargar. */
    public function test_cada_linea_tiene_su_forma(): void
    {
        foreach ([['repetir', ['1001']], ['repetir', []], ['colgar', ['1001']]] as [$respaldo, $miembros]) {
            foreach (explode("\n", $this->contexto($respaldo, $miembros)) as $l) {
                if (trim($l) === '' || str_starts_with($l, ';') || str_starts_with($l, '[')) {
                    continue;
                }
                $this->assertMatchesRegularExpression('/^(exten = [^,]+,1,| same = n(\([a-z_]+\))?,)\S/', $l);
            }
        }
    }
}
