<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\Sip\CanalSip;
use App\Modules\Addons\CobranzaBlaster\Services\Sip\CanalUdp;
use App\Modules\Addons\CobranzaBlaster\Services\Sip\IntentoLlamada;
use Closure;
use PHPUnit\Framework\TestCase;

/**
 * El intento de llamada de «Probar conexión» de Blaster (14-dic): un INVITE a un número que no
 * existe, con la contraseña si el proveedor la pide, que se corta en cuanto contesta. El
 * proveedor se simula; al final, una prueba por UDP de verdad contra un proveedor falso local.
 */
class IntentoLlamadaTest extends TestCase
{
    private const CUENTA = 'cuenta-prueba';
    private const CLAVE = 'clave-secreta-123';
    private const HOST = 'sip.proveedor.test';

    // ---------------------------------------------------------------- proveedor simulado

    /** Un proveedor que contesta cada mensaje con lo que diga $guion(método, mensaje, n-ésimo INVITE). */
    private static function proveedor(Closure $guion): object
    {
        return new class ($guion) implements CanalSip {
            public array $enviados = [];
            private array $cola = [];
            private int $invites = 0;

            public function __construct(private Closure $guion)
            {
            }

            public function enviar(string $mensaje): bool
            {
                $this->enviados[] = $mensaje;
                $metodo = strtok($mensaje, ' ');
                if ($metodo === 'INVITE') {
                    $this->invites++;
                }
                foreach ((array) ($this->guion)($metodo, $mensaje, $this->invites) as $respuesta) {
                    $this->cola[] = $respuesta;
                }

                return true;
            }

            public function recibir(float $segundos): ?string
            {
                if ($this->cola) {
                    return array_shift($this->cola);
                }
                usleep((int) (min($segundos, 0.2) * 1_000_000));

                return null;
            }

            public function local(): string
            {
                return '192.168.105.11:41531';
            }

            public function cerrar(): void
            {
            }

            /** @return string[] */
            public function metodos(): array
            {
                return array_map(fn ($m) => strtok($m, ' '), $this->enviados);
            }
        };
    }

    /** La respuesta del proveedor a un pedido: copia Via, From, Call-ID y CSeq; To con tag. */
    private static function responder(string $pedido, int $codigo, string $texto, array $extra = [], ?string $metodo = null): string
    {
        $h = fn (string $n) => preg_match('/^' . $n . ':\s*(.*)$/mi', $pedido, $m) ? trim($m[1]) : '';
        $cseq = $h('CSeq');
        if ($metodo !== null) {
            $cseq = preg_replace('/\s+\S+$/', " {$metodo}", $cseq);
        }
        $via = $h('Via');
        $via = str_replace(';rport', ';received=192.0.2.150;rport=38579', $via);
        $to = $h('To');
        if (! str_contains($to, 'tag=') && $codigo > 100) {
            $to .= ';tag=prov' . $codigo;
        }
        $texto = "SIP/2.0 {$codigo} {$texto}\r\nVia: {$via}\r\nFrom: {$h('From')}\r\nTo: {$to}\r\nCall-ID: {$h('Call-ID')}\r\nCSeq: {$cseq}\r\n";
        foreach ($extra as $linea) {
            $texto .= $linea . "\r\n";
        }

        return $texto . "Content-Length: 0\r\n\r\n";
    }

    private static function intento(object $proveedor, float $espera = 2.0): IntentoLlamada
    {
        return new IntentoLlamada(fn () => $proveedor, $espera);
    }

    private static function cabecera(string $mensaje, string $nombre): ?string
    {
        return preg_match('/^' . preg_quote($nombre, '/') . ':\s*(.*?)\r?$/mi', $mensaje, $m) ? $m[1] : null;
    }

    private const DESAFIO = 'WWW-Authenticate: Digest realm="proveedor.test", nonce="abc123", qop="auth", algorithm=MD5';

    // ---------------------------------------------------------------- casos

    /** Con la cuenta: 401, la cuenta, y «no existe» al número de ceros. */
    public function test_con_la_cuenta_pasa_la_autenticacion_y_falla_solo_el_numero(): void
    {
        $p = self::proveedor(fn ($metodo, $m, $n) => $metodo !== 'INVITE' ? [] : ($n === 1
            ? [self::responder($m, 100, 'Trying'), self::responder($m, 401, 'Unauthorized', [self::DESAFIO])]
            : [self::responder($m, 100, 'Trying'), self::responder($m, 404, 'Not Found')]));

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, 'dominio.test', self::CUENTA, self::CLAVE);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(404, $r['codigo']);
        $this->assertTrue($r['con_cuenta']);
        $this->assertSame('192.0.2.150', $r['visto_desde'], 'la IP con que el proveedor nos ve, de su Via');
        $this->assertSame(['INVITE', 'ACK', 'INVITE', 'ACK'], $p->metodos());

        [$uno, $ack1, $dos, $ack2] = $p->enviados;
        $this->assertStringStartsWith('INVITE sip:0000000000@sip.proveedor.test:5060 SIP/2.0', $uno);
        $this->assertStringContainsString('<sip:' . self::CUENTA . '@dominio.test>', self::cabecera($uno, 'From'), 'la cuenta va de remitente');
        $this->assertSame('1 INVITE', self::cabecera($uno, 'CSeq'));
        $this->assertSame('2 INVITE', self::cabecera($dos, 'CSeq'));
        $this->assertSame(self::cabecera($uno, 'Call-ID'), self::cabecera($dos, 'Call-ID'));
        $this->assertSame(self::cabecera($uno, 'From'), self::cabecera($dos, 'From'), 'mismo tag del From');
        $this->assertNotSame(self::cabecera($uno, 'Via'), self::cabecera($dos, 'Via'), 'rama nueva para el segundo INVITE');
        // El ACK de cada error va con la rama de su INVITE y el tag del proveedor.
        $this->assertSame(self::cabecera($uno, 'Via'), self::cabecera($ack1, 'Via'));
        $this->assertStringContainsString('tag=prov401', self::cabecera($ack1, 'To'));
        $this->assertSame('1 ACK', self::cabecera($ack1, 'CSeq'));
        $this->assertSame('2 ACK', self::cabecera($ack2, 'CSeq'));
        $this->assertNull(self::cabecera($uno, 'Authorization'));

        // El digest es el correcto (RFC 2617, qop=auth) y la contraseña nunca viaja.
        $auth = self::cabecera($dos, 'Authorization');
        preg_match_all('/(\w+)="?([^",]*)"?/', substr($auth, 7), $pp, PREG_SET_ORDER);
        $a = array_column($pp, 2, 1);
        $ha1 = md5(self::CUENTA . ':proveedor.test:' . self::CLAVE);
        $ha2 = md5('INVITE:sip:0000000000@sip.proveedor.test:5060');
        $this->assertSame(md5("{$ha1}:abc123:00000001:{$a['cnonce']}:auth:{$ha2}"), $a['response']);
        $this->assertSame(self::CUENTA, $a['username']);
        $this->assertSame('sip:0000000000@sip.proveedor.test:5060', $a['uri']);
        foreach ($p->enviados as $m) {
            $this->assertStringNotContainsString(self::CLAVE, $m);
        }
        $this->assertStringNotContainsString(self::CLAVE, json_encode($r));
    }

    /** El caso de prod del 14-dic: por IP, el proveedor pide la cuenta. */
    public function test_por_ip_si_pide_la_cuenta_es_rechazo_y_no_insiste(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE'
            ? [self::responder($m, 100, 'Trying'), self::responder($m, 401, 'Unauthorized', [self::DESAFIO])] : []);

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null);

        $this->assertSame('rechazada', $r['resultado']);
        $this->assertSame(401, $r['codigo']);
        $this->assertFalse($r['con_cuenta']);
        $this->assertSame('192.0.2.150', $r['visto_desde']);
        $this->assertSame(['INVITE', 'ACK'], $p->metodos(), 'sin cuenta no hay segundo intento; el 401 se confirma');
        $this->assertStringContainsString('@sip.proveedor.test>', self::cabecera($p->enviados[0], 'From'), 'sin From Domain va el servidor');
    }

    public function test_cuenta_mala_el_proveedor_la_vuelve_a_pedir(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [self::responder($m, 401, 'Unauthorized', [self::DESAFIO])] : []);

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null, self::CUENTA, 'otra');

        $this->assertSame('rechazada', $r['resultado']);
        $this->assertTrue($r['con_cuenta']);
        $this->assertSame(['INVITE', 'ACK', 'INVITE', 'ACK'], $p->metodos(), 'un solo reintento con la cuenta');
    }

    public function test_desafio_de_proxy_407_se_contesta_con_proxy_authorization(): void
    {
        $p = self::proveedor(fn ($metodo, $m, $n) => $metodo !== 'INVITE' ? [] : ($n === 1
            ? [self::responder($m, 407, 'Proxy Authentication Required', ['Proxy-Authenticate: Digest realm="p", nonce="n1"'])]
            : [self::responder($m, 404, 'Not Found')]));

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null, self::CUENTA, self::CLAVE);

        $this->assertSame('aceptada', $r['resultado']);
        $proxy = self::cabecera($p->enviados[2], 'Proxy-Authorization');
        $this->assertNotNull($proxy);
        $this->assertNull(self::cabecera($p->enviados[2], 'Authorization'));
        // Sin qop: response = md5(HA1:nonce:HA2).
        $ha1 = md5(self::CUENTA . ':p:' . self::CLAVE);
        $ha2 = md5('INVITE:sip:0000000000@sip.proveedor.test:5060');
        $this->assertStringContainsString('response="' . md5("{$ha1}:n1:{$ha2}") . '"', $proxy);
        $this->assertStringNotContainsString('qop', $proxy);
    }

    public function test_403_y_402_son_rechazo(): void
    {
        foreach ([403 => 'Forbidden', 402 => 'Payment Required'] as $codigo => $texto) {
            $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [self::responder($m, $codigo, $texto)] : []);
            $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null, self::CUENTA, self::CLAVE);

            $this->assertSame('rechazada', $r['resultado'], (string) $codigo);
            $this->assertSame($codigo, $r['codigo']);
            $this->assertSame(['INVITE', 'ACK'], $p->metodos());
        }
    }

    /** Si empieza a sonar, se corta: CANCEL con la rama del INVITE y ACK del 487. */
    public function test_si_empieza_a_sonar_se_corta_en_ese_momento(): void
    {
        $p = self::proveedor(function ($metodo, $m) {
            return match ($metodo) {
                'INVITE' => [self::responder($m, 100, 'Trying'), self::responder($m, 183, 'Session Progress')],
                'CANCEL' => [self::responder($m, 200, 'OK'), self::responder($m, 487, 'Request Terminated', [], 'INVITE')],
                default  => [],
            };
        });

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(183, $r['codigo']);
        $this->assertSame(['INVITE', 'CANCEL', 'ACK'], $p->metodos());
        [$invite, $cancel, $ack] = $p->enviados;
        $this->assertSame(self::cabecera($invite, 'Via'), self::cabecera($cancel, 'Via'));
        $this->assertSame('1 CANCEL', self::cabecera($cancel, 'CSeq'));
        $this->assertSame(self::cabecera($invite, 'To'), self::cabecera($cancel, 'To'), 'el CANCEL va sin el tag del proveedor');
        $this->assertSame('1 ACK', self::cabecera($ack, 'CSeq'));
        $this->assertStringContainsString('tag=prov487', self::cabecera($ack, 'To'));
    }

    /** Si contestaran (no debería: el número no existe), se cuelga en ese instante por la ruta que dio el proveedor. */
    public function test_si_contestan_se_cuelga_en_ese_instante(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [self::responder($m, 200, 'OK', [
            'Contact: <sip:gw@203.0.113.9:5070>',
            'Record-Route: <sip:proxy1.test;lr>, <sip:proxy2.test;lr>',
        ])] : []);

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(['ACK', 'BYE'], array_slice($p->metodos(), 1));
        [, $ack, $bye] = $p->enviados;
        $this->assertStringStartsWith('ACK sip:gw@203.0.113.9:5070 SIP/2.0', $ack);
        $this->assertStringStartsWith('BYE sip:gw@203.0.113.9:5070 SIP/2.0', $bye);
        $this->assertSame('<sip:proxy2.test;lr>, <sip:proxy1.test;lr>', self::cabecera($bye, 'Route'), 'la ruta al revés');
        $this->assertSame('1 ACK', self::cabecera($ack, 'CSeq'));
        $this->assertSame('2 BYE', self::cabecera($bye, 'CSeq'));
        $this->assertStringContainsString('tag=prov200', self::cabecera($bye, 'To'));
    }

    public function test_sin_respuesta_repite_el_invite_y_lo_dice(): void
    {
        $p = self::proveedor(fn () => []);

        $inicio = microtime(true);
        $r = self::intento($p, 1.6)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null);

        $this->assertSame('sin_respuesta', $r['resultado']);
        $this->assertNull($r['codigo']);
        $this->assertGreaterThanOrEqual(2, count($p->enviados), 'el INVITE se repite (UDP)');
        $this->assertSame(['INVITE'], array_unique($p->metodos()));
        $this->assertSame(1, count(array_unique(array_map(fn ($m) => self::cabecera($m, 'Via'), $p->enviados))), 'la repetición es el mismo INVITE');
        $this->assertLessThan(3.0, microtime(true) - $inicio);
    }

    public function test_solo_trying_y_nada_mas_se_corta_al_final(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [self::responder($m, 100, 'Trying')] : []);

        $r = self::intento($p, 1.0)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null);

        $this->assertSame('sin_respuesta', $r['resultado']);
        $this->assertSame('INVITE', $p->metodos()[0]);
        $this->assertContains('CANCEL', $p->metodos(), 'no se deja el intento abierto');
        $this->assertSame(1, count(array_filter($p->metodos(), fn ($x) => $x === 'INVITE')), 'con «Trying» ya no se repite el INVITE');
    }

    public function test_ignora_respuestas_de_otra_llamada(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [
            str_replace(self::cabecera($m, 'Call-ID'), 'otra@x', self::responder($m, 403, 'Forbidden')),
            self::responder($m, 404, 'Not Found'),
        ] : []);

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(404, $r['codigo']);
    }

    public function test_si_pide_otro_algoritmo_no_inventa_y_lo_dice(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE'
            ? [self::responder($m, 401, 'Unauthorized', ['WWW-Authenticate: Digest realm="r", nonce="n", algorithm=SHA-256'])] : []);

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null, self::CUENTA, self::CLAVE);

        $this->assertSame('rechazada', $r['resultado']);
        $this->assertStringContainsString('digest MD5', $r['motivo']);
        $this->assertSame(['INVITE', 'ACK'], $p->metodos());
    }

    /** Como VoiceGateway: un remitente con @ o espacios no va; sale como «asterisk». */
    public function test_remitente_invalido_sale_como_asterisk(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [self::responder($m, 404, 'Not Found')] : []);

        self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, "cuenta@otro\r\nX: y", "dominio malo");

        $from = self::cabecera($p->enviados[0], 'From');
        $this->assertStringStartsWith('<sip:asterisk@sip.proveedor.test>;tag=', $from);
        $this->assertStringNotContainsString("\r\nX: y", $p->enviados[0]);
    }

    /** El servidor va dentro del INVITE: con saltos de línea u otra cosa rara no se manda nada. */
    public function test_servidor_invalido_no_manda_nada(): void
    {
        foreach ([["sip.test\r\nX: y", '10.0.0.5', 5060], ['sip.test', 'no-es-ip', 5060], ['sip.test', '10.0.0.5', 70000]] as [$host, $ip, $puerto]) {
            $p = self::proveedor(fn () => []);
            try {
                self::intento($p)->intentar($host, $ip, $puerto, self::CUENTA, null);
                $this->fail('debió negarse: ' . json_encode([$host, $ip, $puerto]));
            } catch (\InvalidArgumentException) {
            }
            $this->assertSame([], $p->enviados);
        }
    }

    // ---------------------------------------------------------------- validar la cuenta (REGISTER)

    /** Un proveedor que contesta cada REGISTER con lo que diga $guion(n-ésimo REGISTER, mensaje). */
    private static function registrador(Closure $guion): object
    {
        $n = 0;

        return self::proveedor(function ($metodo, $m) use ($guion, &$n) {
            return $metodo === 'REGISTER' && ! str_contains($m, '(repetido)') ? $guion(++$n, $m) : [];
        });
    }

    /** Lo de Servnet el 14-dic: 401, la cuenta, 200. Nada se da de alta (Expires: 0). */
    public function test_validar_cuenta_buena(): void
    {
        $p = self::registrador(fn ($n, $m) => $n === 1
            ? [self::responder($m, 100, 'Trying'), self::responder($m, 401, 'Unauthorized', [self::DESAFIO])]
            : [self::responder($m, 200, 'OK')]);

        $r = self::intento($p)->validarCuenta(self::HOST, '10.0.0.5', 5060, self::CUENTA, self::CLAVE, 'dominio.test');

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(200, $r['codigo']);
        $this->assertSame('192.0.2.150', $r['visto_desde']);
        $this->assertSame(['REGISTER', 'REGISTER'], $p->metodos());
        [$uno, $dos] = $p->enviados;
        foreach ([$uno, $dos] as $m) {
            $this->assertStringStartsWith('REGISTER sip:sip.proveedor.test SIP/2.0', $m);
            $this->assertSame('0', self::cabecera($m, 'Expires'), 'no da de alta nada');
            $this->assertSame('<sip:' . self::CUENTA . '@192.168.105.11:41531>', self::cabecera($m, 'Contact'), 'el Contact de este puerto, nunca «*»');
            $this->assertSame('<sip:' . self::CUENTA . '@dominio.test>', self::cabecera($m, 'To'));
            $this->assertStringStartsWith('<sip:' . self::CUENTA . '@dominio.test>;tag=', self::cabecera($m, 'From'));
            $this->assertStringNotContainsString(self::CLAVE, $m);
        }
        $this->assertSame('1 REGISTER', self::cabecera($uno, 'CSeq'));
        $this->assertSame('2 REGISTER', self::cabecera($dos, 'CSeq'));
        $this->assertSame(self::cabecera($uno, 'Call-ID'), self::cabecera($dos, 'Call-ID'));
        $this->assertNull(self::cabecera($uno, 'Authorization'));

        $auth = self::cabecera($dos, 'Authorization');
        preg_match_all('/(\w+)="?([^",]*)"?/', substr($auth, 7), $pp, PREG_SET_ORDER);
        $a = array_column($pp, 2, 1);
        $ha1 = md5(self::CUENTA . ':proveedor.test:' . self::CLAVE);
        $ha2 = md5('REGISTER:sip:sip.proveedor.test');
        $this->assertSame(md5("{$ha1}:abc123:00000001:{$a['cnonce']}:auth:{$ha2}"), $a['response'], 'digest con el método REGISTER');
        $this->assertSame('sip:sip.proveedor.test', $a['uri']);
        $this->assertStringNotContainsString(self::CLAVE, json_encode($r));
    }

    /** Con una contraseña mala, el proveedor la vuelve a pedir: rechazada, sin insistir. */
    public function test_validar_cuenta_mala(): void
    {
        $p = self::registrador(fn ($n, $m) => [self::responder($m, 401, 'Unauthorized', [self::DESAFIO])]);

        $r = self::intento($p)->validarCuenta(self::HOST, '10.0.0.5', 5060, self::CUENTA, 'otra');

        $this->assertSame('rechazada', $r['resultado']);
        $this->assertSame(401, $r['codigo']);
        $this->assertSame(['REGISTER', 'REGISTER'], $p->metodos());
        $this->assertStringContainsString('@sip.proveedor.test>', self::cabecera($p->enviados[0], 'To'), 'sin From Domain va el servidor');
    }

    public function test_validar_cuenta_prohibida_no_soportada_y_sin_desafio(): void
    {
        foreach ([[403, 'Forbidden', 'rechazada'], [402, 'Payment Required', 'rechazada'], [405, 'Method Not Allowed', 'no_soporta'],
            [404, 'Not Found', 'no_soporta'], [503, 'Service Unavailable', 'no_soporta'],
            [200, 'OK', 'no_soporta']] as [$codigo, $texto, $esperado]) {   // 200 sin pedir la contraseña: no la comprobó
            $p = self::registrador(fn ($n, $m) => [self::responder($m, $codigo, $texto)]);
            $r = self::intento($p)->validarCuenta(self::HOST, '10.0.0.5', 5060, self::CUENTA, self::CLAVE);

            $this->assertSame($esperado, $r['resultado'], (string) $codigo);
            $this->assertSame(['REGISTER'], $p->metodos());
        }
    }

    public function test_validar_cuenta_proxy_407(): void
    {
        $p = self::registrador(fn ($n, $m) => $n === 1
            ? [self::responder($m, 407, 'Proxy Authentication Required', ['Proxy-Authenticate: Digest realm="p", nonce="n1"'])]
            : [self::responder($m, 200, 'OK')]);

        $r = self::intento($p)->validarCuenta(self::HOST, '10.0.0.5', 5070, self::CUENTA, self::CLAVE);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertStringStartsWith('REGISTER sip:sip.proveedor.test:5070 SIP/2.0', $p->enviados[0], 'puerto que no es 5060 va en la dirección');
        $ha1 = md5(self::CUENTA . ':p:' . self::CLAVE);
        $ha2 = md5('REGISTER:sip:sip.proveedor.test:5070');
        $this->assertStringContainsString('response="' . md5("{$ha1}:n1:{$ha2}") . '"', self::cabecera($p->enviados[1], 'Proxy-Authorization'));
    }

    public function test_validar_cuenta_sin_respuesta_repite_y_lo_dice(): void
    {
        $p = self::proveedor(fn () => []);

        $r = self::intento($p, 1.6)->validarCuenta(self::HOST, '10.0.0.5', 5060, self::CUENTA, self::CLAVE);

        $this->assertSame('sin_respuesta', $r['resultado']);
        $this->assertGreaterThanOrEqual(2, count($p->enviados), 'el REGISTER se repite (UDP)');
        $this->assertCount(1, array_unique($p->enviados), 'la repetición es el mismo mensaje');
    }

    /** Un REGISTER no es INVITE: después de «Trying» se sigue repitiendo hasta la respuesta final. */
    public function test_validar_cuenta_tras_trying_sigue_repitiendo(): void
    {
        $p = self::proveedor(fn ($metodo, $m) => [self::responder($m, 100, 'Trying')]);

        $r = self::intento($p, 1.6)->validarCuenta(self::HOST, '10.0.0.5', 5060, self::CUENTA, self::CLAVE);

        $this->assertSame('sin_respuesta', $r['resultado']);
        $this->assertGreaterThanOrEqual(2, count($p->enviados));
    }

    public function test_validar_cuenta_ignora_respuestas_ajenas(): void
    {
        // Cada respuesta ajena, sola, cambiaría el resultado si se tomara: otra llamada, otro método, otro CSeq.
        $p = self::registrador(fn ($n, $m) => [
            str_replace(self::cabecera($m, 'Call-ID'), 'otra@x', self::responder($m, 403, 'Forbidden')),
            self::responder($m, 403, 'Forbidden', [], 'INVITE'),
            str_replace("CSeq: {$n} REGISTER", 'CSeq: 7 REGISTER', self::responder($m, 403, 'Forbidden')),
            $n === 1 ? self::responder($m, 401, 'Unauthorized', [self::DESAFIO]) : self::responder($m, 200, 'OK'),
        ]);

        $r = self::intento($p)->validarCuenta(self::HOST, '10.0.0.5', 5060, self::CUENTA, self::CLAVE);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(['REGISTER', 'REGISTER'], $p->metodos());
    }

    /** Una cuenta que no cabe en una dirección SIP, o sin contraseña, no se manda: no_soporta. */
    public function test_validar_cuenta_que_no_cabe_no_manda_nada(): void
    {
        foreach ([['cuenta@otra', self::CLAVE], ["cuenta\r\nX: y", self::CLAVE], ['cuenta con espacio', self::CLAVE], [self::CUENTA, '']] as [$u, $c]) {
            $abierto = false;
            $r = (new IntentoLlamada(function () use (&$abierto) {
                $abierto = true;

                return self::proveedor(fn () => []);
            }, 1.0))->validarCuenta(self::HOST, '10.0.0.5', 5060, $u, $c);

            $this->assertSame('no_soporta', $r['resultado'], json_encode($u));
            $this->assertFalse($abierto, 'ni abre el canal');
        }
    }

    public function test_validar_cuenta_servidor_invalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::intento(self::proveedor(fn () => []))->validarCuenta("sip.test\r\nX: y", '10.0.0.5', 5060, self::CUENTA, self::CLAVE);
    }

    /** Por UDP de verdad, contra un registrador falso en este equipo: 401, la cuenta y 200. */
    public function test_validar_cuenta_por_udp_de_verdad(): void
    {
        $servidor = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);

        $pid = pcntl_fork();
        if ($pid === 0) {
            $vistos = [];
            $fin = microtime(true) + 5;
            while (microtime(true) < $fin && count($vistos) < 2) {
                $leer = [$servidor];
                $n = null;
                $o = null;
                if (! stream_select($leer, $n, $o, 1)) {
                    continue;
                }
                $pedido = stream_socket_recvfrom($servidor, 65535, 0, $de);
                $vistos[] = str_contains($pedido, 'Authorization: Digest') ? 'con' : 'sin';
                stream_socket_sendto($servidor, str_contains($pedido, 'Authorization: Digest')
                    ? self::responder($pedido, 200, 'OK') : self::responder($pedido, 401, 'Unauthorized', [self::DESAFIO]), 0, $de);
            }
            exit(implode(',', $vistos) === 'sin,con' ? 0 : 1);
        }

        $r = (new IntentoLlamada(null, 3.0))->validarCuenta('localhost', '127.0.0.1', $puerto, self::CUENTA, self::CLAVE);
        pcntl_waitpid($pid, $estado);
        fclose($servidor);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(0, pcntl_wexitstatus($estado));
    }

    public function test_clasifica_las_respuestas(): void
    {
        foreach ([401, 402, 403, 407] as $c) {
            $this->assertSame('rechazada', IntentoLlamada::clasificar($c), (string) $c);
        }
        foreach ([404, 410, 484, 485, 604] as $c) {
            $this->assertSame('aceptada', IntentoLlamada::clasificar($c), (string) $c);
        }
        // 14-dic tarde: el 500 al número de ceros no era «el número no existe»; la llamada real falló igual.
        foreach ([500, 502, 503, 504, 600, 603, 606] as $c) {
            $this->assertSame('no_paso', IntentoLlamada::clasificar($c), (string) $c);
        }
        foreach ([300, 302, 400, 408, 415, 420, 480, 486, 488] as $c) {
            $this->assertSame('sin_confirmar', IntentoLlamada::clasificar($c), (string) $c);
        }
    }

    /** El caso de dev del 14-dic: la cuenta pasa y el proveedor contesta 500. No es «lista». */
    public function test_con_la_cuenta_y_un_500_no_pasa(): void
    {
        $p = self::proveedor(fn ($metodo, $m, $n) => $metodo !== 'INVITE' ? [] : ($n === 1
            ? [self::responder($m, 100, 'Trying'), self::responder($m, 401, 'Unauthorized', [self::DESAFIO])]
            : [self::responder($m, 100, 'Trying'), self::responder($m, 500, 'Service Unavailable')]));

        $r = self::intento($p)->intentar(self::HOST, '10.0.0.5', 5060, self::CUENTA, null, self::CUENTA, self::CLAVE);

        $this->assertSame('no_paso', $r['resultado']);
        $this->assertSame(500, $r['codigo']);
        $this->assertTrue($r['con_cuenta']);
        $this->assertSame(['INVITE', 'ACK', 'INVITE', 'ACK'], $p->metodos());
    }

    public function test_lee_cabeceras_cortas_partidas_y_varias_rutas(): void
    {
        $r = IntentoLlamada::leer("SIP/2.0 200 OK\r\nv: SIP/2.0/UDP 10.0.0.1:5060;branch=z9hG4bKx;received=192.0.2.7;rport=1, SIP/2.0/UDP otro\r\n"
            . "i: abc@x\r\nt: <sip:a@b>;tag=1\r\nCSeq: 7\r\n INVITE\r\nRecord-Route: <sip:p1;lr>\r\nRecord-Route: <sip:p2;lr>, <sip:p3;lr>\r\n"
            . "m: <sip:gw@203.0.113.9>;expires=60\r\n\r\nv=0\r\n");

        $this->assertSame(200, $r['codigo']);
        $this->assertSame('abc@x', $r['call_id']);
        $this->assertSame(7, $r['cseq']);
        $this->assertSame('INVITE', $r['metodo'], 'la cabecera partida en dos líneas');
        $this->assertSame('192.0.2.7', $r['recibido']);
        $this->assertSame(['<sip:p1;lr>', '<sip:p2;lr>', '<sip:p3;lr>'], $r['rutas']);
        $this->assertSame('sip:gw@203.0.113.9', $r['contacto']);

        $this->assertNull(IntentoLlamada::leer("INVITE sip:x SIP/2.0\r\nCSeq: 1 INVITE\r\n\r\n"), 'un pedido no es respuesta');
        $this->assertNull(IntentoLlamada::leer("SIP/2.0 200 OK\r\nVia: x;received=no-es-ip\r\nCSeq: 1 INVITE\r\n\r\n")['recibido']);
        $this->assertSame('Texto raro', IntentoLlamada::leer("SIP/2.0 404 Texto\x07 raro\r\nCSeq: 1 INVITE\r\n\r\n")['texto'],
            'el texto del proveedor sale en pantalla: sin caracteres de control');
    }

    /** Por UDP de verdad, contra un proveedor falso en este equipo: 401, la cuenta y 404. */
    public function test_por_udp_de_verdad_contra_un_proveedor_local(): void
    {
        $servidor = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);

        $pid = pcntl_fork();
        if ($pid === 0) {
            $vistos = [];
            $fin = microtime(true) + 5;
            while (microtime(true) < $fin && count($vistos) < 4) {
                $leer = [$servidor];
                $n = null;
                $o = null;
                if (! stream_select($leer, $n, $o, 1)) {
                    continue;
                }
                $pedido = stream_socket_recvfrom($servidor, 65535, 0, $de);
                $vistos[] = strtok($pedido, ' ');
                if (str_starts_with($pedido, 'INVITE')) {
                    $respuesta = str_contains($pedido, 'Authorization: Digest')
                        ? self::responder($pedido, 404, 'Not Found')
                        : self::responder($pedido, 401, 'Unauthorized', [self::DESAFIO]);
                    stream_socket_sendto($servidor, $respuesta, 0, $de);
                }
            }
            exit(implode(',', $vistos) === 'INVITE,ACK,INVITE,ACK' ? 0 : 1);
        }

        $r = (new IntentoLlamada(null, 3.0))->intentar('localhost', '127.0.0.1', $puerto, self::CUENTA, null, self::CUENTA, self::CLAVE);
        pcntl_waitpid($pid, $estado);
        fclose($servidor);

        $this->assertSame('aceptada', $r['resultado']);
        $this->assertSame(404, $r['codigo']);
        $this->assertTrue($r['con_cuenta']);
        $this->assertSame(0, pcntl_wexitstatus($estado), 'el proveedor falso recibió INVITE, ACK, INVITE con la cuenta y ACK');
    }

    public function test_canal_udp_dice_su_ip_local_y_sale_por_la_que_se_le_pida(): void
    {
        $canal = CanalUdp::abrir('127.0.0.1', 9);
        $this->assertMatchesRegularExpression('/^127\.0\.0\.1:\d+$/', $canal->local());
        $this->assertNull($canal->recibir(0.05));
        $canal->cerrar();

        // 127.0.0.2 también es de este equipo: si se le pide, sale por esa y no por la de la ruta.
        $canal = CanalUdp::abrir('127.0.0.1', 9, '127.0.0.2');
        $this->assertMatchesRegularExpression('/^127\.0\.0\.2:\d+$/', $canal->local());
        $canal->cerrar();
    }

    public function test_el_origen_llega_al_canal(): void
    {
        $abierto = null;
        $p = self::proveedor(fn ($metodo, $m) => $metodo === 'INVITE' ? [self::responder($m, 404, 'Not Found')] : []);
        (new IntentoLlamada(function (...$d) use (&$abierto, $p) {
            $abierto = $d;

            return $p;
        }, 1.0))->intentar(self::HOST, '10.0.0.5', 5070, self::CUENTA, null, origen: '192.168.105.20');

        $this->assertSame(['10.0.0.5', 5070, '192.168.105.20'], $abierto);
    }
}
