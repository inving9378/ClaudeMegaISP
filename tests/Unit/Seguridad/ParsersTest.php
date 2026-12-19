<?php

namespace Tests\Unit\Seguridad;

use App\Modules\Addons\Seguridad\Services\Fuentes\Parsers;
use PHPUnit\Framework\TestCase;

/**
 * Lectura de logs del panel de Seguridad: Asterisk (messages.log), web (formato «combined») y lo
 * que el agente deja de sshd. Líneas con el formato real; IPs de documentación (RFC 5737/3849).
 */
class ParsersTest extends TestCase
{
    private const AHORA = 1796745600; // 2026-12-08 12:00 UTC aprox.; solo importa el año

    public function test_asterisk_request_fallida_con_usuario_y_motivo(): void
    {
        $l = "[Dec  8 15:19:16] NOTICE[1945] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '\"152024\" <sip:152024@192.0.2.10>' failed for '203.0.113.5:5772' (callid: 775162178) - No matching endpoint found";
        $e = Parsers::asterisk($l, self::AHORA);

        $this->assertNotNull($e);
        $this->assertSame('203.0.113.5', $e['ip']);
        $this->assertSame('voip', $e['servicio']);
        $this->assertTrue($e['fallo']);
        $this->assertSame('152024', $e['usuario']);
        $this->assertSame('REGISTER', $e['tipo']);
        $this->assertSame('cuenta que no existe', $e['motivo']);
        $this->assertSame('775162178', $e['callid']);
        $this->assertSame('2026-12-08 15:19:16', date('Y-m-d H:i:s', $e['t']));
    }

    public function test_asterisk_otros_formatos(): void
    {
        $reg = "[2026-12-08 10:00:01] NOTICE[123] chan_sip.c: Registration from '\"100\" <sip:100@192.0.2.10>' failed for '203.0.113.6:5060' - Wrong password";
        $e = Parsers::asterisk($reg, self::AHORA);
        $this->assertSame('203.0.113.6', $e['ip']);
        $this->assertSame('contraseña incorrecta', $e['motivo']);
        $this->assertSame('100', $e['usuario']);

        $call = "[Dec  8 10:00:02] NOTICE[456][C-00000001] chan_sip.c: Call from '' (UDP:203.0.113.7:5070) to extension '011972595123456' rejected because extension not found in context 'public'.";
        $e = Parsers::asterisk($call, self::AHORA);
        $this->assertSame('203.0.113.7', $e['ip']);
        $this->assertSame('INVITE', $e['tipo']);
        $this->assertSame('011972595123456', $e['usuario']);
        $this->assertStringContainsString('no existe', $e['motivo']);

        $v6 = "[Dec  8 10:00:03] NOTICE[1] res_pjsip/pjsip_distributor.c: Request 'INVITE' from '<sip:anon@x>' failed for '[2001:db8::7]:5060' (callid: abc) - Failed to authenticate";
        $this->assertSame('2001:db8::7', Parsers::asterisk($v6, self::AHORA)['ip']);
    }

    public function test_asterisk_ignora_lineas_que_no_son_ataques(): void
    {
        $this->assertNull(Parsers::asterisk("[Dec  8 15:19:16] WARNING[1950] taskprocessor.c: Taskprocessor 'pjsip/distributor-00000020' queue reached 500 scheduled tasks again.", self::AHORA));
        $this->assertNull(Parsers::asterisk("[Dec  8 15:19:16] VERBOSE[1] pbx.c: Executing [s@x:1] Answer", self::AHORA));
        $this->assertNull(Parsers::asterisk("sin hora: Request 'REGISTER' from 'x' failed for '203.0.113.5:1' (callid: 1) - x", self::AHORA));
    }

    public function test_diciembre_leido_en_enero_es_del_anio_anterior(): void
    {
        $enero = strtotime('2027-01-01 00:10:00');
        $e = Parsers::asterisk("[Dec 31 23:59:00] NOTICE[1] x: Request 'REGISTER' from '<sip:1@x>' failed for '203.0.113.5:1' (callid: 1) - Failed to authenticate", $enero);
        $this->assertSame('2026-12-31', date('Y-m-d', $e['t']));
    }

    public function test_una_peticion_que_deja_dos_lineas_cuenta_una_vez(): void
    {
        $nm = "[Dec  8 15:19:16] NOTICE[1945] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '\"1\" <sip:1@x>' failed for '203.0.113.5:5772' (callid: 42) - No matching endpoint found";
        $fa = "[Dec  8 15:19:16] NOTICE[1945] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '\"1\" <sip:1@x>' failed for '203.0.113.5:5772' (callid: 42) - Failed to authenticate";
        $otra = "[Dec  8 15:19:16] NOTICE[1945] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '\"1\" <sip:1@x>' failed for '203.0.113.9:5772' (callid: 42) - Failed to authenticate";
        $p = [];

        // Sin auth (1 línea) + con auth (2 líneas) = 2 peticiones.
        $this->assertNotNull(Parsers::asteriskPorPeticion($nm, self::AHORA, $p));
        $this->assertNotNull(Parsers::asteriskPorPeticion($nm, self::AHORA, $p));
        $this->assertNull(Parsers::asteriskPorPeticion($fa, self::AHORA, $p));
        // Otra IP con el mismo callid sí cuenta; y una cuenta que existe (solo «Failed») también.
        $this->assertNotNull(Parsers::asteriskPorPeticion($otra, self::AHORA, $p));
        $this->assertNotNull(Parsers::asteriskPorPeticion($fa, self::AHORA, $p));
    }

    public function test_web_escaneos_y_peticiones_normales(): void
    {
        $normal = '198.51.100.20 - - [08/Dec/2026:15:14:01 -0600] "GET /clientes HTTP/1.1" 200 5120 "-" "Mozilla/5.0"';
        $e = Parsers::web($normal);
        $this->assertSame('web', $e['servicio']);
        $this->assertTrue($e['peticion']);
        $this->assertFalse($e['fallo']);
        $this->assertSame(200, $e['estado']);
        $this->assertSame('2026-12-08 21:14:01', gmdate('Y-m-d H:i:s', $e['t']));

        foreach ([
            '"GET /.env HTTP/1.1" 404'                     => 'busca archivos o huecos conocidos',
            '"GET /wp-login.php HTTP/1.1" 404'             => 'busca archivos o huecos conocidos',
            '"GET /cgi-bin/luci/;stok=/locale HTTP/1.1" 404' => 'busca archivos o huecos conocidos',
            '"GET /%2e%2e/%2e%2e/etc/passwd HTTP/1.1" 400' => 'busca archivos o huecos conocidos',
            '"POST /x/cmd.aspx HTTP/1.1" 404'            => 'busca scripts que aquí no existen',
            '"PROPFIND / HTTP/1.1" 405'                    => 'método PROPFIND',
            '"-" 400'                                      => 'conexión sin petición',
            '"\x16\x03\x01\x02\x00\x01" 400'               => 'petición que no es HTTP',
        ] as $req => $motivo) {
            $e = Parsers::web("203.0.113.8 - - [08/Dec/2026:15:14:01 -0600] $req 0 \"-\" \"-\"");
            $this->assertNotNull($e, $req);
            $this->assertTrue($e['fallo'], $req);
            $this->assertSame($motivo, $e['motivo'], $req);
        }

        // Conexión que el navegador abrió por adelantado y no usó (Apache la anota con 408).
        $this->assertFalse(Parsers::web('198.51.100.20 - - [08/Dec/2026:15:14:01 -0600] "-" 408 - "-" "-"')['fallo']);

        // index.php de Laravel no es un escaneo.
        $this->assertFalse(Parsers::web('198.51.100.20 - - [08/Dec/2026:15:14:01 -0600] "GET /index.php/clientes HTTP/1.1" 200 1 "-" "-"')['fallo']);
        $this->assertNull(Parsers::web('esto no es un log'));
    }

    public function test_ssh_sin_contar_doble(): void
    {
        $t = self::AHORA;
        $ev = Parsers::ssh([
            ['t' => $t, 'p' => 10, 'm' => 'Failed password for invalid user admin from 203.0.113.5 port 40000 ssh2'],
            ['t' => $t, 'p' => 10, 'm' => 'Connection closed by invalid user admin 203.0.113.5 port 40000 [preauth]'],
            ['t' => $t, 'p' => 11, 'm' => 'Connection closed by authenticating user root 203.0.113.6 port 40001 [preauth]'],
            ['t' => $t, 'p' => 12, 'm' => 'Failed password for root from 203.0.113.6 port 40002 ssh2'],
            ['t' => $t, 'p' => 13, 'm' => 'Accepted publickey for deploy from 198.51.100.4 port 50000 ssh2: ED25519 SHA256:x'],
            ['t' => $t, 'p' => 14, 'm' => 'Did not receive identification string from 203.0.113.7 port 50001'],
            ['t' => $t, 'p' => 15, 'm' => 'pam_unix(sshd:session): session opened for user deploy'],
        ]);

        $this->assertCount(5, $ev);
        [$a, $b, $c, $d, $e] = $ev;
        $this->assertSame(['203.0.113.5', 'admin', 'usuario que no existe'], [$a['ip'], $a['usuario'], $a['motivo']]);
        $this->assertSame(['203.0.113.6', 'root', 'se fue sin entrar'], [$b['ip'], $b['usuario'], $b['motivo']]);
        $this->assertSame('contraseña incorrecta', $c['motivo']);
        $this->assertTrue($d['exito']);
        $this->assertFalse($d['fallo']);
        $this->assertSame('deploy', $d['usuario']);
        $this->assertSame('escaneo del puerto', $e['motivo']);
    }
}
