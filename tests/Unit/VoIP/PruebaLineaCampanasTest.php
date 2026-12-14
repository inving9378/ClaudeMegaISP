<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * «Probar conexión» de la línea de Campañas (11-dic). Antes decía «Registrada con Servnet»
 * con un servidor que no existe, porque leía el estado del endpoint en ARI («online» sin
 * vigilarlo). Ahora cada paso sale de algo real. Sin base de datos: Asterisk, el DNS y la
 * respuesta de Servnet se simulan; el OPTIONS se prueba contra un servidor UDP local.
 */
class PruebaLineaCampanasTest extends TestCase
{
    private const USUARIO = 'cuenta-prueba';
    private const CLAVE = 'clave-buena';

    protected function setUp(): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository(['voip' => ['trunk_endpoint_id' => 'servnet']]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    /** Asterisk simulado: contesta los comandos de consola con lo que se le dé. */
    private static function asterisk(array $salidas, bool $caido = false): AmiClient
    {
        return new class ($salidas, $caido) extends AmiClient {
            public array $pedidos = [];

            public function __construct(private array $salidas, private bool $caido)
            {
                parent::__construct('127.0.0.1', 1, 'x', 'x');
            }

            public function comando(string $comando): string
            {
                $this->pedidos[] = $comando;
                if ($this->caido) {
                    throw new \RuntimeException('Connection refused');
                }

                return $this->salidas[$comando] ?? '';
            }
        };
    }

    /**
     * La línea cargada con su cuenta (outbound_auth servnet-auth) y una troncal de VoIP que
     * registra la cuenta con el estado dado. $lineaClave null = Asterisk no tiene la cuenta de
     * la línea (así queda cuando se guarda sin contraseña).
     */
    private static function central(
        string $estado = 'Registered', string $usuario = self::USUARIO, string $clave = self::CLAVE, bool $lineaCargada = true,
        string $lineaUsuario = self::USUARIO, ?string $lineaClave = self::CLAVE,
    ): array {
        return [
            'pjsip show endpoint servnet' => $lineaCargada
                ? " Endpoint:  servnet                                              Not in use    0 of inf\n     OutAuth:  servnet-auth/{$lineaUsuario}\n        Aor:  servnet-aor   1\n"
                    . " ParameterName                      : ParameterValue\n ==========================================================\n"
                    . " allow                              : (ulaw)\n outbound_auth                      : servnet-auth\n outbound_proxy                     : \n"
                : 'Unable to find object servnet.',
            'pjsip show auth servnet-auth' => $lineaClave === null
                ? 'Unable to find object servnet-auth.'
                : "     Auth:  servnet-auth/{$lineaUsuario}\n auth_type                : userpass\n password                 : {$lineaClave}\n realm                    : \n username                 : {$lineaUsuario}\n",
            'pjsip show registrations' => " <Registration/ServerURI..............................>  <Auth....................>  <Status.......>\n"
                . "==========================================================================================\n"
                . " trunk_reg_2/sip:sip.proveedor.test                     trunk_2_auth                {$estado}        (exp. 141s)\n"
                . " trunk_reg_4/sip:sip.otro.test                          trunk_4_auth                Registered        (exp. 2099s)\n"
                . "Objects found: 2\n",
            'pjsip show auth trunk_2_auth' => "     Auth:  trunk_2_auth/{$usuario}\n auth_type                : userpass\n password                 : {$clave}\n realm                    : \n username                 : {$usuario}\n",
            'pjsip show auth trunk_4_auth' => "     Auth:  trunk_4_auth/otra\n auth_type                : userpass\n password                 : otra-clave\n username                 : otra\n",
        ];
    }

    private static function prueba(array $salidas, array $dns = ['sip.proveedor.test' => ['10.0.0.5']], ?array $ping = ['codigo' => 200, 'texto' => 'OK', 'ms' => 4], bool $caido = false): PruebaLineaCampanas
    {
        return new PruebaLineaCampanas(
            self::asterisk($salidas, $caido),
            fn (string $host) => $dns[$host] ?? [],
            fn () => $ping,
            fn () => [['id' => 2, 'nombre' => 'Prueba', 'usuario' => self::USUARIO], ['id' => 4, 'nombre' => 'UCM', 'usuario' => 'otra']],
        );
    }

    private static function pasos(array $r): array
    {
        return array_column($r['pasos'], 'ok', 'clave');
    }

    public function test_todo_bien_la_da_lista_para_llamar(): void
    {
        $r = self::prueba(self::central())->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertTrue($r['registrado']);
        $this->assertSame('Lista para llamar', $r['titulo']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => true, 'cuenta' => true], self::pasos($r));
        $this->assertStringContainsString('troncal «Prueba»', $r['pasos'][3]['detalle']);
    }

    /** La línea por IP (14-dic) como la deja «Guardar y aplicar»: el endpoint sin outbound_auth. */
    private static function centralPorIp(bool $conCuenta = false): array
    {
        $central = self::central();
        $central['pjsip show endpoint servnet'] = " Endpoint:  servnet                                              Not in use    0 of inf\n        Aor:  servnet-aor   1\n"
            . " ParameterName                      : ParameterValue\n ==========================================================\n"
            . " allow                              : (ulaw)\n outbound_auth                      : " . ($conCuenta ? 'servnet-auth' : '') . "\n outbound_proxy                     : \n";

        return $central;
    }

    /** Pedido de Irving (14-dic): la línea de Blaster es aparte y sin contraseña; sale por la IP privada con NAT. */
    public function test_por_ip_no_pide_registro_y_dice_que_se_confirma_llamando(): void
    {
        $asterisk = self::asterisk(self::centralPorIp());
        $prueba = new PruebaLineaCampanas($asterisk, fn () => ['10.0.0.5'], fn () => ['codigo' => 200, 'texto' => 'Keepalive', 'ms' => 2], fn () => []);

        $r = $prueba->probar('sip.proveedor.test', 5060, 'cuenta-sin-clave', porIp: true);

        $this->assertTrue($r['listo']);
        $this->assertTrue($r['registrado'], 'la pantalla la pinta en verde');
        $this->assertSame('Lista para llamar por IP', $r['titulo']);
        $this->assertStringContainsString('Sandbox', $r['texto']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => true, 'cuenta' => null], self::pasos($r),
            'que el proveedor acepte la IP no se da por probado');
        $this->assertSame('Entra por IP', $r['pasos'][3]['titulo']);
        $this->assertNotContains('pjsip show registrations', $asterisk->pedidos, 'por IP no se busca registro');
        $this->assertStringContainsString('sin cuenta (por IP)', $r['output']);
    }

    public function test_por_ip_con_la_linea_aun_con_cuenta_pide_aplicar(): void
    {
        $r = self::prueba(self::centralPorIp(conCuenta: true))->probar('sip.proveedor.test', 5060, '', porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertFalse(self::pasos($r)['central']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    public function test_por_ip_sigue_pidiendo_que_servnet_conteste(): void
    {
        $r = self::prueba(self::centralPorIp(), ping: null)->probar('sip.proveedor.test', 5060, '', porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertSame('No va a poder llamar', $r['titulo']);
        $this->assertFalse(self::pasos($r)['contesta']);
    }

    public function test_por_ip_con_asterisk_caido_no_esta_lista(): void
    {
        $r = self::prueba(self::centralPorIp(), caido: true)->probar('sip.proveedor.test', 5060, '', porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertFalse(self::pasos($r)['central']);
    }

    /** Con usuario y contraseña, una cuenta que no se registra sugiere la opción por IP. */
    public function test_cuenta_sin_registrar_sugiere_por_ip(): void
    {
        $r = self::prueba(self::central(lineaUsuario: 'cuenta-sin-registro'))->probar('sip.proveedor.test', 5060, 'cuenta-sin-registro');

        $this->assertStringContainsString('«Por IP, sin contraseña»', $r['texto']);
    }

    /** El caso del 11-dic: «sip-proxy-02.serv.net.» (sin el «mx») salía «Registrada con Servnet». */
    public function test_servidor_que_no_existe_no_pasa(): void
    {
        $r = self::prueba(self::central())->probar('sip.proveedor.', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame(['servidor' => false, 'contesta' => null, 'central' => true, 'cuenta' => true], self::pasos($r));
        $this->assertStringContainsString('No se encuentra «sip.proveedor.»', $r['texto']);
    }

    public function test_servnet_no_contesta_no_pasa(): void
    {
        $r = self::prueba(self::central(), ping: null)->probar('sip.proveedor.test', 5099, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertFalse(self::pasos($r)['contesta']);
        $this->assertStringContainsString('sip.proveedor.test:5099 no contestó', $r['texto']);
    }

    public function test_una_ip_no_necesita_dns(): void
    {
        $r = self::prueba(self::central(), dns: [])->probar('10.0.0.5', 5060, self::USUARIO);

        $this->assertTrue(self::pasos($r)['servidor']);
        $this->assertTrue($r['registrado']);
    }

    public function test_cuenta_que_asterisk_no_registra_no_pasa(): void
    {
        $r = self::prueba(self::central(lineaUsuario: 'cuenta-sin-registro'))->probar('sip.proveedor.test', 5060, 'cuenta-sin-registro');

        $this->assertFalse($r['registrado']);
        $this->assertFalse(self::pasos($r)['cuenta']);
        $this->assertStringContainsString('Asterisk no tiene registrada esta cuenta', $r['texto']);
    }

    public function test_cuenta_de_una_troncal_apagada_lo_dice(): void
    {
        // La troncal «Prueba» tiene la cuenta, pero Asterisk solo registra la otra.
        $salidas = self::central();
        $salidas['pjsip show registrations'] = " trunk_reg_4/sip:sip.otro.test   trunk_4_auth   Registered   (exp. 2099s)\n";

        $r = self::prueba($salidas)->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertStringContainsString('La troncal «Prueba» tiene esta cuenta, pero Asterisk no la tiene registrada', $r['texto']);
    }

    public function test_otra_contrasena_no_pasa(): void
    {
        $r = self::prueba(self::central(lineaClave: 'otra-cosa'))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame('Otra contraseña', $r['pasos'][3]['titulo']);
        $this->assertStringNotContainsString(self::CLAVE, json_encode($r), 'la contraseña de Asterisk no sale en la respuesta');
    }

    public function test_cuenta_rechazada_por_servnet_no_pasa(): void
    {
        $r = self::prueba(self::central('Rejected'))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame('El proveedor rechazó la cuenta', $r['pasos'][3]['titulo']);
    }

    public function test_cuenta_registrandose_pide_esperar(): void
    {
        $r = self::prueba(self::central('Unregistered'))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertStringContainsString('Prueba otra vez en un minuto', $r['texto']);
    }

    public function test_linea_que_asterisk_no_tiene_no_pasa(): void
    {
        $r = self::prueba(self::central(lineaCargada: false))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertFalse(self::pasos($r)['central']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    public function test_asterisk_caido_lo_dice_y_no_inventa_la_cuenta(): void
    {
        $r = self::prueba([], caido: true)->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => false, 'cuenta' => null], self::pasos($r));
        $this->assertStringContainsString('No se pudo preguntar a Asterisk', $r['texto']);
    }

    public function test_lee_registros_y_auth_de_la_consola(): void
    {
        $c = self::central();
        $this->assertSame(
            ['servidor' => 'sip:sip.proveedor.test', 'auth' => 'trunk_2_auth', 'estado' => 'Registered', 'vence_en' => 141],
            PruebaLineaCampanas::leerRegistros($c['pjsip show registrations'])['trunk_reg_2'],
        );
        $this->assertSame(['usuario' => self::USUARIO, 'password' => self::CLAVE], PruebaLineaCampanas::leerAuth($c['pjsip show auth trunk_2_auth']));
        $this->assertSame(['usuario' => null, 'password' => null], PruebaLineaCampanas::leerAuth('Unable to find object x.'));
    }

    /**
     * El caso del 11-dic en dev: se guardó sin escribir la contraseña (la guardada no se podía
     * leer), Asterisk recibió la cuenta sin contraseña y ni la cargó. Antes la prueba no lo veía.
     * La cuenta sigue revisándose para que se vea si ese es el único problema.
     */
    public function test_linea_sin_cuenta_en_asterisk_no_pasa(): void
    {
        $r = self::prueba(self::central(lineaClave: null))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => false, 'cuenta' => true], self::pasos($r));
        $this->assertSame('Asterisk no tiene la cuenta de la línea', $r['pasos'][2]['titulo']);
        $this->assertStringContainsString('Escribe la contraseña y pulsa «Guardar y aplicar»', $r['texto']);
    }

    public function test_linea_con_contrasena_vacia_no_pasa(): void
    {
        $r = self::prueba(self::central(lineaClave: ''))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame('La línea no tiene contraseña', $r['pasos'][2]['titulo']);
    }

    public function test_linea_con_otra_cuenta_pide_aplicar(): void
    {
        // Guardado en la base, pero Asterisk sigue con la cuenta anterior.
        $r = self::prueba(self::central(lineaUsuario: 'otra'))->probar('sip.proveedor.test', 5060, self::USUARIO);

        $this->assertFalse($r['registrado']);
        $this->assertSame('Asterisk tiene otra cuenta', $r['pasos'][2]['titulo']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    public function test_lee_la_cuenta_de_la_linea(): void
    {
        $this->assertSame('servnet-auth', PruebaLineaCampanas::authDeLinea(self::central()['pjsip show endpoint servnet']));
        $this->assertSame('uno', PruebaLineaCampanas::authDeLinea(" outbound_auth   : uno,dos\n"));
        // Vacía: no toma el valor de la línea siguiente.
        $this->assertNull(PruebaLineaCampanas::authDeLinea(" outbound_auth   : \n outbound_proxy  : sip:x\n"));
    }

    public function test_servidor_solo_nombre_o_ip(): void
    {
        foreach (['sip.proveedor.mx', 'sip-proxy-02.proveedor.mx', 'sip.proveedor.mx.', '10.0.0.5', 'localhost'] as $bien) {
            $this->assertTrue(PruebaLineaCampanas::hostValido($bien), $bien);
        }
        foreach (['', 'sip:sip.proveedor.mx', 'sip.proveedor.mx:5060', "sip.proveedor.mx\r\nVia: x", "sip.proveedor.mx\n", 'sip proveedor.mx',
                  'cuenta@sip.proveedor.mx', '-malo.mx', 'sip..proveedor.mx', '::1', 'sip.proveedor.mx;transport=tcp'] as $mal) {
            $this->assertFalse(PruebaLineaCampanas::hostValido($mal), json_encode($mal));
        }
    }

    /** El OPTIONS de verdad, contra un servidor SIP falso en este equipo. */
    public function test_ping_sip_real_contra_un_servidor_local(): void
    {
        $servidor = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);

        $pid = pcntl_fork();
        if ($pid === 0) {
            $pedido = stream_socket_recvfrom($servidor, 8192, 0, $de);
            preg_match('/^Call-ID: (.*)$/mi', $pedido, $m);
            stream_socket_sendto($servidor, "SIP/2.0 200 Keepalive\r\nCall-ID: " . trim($m[1] ?? '') . "\r\nContent-Length: 0\r\n\r\n", 0, $de);
            exit(0);
        }

        $r = PruebaLineaCampanas::pingSip('localhost', '127.0.0.1', $puerto);
        pcntl_waitpid($pid, $estado);
        fclose($servidor);

        $this->assertSame(200, $r['codigo']);
        $this->assertSame('Keepalive', $r['texto']);
        $this->assertLessThan(3000, $r['ms']);
    }

    public function test_ping_sin_respuesta_da_null(): void
    {
        // Un puerto UDP abierto que nunca contesta.
        $mudo = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $puerto = (int) substr(strrchr(stream_socket_get_name($mudo, false), ':'), 1);

        $inicio = microtime(true);
        $this->assertNull(PruebaLineaCampanas::pingSip('localhost', '127.0.0.1', $puerto));
        $this->assertLessThan(PruebaLineaCampanas::ESPERA_PING + 1, microtime(true) - $inicio);
        fclose($mudo);
    }
}
