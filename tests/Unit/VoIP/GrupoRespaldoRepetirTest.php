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
            $this->assertSame([
                "GotoIf(\$[\${EPOCH} - \${GRUPO_INICIO} >= {$pausa}]?grupo-7,s,1)",
                'Ringing()',
                "Wait({$pausa})",
                'Goto(grupo-7,s,1)',
            ], array_slice($pasos, -4), $estrategia);
            $this->assertLessThan(array_search('Ringing()', $pasos), max(array_keys(array_filter($pasos, fn ($p) => str_starts_with($p, 'Dial(')))));
        }
    }

    public function test_sin_miembros_siempre_espera(): void
    {
        $pausa = DialplanGeneratorService::PAUSA_REPETIR;
        $this->assertSame(['Ringing()', "Wait({$pausa})", 'Goto(grupo-7,s,1)'], $this->pasos($this->contexto('repetir', [])));
    }

    public function test_los_otros_respaldos_no_cambian(): void
    {
        foreach (['colgar' => 'Hangup()', 'buzon' => 'VoiceMail(default,u)'] as $respaldo => $ultima) {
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
