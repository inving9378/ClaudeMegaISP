<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\MotivoLlamada;
use App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada;
use App\Modules\Core\Voice\HistorialSip;
use PHPUnit\Framework\TestCase;

/** 21-dic: el Sandbox dice por qué falló una llamada, no solo «Falló». */
class MotivoLlamadaTest extends TestCase
{
    private static function sale(string $linea, string $mas = ''): array
    {
        return ['sale' => true, 'linea' => $linea, 'texto' => "{$linea}\nCSeq: 1 INVITE\n{$mas}"];
    }

    private static function llega(string $linea, string $mas = '', string $cseq = '1 INVITE'): array
    {
        return ['sale' => false, 'linea' => $linea, 'texto' => "{$linea}\nCSeq: {$cseq}\n{$mas}"];
    }

    private const INVITE = 'INVITE sip:0000000000@x SIP/2.0';
    private const CON_CLAVE = "Authorization: Digest username=\"u\"\n";

    public function test_de_la_conversacion_con_el_proveedor(): void
    {
        $reto = [self::sale(self::INVITE), self::llega('SIP/2.0 401 Unauthorized'), self::sale(self::INVITE, self::CON_CLAVE)];

        $m = MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 100 Trying'), self::llega('SIP/2.0 500 Service Unavailable')]);
        $this->assertStringContainsString('«500 Service Unavailable»', $m);
        $this->assertStringContainsString('error de su servidor', $m);

        // El 401 del principio es la petición normal de contraseña; el del final, que no la aceptó.
        $this->assertStringContainsString('rechazó el usuario y la contraseña', MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 401 Unauthorized')]));
        $this->assertStringContainsString('la línea no los mandó', MotivoLlamada::deSip([self::sale(self::INVITE), self::llega('SIP/2.0 401 Unauthorized')]));

        // El motivo que da el proveedor, si lo da.
        $this->assertStringContainsString('«Sin ruta»', MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 503 Service Unavailable', "Reason: Q.850;cause=34;text=\"Sin ruta\"\n")]));
        $this->assertStringContainsString('«IP no autorizada»', MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 403 Forbidden', "Warning: 399 proxy \"IP no autorizada\"\n")]));

        $this->assertStringContainsString('está ocupado', MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 486 Busy Here')]));
        $this->assertStringContainsString('no contestó', MotivoLlamada::deSip([self::sale(self::INVITE), self::sale(self::INVITE)]));
        $this->assertStringContainsString('no la hizo sonar', MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 100 Trying')]));
        $this->assertStringContainsString('no la hizo sonar', MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 100 Trying'), self::llega('SIP/2.0 487 Request Terminated')]), 'la cortó la central, cansada de esperar');
        // Contestó al primer intento y nada al segundo, ya con la contraseña.
        $this->assertStringContainsString('El proveedor no contestó', MotivoLlamada::deSip([self::sale(self::INVITE), self::llega('SIP/2.0 100 Trying'), self::llega('SIP/2.0 401 Unauthorized'), self::sale(self::INVITE, self::CON_CLAVE)]));
    }

    public function test_no_explica_lo_que_no_fue_un_fallo(): void
    {
        $reto = [self::sale(self::INVITE), self::llega('SIP/2.0 401 Unauthorized'), self::sale(self::INVITE, self::CON_CLAVE)];

        $this->assertNull(MotivoLlamada::deSip([]));
        $this->assertNull(MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 180 Ringing')]), 'timbró y nadie contestó');
        $this->assertNull(MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 200 OK')]), 'contestó');
        $this->assertNull(MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 183 Session Progress'), self::llega('SIP/2.0 487 Request Terminated')]), 'timbró y la cortó la central');
        // La respuesta a otra cosa (un BYE) no es la de la llamada.
        $this->assertNull(MotivoLlamada::deSip([...$reto, self::llega('SIP/2.0 200 OK'), self::llega('SIP/2.0 481 Call Does Not Exist', '', '3 BYE')]));
    }

    public function test_de_lo_que_dejo_asterisk_al_colgar(): void
    {
        $ev = fn (string $e, array $p) => ['evento' => $e, 'payload' => $p];

        $this->assertStringContainsString('500', MotivoLlamada::deEventos([$ev('FAILED', ['Reason' => '8', 'Uniqueid' => 'cob-1-2']), $ev('HANGUP', ['Cause' => '38', 'Cause-txt' => 'Network out of order', 'TechCause' => '500'])]));
        // Un Asterisk que no da el código SIP: la causa de telefonía.
        $this->assertStringContainsString('«Call Rejected» (causa 21)', MotivoLlamada::deEventos([$ev('HANGUP', ['Cause' => '21', 'Cause-txt' => 'Call Rejected'])]));
        $this->assertNull(MotivoLlamada::deEventos([$ev('HANGUP', ['Cause' => '16', 'Cause-txt' => 'Normal Clearing'])]));
        $this->assertStringContainsString('está ocupado', MotivoLlamada::deEventos([$ev('HANGUP', ['Cause' => '17', 'Cause-txt' => 'User busy', 'TechCause' => '486'])]));
        // Lo que manda Asterisk 22.11 cuando el proveedor nunca contestó: el 480 es suyo, no del proveedor.
        $this->assertNull(MotivoLlamada::deEventos([$ev('NOANSWER', ['Reason' => '3']), $ev('HANGUP', ['Cause' => '19', 'Cause-txt' => 'User alerting, no answer', 'TechCause' => '480'])]));
        // Solo se sabe el número: no se le pone un nombre que el proveedor quizá no dijo.
        $this->assertStringContainsString('«500»', MotivoLlamada::deEventos([$ev('HANGUP', ['Cause' => '38', 'TechCause' => '500'])]));
        // El 503 también lo pone Asterisk si no encuentra el servidor (comprobado con un nombre que no existe).
        $this->assertStringNotContainsString('error de su servidor', MotivoLlamada::deEventos([$ev('HANGUP', ['Cause' => '34', 'TechCause' => '503'])]));
        // Resuelta por el CDR (el listener no la vio): no se sabe, no se inventa.
        $this->assertNull(MotivoLlamada::deEventos([$ev('FAILED', ['motivo' => 'se tomó del CDR']), $ev('HANGUP', ['motivo' => 'colgó'])]));
        // Falló y todavía no llega el aviso de que colgó: no se adivina.
        $this->assertNull(MotivoLlamada::deEventos([$ev('FAILED', ['Reason' => '0', 'Uniqueid' => 'cob-1-2'])]));
    }

    /** Con el formato real de `pjsip show history` de Asterisk 22 (dev, 21-dic). */
    public function test_lee_el_historial_de_asterisk(): void
    {
        $lista = "No.   Timestamp  (Dir) Address                  SIP Message\r\n===== ========== ===== ===== =====\r\n"
            . "00012 1797708332 * ==> 192.0.2.10:5060          INVITE sip:0000000000@x:5060 SIP/2.0\r\n"
            . "53243 1797708335 * <== 192.0.2.10:5060          SIP/2.0 401 Unauthorized\r\n";
        $this->assertSame([
            12    => ['hora' => 1797708332, 'sale' => true, 'con' => '192.0.2.10:5060', 'linea' => 'INVITE sip:0000000000@x:5060 SIP/2.0'],
            53243 => ['hora' => 1797708335, 'sale' => false, 'con' => '192.0.2.10:5060', 'linea' => 'SIP/2.0 401 Unauthorized'],
        ], HistorialSip::leerLista($lista));

        $uno = "<--- History Entry 7 Received from 192.0.2.10:5060 at 1797708335 --->\r\nSIP/2.0 500 Service Unavailable\r\nCSeq: 2 INVITE\r\n";
        $this->assertSame([7 => ['hora' => 1797708335, 'sale' => false, 'con' => '192.0.2.10:5060', 'linea' => 'SIP/2.0 500 Service Unavailable']], HistorialSip::leerLista($uno));
        $this->assertSame([], HistorialSip::leerLista('No such command'));
    }

    public function test_tapa_la_clave_y_los_telefonos_de_otros(): void
    {
        $con = HistorialSip::sinClave("Authorization: Digest username=\"u\", nonce=\"n\", response=\"0123abcd\", algorithm=MD5\nVia: x");
        $this->assertStringNotContainsString('0123abcd', $con);
        $this->assertStringContainsString('username="u"', $con);
        $this->assertStringNotContainsString('0123abcd', HistorialSip::sinClave('Proxy-Authorization: Digest response="0123abcd"'));

        $t = RegistroLlamada::tapar("de '0000000001' a sip:5200000000099@x y +520000000001 en cob-12-1797708332 desde 192.0.2.10:5060", '0000000001');
        $this->assertStringContainsString("'0000000001'", $t, 'el de la prueba se queda');
        $this->assertStringContainsString('+520000000001', $t);
        $this->assertStringNotContainsString('5200000000099', $t);
        $this->assertStringContainsString('······0099@x', $t);
        $this->assertStringContainsString('cob-12-1797708332', $t);
        $this->assertStringContainsString('192.0.2.10:5060', $t);
        $this->assertSame('llamó ······0099. Fin y x-······0099', RegistroLlamada::tapar('llamó 0000000099. Fin y x-0000000099', '0000000001'));
    }
}
