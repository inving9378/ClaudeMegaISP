<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * 12-dic (decisión de Irving): el respaldo «buzón de voz» era VoiceMail(default,u), pero la central no
 * tiene buzones: la llamada se colgaba sin decir nada mientras la pantalla decía «va al buzón de voz».
 * Ahora se le pide dejar su mensaje, suena el tono y se le escucha hasta 120 s; el mensaje queda en la
 * grabación de la llamada y el tablero la marca «Dejó mensaje». Sin BD ni Asterisk.
 */
class RespaldoDejarMensajeTest extends TestCase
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

    private function contexto(array $miembros, bool $cola = false): string
    {
        $g = new GrupoTimbrado(['nombre' => 'Atención', 'estrategia' => 'ringall', 'es_cola' => $cola, 'ring_time' => 20, 'destino_fallback' => 'buzon']);
        $g->id = 7;
        $g->setRelation('extensiones', collect(array_map(fn ($n) => new Extension(['numero' => $n]), $miembros)));
        if ($cola) {
            // La cola lee la configuración de la asistente (BD): aquí solo su respaldo, con su etiqueta.
            $m = new \ReflectionMethod(DialplanGeneratorService::class, 'lineasRespaldo');
            $m->setAccessible(true);

            return "exten = s,1,NoOp(cola)\n" . implode("\n", $m->invoke(new DialplanGeneratorService(), $g, false, 'fallback'));
        }
        $m = new \ReflectionMethod(DialplanGeneratorService::class, 'buildGrupoContext');
        $m->setAccessible(true);

        return $m->invoke(new DialplanGeneratorService(), $g);
    }

    /** Las líneas de la extensión s, sin «same = n(…),». */
    private function pasos(string $plan): array
    {
        [, $s] = explode('exten = s,1,', $plan, 2);
        $s = explode("\nexten = ", $s)[0];

        return array_values(array_filter(array_map(
            fn ($l) => preg_replace('/^\s*same = n(\([a-z_]+\))?,/', '', trim($l)),
            array_slice(explode("\n", $s), 1)
        )));
    }

    public function test_pide_el_mensaje_lo_escucha_y_cuelga_sin_buzon(): void
    {
        foreach (['con miembros' => [['1001', '1002'], false], 'sin miembros' => [[], false], 'cola' => [['1001'], true]] as $caso => [$miembros, $cola]) {
            $plan = $this->contexto($miembros, $cola);
            $this->assertStringNotContainsString('VoiceMail(', $plan, "{$caso}: la central no tiene buzones");

            $pasos = $this->pasos($plan);
            $aviso = array_search('Playback(vm-intro)', $pasos, true);
            $this->assertNotFalse($aviso, "{$caso}: «Deje su mensaje después del tono…»");
            $this->assertSame([
                'Playback(vm-intro)',
                'Playback(beep)',
                // Revisión 4: «Dejó mensaje» solo si empieza a hablar; quien cuelga al oír el aviso no la lleva.
                'WaitForNoise(300,1,8)',
                'GotoIf($["${WAITSTATUS}" = "TIMEOUT"]?sin_mensaje)',
                'Set(CDR(userfield)=mensaje)',
                'WaitForSilence(8000,1,120)',
                'Hangup()',
            ], array_slice($pasos, $aviso), $caso);
            $this->assertStringContainsString('same = n(sin_mensaje),Hangup()', $plan, "{$caso}: la etiqueta existe");
        }
    }

    public function test_el_mensaje_siempre_queda_grabado(): void
    {
        // Sin miembros el grupo no arranca la grabación: la arranca el respaldo (con su guarda, sin repetir).
        $pasos = $this->pasos($this->contexto([]));
        $graba = array_key_first(array_filter($pasos, fn ($p) => str_starts_with($p, 'ExecIf($["${GRABANDO}" = ""]?MixMonitor(${GRABACIONES_DIR}/${UNIQUEID}.wav))')));
        $this->assertNotNull($graba);
        $this->assertLessThan(array_search('Playback(vm-intro)', $pasos, true), $graba);

        // Con miembros ya se grababa antes de timbrar: no se arranca otra (GRABANDO).
        $plan = $this->contexto(['1001']);
        $this->assertSame(2, substr_count($plan, 'MixMonitor('), 'la del grupo y la del respaldo, las dos con la guarda');
        $this->assertSame(2, substr_count($plan, '?MixMonitor('));
    }

    public function test_dura_como_mucho_dos_minutos(): void
    {
        $this->assertSame(120, DialplanGeneratorService::MENSAJE_MAX_SEGUNDOS);
        $this->assertGreaterThanOrEqual(5000, DialplanGeneratorService::MENSAJE_SILENCIO_MS, 'una pausa corta no corta el mensaje');
        $this->assertSame('mensaje', DialplanGeneratorService::MARCA_MENSAJE);
    }

    /** VoIP → Llamadas: la fila con la marca del respaldo dice «Dejó mensaje». */
    public function test_el_tablero_marca_las_llamadas_con_mensaje(): void
    {
        $fila = fn (array $mas = []) => $mas + [
            'id' => 1, 'uniqueid' => '1700000000.1', 'linkedid' => '1700000000.1', 'src' => '5500000001', 'dst' => 's',
            'dcontext' => 'grupo-7', 'channel' => 'PJSIP/trunk_2-00000001', 'dstchannel' => '', 'lastapp' => 'WaitForSilence',
            'disposition' => 'ANSWERED', 'duration' => 40, 'billsec' => 35, 'grabacion' => '1700000000.1.wav',
            'userfield' => 'inbound', 'start' => '2026-12-12 10:00:00', 'answer' => '2026-12-12 10:00:05', 'end' => '2026-12-12 10:00:40',
        ];

        $con = HistorialLlamadasService::normalizar([$fila(), $fila(['id' => 2, 'userfield' => 'mensaje'])]);
        $this->assertTrue($con['mensaje']);
        $this->assertSame('entrante', $con['direccion']);
        $this->assertSame('1700000000.1', $con['grabacion'], 'el mensaje se escucha en la grabación de la llamada');

        $sin = HistorialLlamadasService::normalizar([$fila()]);
        $this->assertFalse($sin['mensaje']);

        // Filas viejas o de otra central sin la columna: sin marca, sin error.
        $vieja = $fila();
        unset($vieja['userfield']);
        $this->assertFalse(HistorialLlamadasService::normalizar([$vieja])['mensaje']);
    }

    /** Revisión 4 (14-dic): el contexto del grupo recibe una llamada que trae el número marcado (troncal con contexto «grupo-N»). */
    public function test_el_grupo_recibe_la_llamada_que_trae_el_numero_marcado(): void
    {
        foreach (['con miembros' => ['1001'], 'sin miembros' => []] as $caso => $miembros) {
            $plan = $this->contexto($miembros);
            $this->assertStringContainsString("[grupo-7]\nexten = _X.,1,Goto(s,1)\nexten = _+X.,1,Goto(s,1)\n", $plan, $caso);
            $this->assertSame(1, substr_count($plan, 'exten = s,1,'), "{$caso}: todo llega al mismo «s»");
        }
    }
}
