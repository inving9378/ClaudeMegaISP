<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\AmiFalso;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;
use Tests\Feature\CobranzaBlaster\Apoyo\VozFalsa;

/**
 * 12-dic (decisión de Irving, auditoría #7): si la orden de marcar se escribió y la respuesta de la
 * central no llegó, la llamada pudo salir. Antes la fila volvía a «pendiente» sin su uniqueid y la pasada
 * siguiente le marcaba otra vez al cliente. Solo vuelve a la fila si la orden seguro no llegó.
 * Nada llega a Asterisk: el AMI es de mentira o un socket local.
 */
class OriginateSinRespuestaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
    }

    /** @return array{0: int, 1: int[]} campaña y sus llamadas pendientes */
    private function campanaConLlamadas(int $cuantas): array
    {
        $campana = $this->campana();
        $ids = [];
        for ($i = 1; $i <= $cuantas; $i++) {
            $tel = sprintf('00000002%02d', $i);
            $ids[] = $this->llamada($campana, $this->cliente($tel), $tel);
        }

        return [$campana, $ids];
    }

    private function fila(int $id): object
    {
        return DB::table('cobranza_llamadas')->where('id', $id)->first(['estado', 'intentos', 'ami_uniqueid']);
    }

    public function test_sin_respuesta_y_sin_conexion_se_queda_marcando_y_no_se_vuelve_a_marcar(): void
    {
        [$campana, $ids] = $this->campanaConLlamadas(2);
        $ami = new AmiFalso();
        $ami->alMarcar = function (int $id, string $uid, AmiFalso $a) {
            $a->conectado = false;   // la orden se escribió y la conexión se cayó antes de la respuesta

            return ['success' => false, 'enviada' => true, 'respondio' => false, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];
        };

        (new BlastCampanaJob($campana))->handle($ami, new VozFalsa());

        $this->assertSame([$ids[0]], $ami->marcadas, 'sin conexión, las demás esperan');
        $f = $this->fila($ids[0]);
        $this->assertSame('marcando', $f->estado, 'pudo salir: espera a saber qué pasó');
        $this->assertSame(1, (int) $f->intentos);
        $this->assertSame($ami->ordenes[0]['channelId'], $f->ami_uniqueid, 'con su uniqueid: el listener y el CDR la encuentran');
        $originate = DB::table('cobranza_llamada_eventos')->where('llamada_id', $ids[0])->where('evento', 'Originate')->value('payload');
        $this->assertNull(json_decode($originate, true)['success'], 'ni «salió» ni «falló»');

        // La pasada siguiente no le vuelve a marcar.
        $otra = new AmiFalso();
        (new BlastCampanaJob($campana))->handle($otra, new VozFalsa());
        $this->assertSame([$ids[1]], $otra->marcadas);
    }

    public function test_sin_respuesta_con_la_conexion_viva_sigue_con_las_demas(): void
    {
        [$campana, $ids] = $this->campanaConLlamadas(2);
        $ami = new AmiFalso();
        $ami->alMarcar = fn (int $id, string $uid) => $id === $ids[0]
            ? ['success' => false, 'enviada' => true, 'respondio' => false, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid]
            : ['success' => true, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];

        (new BlastCampanaJob($campana))->handle($ami, new VozFalsa());

        $this->assertSame($ids, $ami->marcadas);
        $this->assertSame(['marcando', 'marcando'], $this->estados($ids));
        $this->assertNull(DB::table('cobranza_llamadas')->where('id', $ids[0])->value('proximo_intento_at'), 'no se reprograma');
    }

    public function test_si_la_orden_no_llego_vuelve_a_la_fila_sin_gastar_intento(): void
    {
        [$campana, $ids] = $this->campanaConLlamadas(2);
        $ami = new AmiFalso();
        $ami->alMarcar = function (int $id, string $uid, AmiFalso $a) {
            $a->conectado = false;   // la conexión se cayó antes de escribir la orden

            return ['success' => false, 'enviada' => false, 'respondio' => false, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];
        };

        (new BlastCampanaJob($campana))->handle($ami, new VozFalsa());

        $f = $this->fila($ids[0]);
        $this->assertSame(['pendiente', 0, null], [$f->estado, (int) $f->intentos, $f->ami_uniqueid]);
        $this->assertSame([$ids[0]], $ami->marcadas);
    }

    /**
     * 14-dic: el Sandbox, igual que el marcador. Sin respuesta de la central la llamada de prueba pudo salir: se
     * queda «marcando» con su uniqueid (la resuelve el CDR o la central). Antes quedaba «fallida» aunque sonara.
     */
    public function test_en_el_sandbox_sin_respuesta_se_queda_marcando_y_si_dijo_que_no_es_fallida(): void
    {
        $campana = $this->campana();
        $prueba = fn (string $tel) => $this->llamada($campana, null, $tel, ['prueba' => 1]);
        $probar = function (array $ids, \Closure $alMarcar) use ($campana) {
            $ami = new AmiFalso();
            $ami->alMarcar = $alMarcar;
            (new ProbarCampanaJob($campana, $ids))->handle($ami, new VozFalsa());

            return $ami;
        };

        $sinRespuesta = $prueba('0000000301');
        $probar([$sinRespuesta], fn (int $id, string $uid) => ['success' => false, 'enviada' => true, 'respondio' => false, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid]);
        $f = $this->fila($sinRespuesta);
        $this->assertSame('marcando', $f->estado);
        $this->assertNotNull($f->ami_uniqueid, 'con su uniqueid: el CDR o la central la resuelven');
        $evento = json_decode((string) DB::table('cobranza_llamada_eventos')->where('llamada_id', $sinRespuesta)->value('payload'), true);
        $this->assertNull($evento['success']);
        $this->assertTrue($evento['sin_respuesta']);

        $conError = $prueba('0000000302');
        $probar([$conError], fn () => throw new \RuntimeException('se cayó a media orden'));
        $this->assertSame('marcando', $this->fila($conError)->estado, 'no se sabe si salió');

        $noLlego = $prueba('0000000303');
        $probar([$noLlego], fn (int $id, string $uid) => ['success' => false, 'enviada' => false, 'respondio' => false, 'uniqueid' => $uid]);
        $this->assertSame('fallida', $this->fila($noLlego)->estado, 'la orden no llegó: no salió');

        $dijoQueNo = $prueba('0000000304');
        $probar([$dijoQueNo], fn (int $id, string $uid) => ['success' => false, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid]);
        $this->assertSame('fallida', $this->fila($dijoQueNo)->estado, 'la central dijo que no');

        $salio = $prueba('0000000305');
        $probar([$salio], fn (int $id, string $uid) => ['success' => true, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba-9', 'uniqueid' => $uid]);
        $this->assertSame('marcando', $this->fila($salio)->estado);
        $this->assertSame('PJSIP/prueba-9', DB::table('cobranza_llamadas')->where('id', $salio)->value('ami_channel'));

        // La lista del Sandbox (revisión del 14-dic): el aviso rojo solo si la central dijo que no. Antes lo ponía
        // también a la que se quedó sin respuesta, y no se quitaba aunque después terminara «Contestó».
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('cobranza_llamadas')->where('id', $sinRespuesta)->update(['estado' => 'contestada']);
        $errores = collect($this->actingAs($this->usuario(['cobranza.manage']))->getJson('/cobranza/sandbox/llamadas?cuantas=100')
            ->assertOk()->json('llamadas'))->pluck('error', 'id');
        $this->assertNull($errores[$sinRespuesta], 'sin respuesta y luego contestó: sin aviso');
        $this->assertNull($errores[$conError]);
        $this->assertNull($errores[$salio]);
        $this->assertNotNull($errores[$noLlego]);
        $this->assertNotNull($errores[$dijoQueNo]);
    }

    public function test_una_respuesta_de_error_es_un_intento_fallido(): void
    {
        [$campana, $ids] = $this->campanaConLlamadas(1);
        $ami = new AmiFalso();
        $ami->alMarcar = fn (int $id, string $uid) => ['success' => false, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];

        (new BlastCampanaJob($campana))->handle($ami, new VozFalsa());

        $f = $this->fila($ids[0]);
        $this->assertSame(['pendiente', 1], [$f->estado, (int) $f->intentos], 'la central dijo que no: se reintenta más tarde');
        $this->assertNotNull(DB::table('cobranza_llamadas')->where('id', $ids[0])->value('proximo_intento_at'));
    }

    public function test_un_error_al_marcar_con_la_conexion_viva_se_queda_marcando(): void
    {
        // 12-dic: algo falló al marcar sin saber si la orden se escribió (la conexión sigue viva). Antes se tomaba
        // como intento fallido: volvía a la fila y, si la llamada sí salió, al cliente se le marcaba otra vez.
        [$campana, $ids] = $this->campanaConLlamadas(2);
        $ami = new AmiFalso();
        $ami->alMarcar = function (int $id, string $uid) use ($ids) {
            if ($id === $ids[0]) {
                throw new \RuntimeException('no se pudo escribir la bitácora');
            }

            return ['success' => true, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];
        };

        (new BlastCampanaJob($campana))->handle($ami, new VozFalsa());

        $this->assertSame($ids, $ami->marcadas, 'con la conexión viva sigue con las demás');
        $f = $this->fila($ids[0]);
        $this->assertSame('marcando', $f->estado, 'pudo salir: espera a saber qué pasó');
        $this->assertSame(1, (int) $f->intentos);
        $this->assertSame($ami->ordenes[0]['channelId'], $f->ami_uniqueid);
        $this->assertNull(DB::table('cobranza_llamadas')->where('id', $ids[0])->value('proximo_intento_at'), 'no se reprograma');
        $originate = json_decode(DB::table('cobranza_llamada_eventos')->where('llamada_id', $ids[0])->where('evento', 'Originate')->value('payload'), true);
        $this->assertNull($originate['success'], 'ni «salió» ni «falló»');
    }

    // ── Lo que dice el servicio del AMI ─────────────────────────────────────────

    /** @return array{0: AmiConnectionService, 1: resource} servicio con un socket local y el otro extremo («Asterisk») */
    private function amiConSocket(): array
    {
        [$nuestro, $asterisk] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($nuestro, 1);
        $ami = (new \ReflectionClass(AmiConnectionService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(AmiConnectionService::class, 'socket'))->setValue($ami, $nuestro);

        return [$ami, $asterisk];
    }

    public function test_el_servicio_dice_si_la_orden_se_escribio_y_si_respondieron(): void
    {
        // Se escribió y la central no contestó a tiempo (5 s): pudo salir.
        [$ami, $asterisk] = $this->amiConSocket();
        $r = $ami->originate('0000000301', 'cobranza/prueba', 301, 'Cliente de prueba', 'cob-301-1');
        $this->assertSame([false, true, false], [$r['success'], $r['enviada'], $r['respondio']]);
        $this->assertStringContainsString('ChannelId: cob-301-1', fread($asterisk, 4096));

        // Respondió que sí.
        [$ami, $asterisk] = $this->amiConSocket();
        $actionId = 'blaster-302-' . time();
        fwrite($asterisk, "Response: Success\r\nActionID: {$actionId}\r\nMessage: Originate successfully queued\r\n\r\n");
        $r = $ami->originate('0000000302', 'cobranza/prueba', 302, 'Cliente de prueba', 'cob-302-1');
        if ($r['actionid'] === $actionId) {   // (si cambió el segundo a media prueba, el ActionID no coincide)
            $this->assertSame([true, true, true], [$r['success'], $r['enviada'], $r['respondio']]);
        }

        // Sin conexión no se escribe nada: seguro no salió.
        $sin = (new \ReflectionClass(AmiConnectionService::class))->newInstanceWithoutConstructor();
        $r = $sin->originate('0000000303', 'cobranza/prueba', 303, 'Cliente de prueba', 'cob-303-1');
        $this->assertSame([false, false, false], [$r['success'], $r['enviada'], $r['respondio']]);

        // La central cerró del todo: la orden no se puede escribir.
        [$ami, $asterisk] = $this->amiConSocket();
        fclose($asterisk);
        $r = $ami->originate('0000000304', 'cobranza/prueba', 304, 'Cliente de prueba', 'cob-304-1');
        $this->assertFalse($r['enviada']);
        $this->assertFalse($ami->isConnected(), 'la conexión rota se cierra: nada se pega a una orden cortada');
    }

    public function test_un_error_despues_de_escribir_la_orden_no_borra_que_se_escribio(): void
    {
        // 12-dic: la bitácora falla después de escribir la orden. Antes el error salía del servicio y se perdía
        // que la orden ya estaba en la central.
        Log::shouldReceive('warning')->andThrow(new \RuntimeException('no se pudo escribir la bitácora'));
        [$ami, $asterisk] = $this->amiConSocket();
        fwrite($asterisk, "Response: Error\r\nActionID: blaster-305-" . time() . "\r\nMessage: Originate failed\r\n\r\n");

        $r = $ami->originate('0000000305', 'cobranza/prueba', 305, 'Cliente de prueba', 'cob-305-1');

        $this->assertFalse($r['success']);
        $this->assertTrue($r['enviada'], 'la orden sí se escribió');
        $this->assertSame('no se pudo escribir la bitácora', $r['error']);
        $this->assertSame('cob-305-1', $r['uniqueid']);
        $this->assertStringContainsString('ChannelId: cob-305-1', fread($asterisk, 4096));
    }

    public function test_un_error_antes_de_escribir_la_orden_dice_que_no_se_escribio(): void
    {
        // Sin identificador de llamada no se marca; aquí además falla la bitácora. Nada se escribió: seguro no salió.
        $this->linea(['callerid_nombre' => '"<>"', 'callerid_numero' => null]);
        Log::shouldReceive('error')->andThrow(new \RuntimeException('no se pudo escribir la bitácora'));
        [$ami, $asterisk] = $this->amiConSocket();

        $r = $ami->originate('0000000306', 'cobranza/prueba', 306, 'Cliente de prueba', 'cob-306-1');

        $this->assertSame([false, false, false], [$r['success'], $r['enviada'], $r['respondio']]);
        stream_set_blocking($asterisk, false);
        $this->assertSame('', (string) fread($asterisk, 4096), 'a la central no le llegó nada');
    }
}
