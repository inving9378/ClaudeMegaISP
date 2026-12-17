<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * «Probar conexión» de la línea de Blaster (11-dic). Antes decía «Registrada con Servnet»
 * con un servidor que no existe, porque leía el estado del endpoint en ARI («online» sin
 * vigilarlo). Ahora cada paso sale de algo real. Sin base de datos: Asterisk, el DNS, el OPTIONS
 * y el intento de llamada se simulan (el intento se prueba aparte en IntentoLlamadaTest); el
 * OPTIONS se prueba contra un servidor UDP local.
 *
 * 14-dic (Irving): la línea de Blaster no depende de VoIP. El paso 4 ya no busca troncales: es un
 * intento de llamada de verdad que dice si el proveedor acepta la línea.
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
     * La línea cargada con su cuenta (outbound_auth servnet-auth). $lineaClave null = Asterisk no
     * tiene la cuenta de la línea (así queda cuando se guarda sin contraseña).
     */
    private static function central(bool $lineaCargada = true, string $lineaUsuario = self::USUARIO, ?string $lineaClave = self::CLAVE): array
    {
        return [
            'pjsip show endpoint servnet' => $lineaCargada
                ? " Endpoint:  servnet                                              Not in use    0 of inf\n     OutAuth:  servnet-auth/{$lineaUsuario}\n        Aor:  servnet-aor   1\n"
                    . " ParameterName                      : ParameterValue\n ==========================================================\n"
                    . " allow                              : (ulaw)\n outbound_auth                      : servnet-auth\n outbound_proxy                     : \n"
                : 'Unable to find object servnet.',
            'pjsip show auth servnet-auth' => $lineaClave === null
                ? 'Unable to find object servnet-auth.'
                : "     Auth:  servnet-auth/{$lineaUsuario}\n auth_type                : userpass\n password                 : {$lineaClave}\n realm                    : \n username                 : {$lineaUsuario}\n",
        ];
    }

    /** Lo que contesta el proveedor al intento (como Sip\IntentoLlamada::intentar). */
    private static function contesta(string $resultado, ?int $codigo, string $texto = '', bool $conCuenta = true, ?string $visto = '192.0.2.150', ?string $motivo = null): array
    {
        return ['resultado' => $resultado, 'codigo' => $codigo, 'texto' => $texto, 'con_cuenta' => $conCuenta,
            'visto_desde' => $visto, 'motivo' => $motivo, 'tecnico' => ['→ INVITE sip:0000000000@sip.proveedor.test:5060', "← {$codigo} {$texto}"]];
    }

    /** Lo que contesta el proveedor a la validación de la cuenta (como Sip\IntentoLlamada::validarCuenta). */
    private static function valida(string $resultado, ?int $codigo, string $texto = '', ?string $visto = '192.0.2.150', ?string $motivo = null): array
    {
        return ['resultado' => $resultado, 'codigo' => $codigo, 'texto' => $texto, 'visto_desde' => $visto, 'motivo' => $motivo,
            'tecnico' => ['→ REGISTER sip:sip.proveedor.test (Expires: 0)', "← {$codigo} {$texto}"]];
    }

    /** @var array<int, array> lo que recibió cada intento de llamada */
    private array $intentos = [];

    /** @var array<int, array> lo que recibió cada validación de la cuenta */
    private array $cuentas = [];

    private function prueba(array $salidas, array $dns = ['sip.proveedor.test' => ['10.0.0.5']], ?array $ping = ['codigo' => 200, 'texto' => 'OK', 'ms' => 4],
        bool $caido = false, array|\Throwable|null $intento = null, array|\Throwable|null $cuenta = null): PruebaLineaCampanas
    {
        $intento ??= self::contesta('aceptada', 404, 'Not Found');
        $cuenta ??= self::valida('aceptada', 200, 'OK');

        return new PruebaLineaCampanas(
            self::asterisk($salidas, $caido),
            fn (string $host) => $dns[$host] ?? [],
            fn () => $ping,
            function (...$datos) use ($intento) {
                $this->intentos[] = $datos;
                if ($intento instanceof \Throwable) {
                    throw $intento;
                }

                return $intento;
            },
            function (...$datos) use ($cuenta) {
                $this->cuentas[] = $datos;
                if ($cuenta instanceof \Throwable) {
                    throw $cuenta;
                }

                return $cuenta;
            },
        );
    }

    private static function pasos(array $r): array
    {
        return array_column($r['pasos'], 'ok', 'clave');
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

    public function test_con_contrasena_valida_la_cuenta_y_da_conexion_correcta(): void
    {
        $r = $this->prueba(self::central())->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, deUsuario: 'remitente', deDominio: 'dominio.test');

        $this->assertTrue($r['registrado']);
        $this->assertTrue($r['listo']);
        $this->assertFalse($r['sin_confirmar']);
        $this->assertSame('Conexión correcta', $r['titulo']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => true, 'entra' => true], self::pasos($r));
        $this->assertSame('El proveedor acepta el usuario y la contraseña', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('El proveedor acepta el usuario y la contraseña (te ve desde la IP 192.0.2.150)', $r['texto']);
        $this->assertStringContainsString('Sandbox', $r['texto'], 'que la llamada llegue se confirma llamando');
        $this->assertStringContainsString('Cuenta:   → REGISTER', $r['output']);
        $this->assertSame([], $this->intentos, 'con la cuenta validada no hace falta el intento de llamada');
    }

    /** La validación va con la cuenta que tiene Asterisk (la que de verdad usa la línea) y el dominio del remitente. */
    public function test_la_validacion_usa_la_cuenta_de_asterisk(): void
    {
        $this->prueba(self::central())->probar('sip.proveedor.test', 5070, self::USUARIO, clave: 'la-de-la-base', deUsuario: 'remitente', deDominio: 'dominio.test');

        $this->assertSame([['sip.proveedor.test', '10.0.0.5', 5070, self::USUARIO, self::CLAVE, 'dominio.test', null]], $this->cuentas,
            'la contraseña con que llama Asterisk, no la de la base');
    }

    /** El caso del 14-dic: con una contraseña mala, el proveedor la vuelve a pedir en la validación. */
    public function test_cuenta_rechazada_lo_dice(): void
    {
        $r = $this->prueba(self::central(), cuenta: self::valida('rechazada', 401, 'Unauthorized'))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['listo']);
        $this->assertSame('No va a poder llamar', $r['titulo']);
        $this->assertSame('El proveedor rechazó la cuenta', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('«401 Unauthorized»', $r['texto']);
        $this->assertStringContainsString('Revisa el usuario y la contraseña', $r['texto']);
        $this->assertSame([], $this->intentos);
    }

    public function test_cuenta_prohibida_lo_dice(): void
    {
        $r = $this->prueba(self::central(), cuenta: self::valida('rechazada', 403, 'Forbidden'))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['listo']);
        $this->assertSame('El proveedor rechazó la cuenta', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('«403 Forbidden»', $r['texto']);
        $this->assertStringContainsString('no deja usarla', $r['texto']);
    }

    public function test_si_no_se_puede_contestar_la_validacion_lo_dice(): void
    {
        $r = $this->prueba(self::central(), cuenta: self::valida('rechazada', 401, 'Unauthorized', motivo: 'pide otra cosa (solo digest MD5).'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertSame('No se pudo contestar al proveedor', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('digest MD5', $r['texto']);
    }

    public function test_si_no_contesta_la_validacion_no_pasa(): void
    {
        $r = $this->prueba(self::central(), cuenta: self::valida('sin_respuesta', null, visto: null))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['listo']);
        $this->assertFalse($r['sin_confirmar']);
        $this->assertSame('El proveedor no contestó', $r['pasos'][3]['titulo']);
        $this->assertSame([], $this->intentos);
    }

    /** Si el proveedor no valida cuentas con REGISTER (405, 404…), se cae al intento de llamada. */
    public function test_si_no_valida_cuentas_se_cae_al_intento(): void
    {
        $r = $this->prueba(self::central(), cuenta: self::valida('no_soporta', 405, 'Method Not Allowed'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: 'la-de-la-base', deUsuario: 'remitente', deDominio: 'dominio.test');

        $this->assertSame([['sip.proveedor.test', '10.0.0.5', 5060, 'remitente', 'dominio.test', self::USUARIO, self::CLAVE, null]], $this->intentos);
        $this->assertTrue($r['listo'], 'el intento buscó el número (404): aceptó la cuenta');
        $this->assertSame('El proveedor acepta la línea', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('con el usuario y la contraseña', $r['pasos'][3]['detalle']);
        $this->assertStringContainsString('aceptó la cuenta', $r['pasos'][3]['detalle']);
        $this->assertStringContainsString('Cuenta:   → REGISTER', $r['output']);
        $this->assertStringContainsString('Intento:  → INVITE', $r['output']);
    }

    /**
     * El caso del 14-dic con Servnet: después de la contraseña contesta 503 al número de ceros aunque
     * la contraseña esté MAL. Si no se pudo validar la cuenta, un 5xx no dice nada: «Sin confirmar».
     */
    public function test_en_el_intento_un_5xx_con_contrasena_queda_sin_confirmar(): void
    {
        foreach ([['no_paso', 503, 'Service unavailable'], ['sin_confirmar', 488, 'Not Acceptable Here']] as [$resultado, $codigo, $texto]) {
            $r = $this->prueba(self::central(), intento: self::contesta($resultado, $codigo, $texto), cuenta: self::valida('no_soporta', 405, 'Method Not Allowed'))
                ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

            $this->assertFalse($r['listo'], $resultado);
            $this->assertTrue($r['sin_confirmar']);
            $this->assertSame('Sin confirmar', $r['titulo']);
            $this->assertNull(self::pasos($r)['entra']);
            $this->assertStringContainsString("«{$codigo} {$texto}»", $r['texto']);
            $this->assertStringContainsString('Sandbox', $r['texto']);
        }
    }

    public function test_en_el_intento_la_cuenta_rechazada_lo_dice(): void
    {
        $r = $this->prueba(self::central(), intento: self::contesta('rechazada', 401, 'Unauthorized'), cuenta: self::valida('no_soporta', 405, 'Method Not Allowed'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['listo']);
        $this->assertSame('El proveedor rechazó la cuenta', $r['pasos'][3]['titulo']);
    }

    /** Sin contraseña que usar y el proveedor no la pide: no dice que aceptó una contraseña que no se mandó. */
    public function test_sin_contrasena_y_sin_que_la_pidan_no_habla_de_la_contrasena(): void
    {
        foreach ([['aceptada', 404, 'Not Found', true], ['no_paso', 503, 'Service Unavailable', null]] as [$resultado, $codigo, $texto, $listo]) {
            $r = $this->prueba(self::central(lineaClave: null), intento: self::contesta($resultado, $codigo, $texto, conCuenta: false))
                ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: '');

            $this->assertSame([], $this->cuentas);
            $this->assertSame($listo, self::pasos($r)['entra'], $resultado);
            $this->assertStringContainsString('el proveedor no pidió contraseña', $r['pasos'][3]['detalle']);
            $this->assertStringNotContainsString('con el usuario y la contraseña', $r['pasos'][3]['detalle']);
            $this->assertStringNotContainsString('aceptó la cuenta', $r['pasos'][3]['detalle']);
        }
    }

    /** Sin contraseña que usar (ni en Asterisk ni guardada) no hay qué validar: va el intento, que la pide. */
    public function test_sin_contrasena_que_usar_lo_dice(): void
    {
        $r = $this->prueba(self::central(lineaClave: null), intento: self::contesta('rechazada', 401, 'Unauthorized', conCuenta: false))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: '');

        $this->assertSame([], $this->cuentas);
        $this->assertSame('Falta la contraseña', $r['pasos'][3]['titulo']);
        $this->assertSame('', $this->intentos[0][6]);
    }

    public function test_si_la_validacion_truena_lo_dice(): void
    {
        $r = $this->prueba(self::central(), cuenta: new \RuntimeException('sin red'))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse(self::pasos($r)['entra']);
        $this->assertStringContainsString('sin red', $r['texto']);
    }

    /** Sin From User, el remitente del intento es la cuenta (como VoiceGateway). */
    public function test_sin_remitente_va_la_cuenta(): void
    {
        $this->prueba(self::central(), cuenta: self::valida('no_soporta', 405, 'Method Not Allowed'))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertSame(self::USUARIO, $this->intentos[0][3]);
    }

    /** Pedido de Irving (14-dic): la línea de Blaster por IP, sin contraseña (el servicio de identificador). */
    public function test_por_ip_si_no_pide_contrasena_reconoce_la_ip(): void
    {
        $asterisk = self::asterisk(self::centralPorIp());
        $intentos = [];
        $cuentas = [];
        $prueba = new PruebaLineaCampanas($asterisk, fn () => ['10.0.0.5'], fn () => ['codigo' => 200, 'texto' => 'Keepalive', 'ms' => 2],
            function (...$d) use (&$intentos) {
                $intentos[] = $d;

                return self::contesta('no_paso', 503, 'Service unavailable', conCuenta: false);
            },
            function (...$d) use (&$cuentas) {
                $cuentas[] = $d;

                return self::valida('aceptada', 200, 'OK');
            });

        $r = $prueba->probar('sip.proveedor.test', 5060, 'cuenta-sin-clave', porIp: true, clave: 'no-se-usa', deUsuario: 'cuenta-sin-clave');

        $this->assertTrue($r['listo'], 'por IP, un 5xx al número de ceros no dice nada: lo que cuenta es que no pidió contraseña');
        $this->assertSame('Conexión correcta', $r['titulo']);
        $this->assertSame('El proveedor reconoce la IP', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('la IP, sin contraseña', $r['texto']);
        $this->assertStringContainsString('«503 Service unavailable»', $r['pasos'][3]['detalle']);
        $this->assertSame([], $cuentas, 'por IP no se valida ninguna cuenta');
        $this->assertNull($intentos[0][5], 'por IP no se manda usuario');
        $this->assertNull($intentos[0][6], 'ni contraseña');
        $this->assertSame('cuenta-sin-clave', $intentos[0][3], 'la cuenta sí va de remitente');
        $this->assertNotContains('pjsip show auth servnet-auth', $asterisk->pedidos);
        $this->assertStringContainsString('sin cuenta (por IP)', $r['output']);
    }

    /** Si empieza a sonar, lo dice y no habla del número. */
    public function test_por_ip_si_empezo_a_sonar_lo_dice(): void
    {
        $r = $this->prueba(self::centralPorIp(), intento: self::contesta('aceptada', 183, 'Session Progress', conCuenta: false))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true);

        $this->assertTrue($r['listo']);
        $this->assertStringContainsString('Contestó «183 Session Progress» y se cortó en ese momento', $r['pasos'][3]['detalle']);
    }

    /** El caso de prod del 14-dic: «Probar conexión» decía «Lista» y cada llamada recibía 401. */
    public function test_por_ip_si_el_proveedor_pide_la_cuenta_no_reconoce_la_ip(): void
    {
        $r = $this->prueba(self::centralPorIp(), intento: self::contesta('rechazada', 401, 'Unauthorized', conCuenta: false))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertSame('No va a poder llamar', $r['titulo']);
        $this->assertFalse(self::pasos($r)['entra']);
        $this->assertSame('El proveedor no reconoce la IP', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('«401 Unauthorized»', $r['texto']);
        $this->assertStringContainsString('192.0.2.150', $r['texto'], 'dice desde qué IP lo ve el proveedor');
        $this->assertStringContainsString('autorice esa IP', $r['texto']);
        $this->assertStringNotContainsString('usa usuario y contraseña', $r['texto'], 'el servicio por IP no usa contraseña: no se aconseja');
    }

    public function test_por_ip_prohibida_y_sin_saldo_no_pasan(): void
    {
        $r = $this->prueba(self::centralPorIp(), intento: self::contesta('rechazada', 403, 'Forbidden', conCuenta: false))->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true);
        $this->assertSame('El proveedor rechazó la llamada', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('«403 Forbidden»', $r['texto']);

        $r = $this->prueba(self::centralPorIp(), intento: self::contesta('rechazada', 402, 'Payment Required', conCuenta: false))->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true);
        $this->assertSame('El proveedor no deja llamar', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('saldo', $r['texto']);
    }

    public function test_por_ip_si_el_proveedor_no_contesta_el_intento_no_pasa(): void
    {
        $r = $this->prueba(self::centralPorIp(), intento: self::contesta('sin_respuesta', null, conCuenta: false, visto: null))->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertSame('El proveedor no contestó el intento', $r['pasos'][3]['titulo']);
    }

    public function test_por_ip_si_el_intento_truena_lo_dice(): void
    {
        $r = $this->prueba(self::centralPorIp(), intento: new \RuntimeException('sin red'))->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true);

        $this->assertFalse(self::pasos($r)['entra']);
        $this->assertStringContainsString('sin red', $r['texto']);
    }

    // ---------------------------------------------------------------- proxy de salida (15-dic)

    /** La línea en Asterisk con su proxy de salida, como lo muestra `pjsip show endpoint`. */
    private static function conProxy(array $central, string $valor): array
    {
        $central['pjsip show endpoint servnet'] = str_replace(" outbound_proxy                     : \n",
            " outbound_proxy                     : {$valor}\n", $central['pjsip show endpoint servnet']);

        return $central;
    }

    /** Prueba con un OPTIONS que contesta según a quién: $contestan = hosts que contestan. */
    private function pruebaConProxy(array $central, array $contestan, ?array $intento = null, ?array $cuenta = null): PruebaLineaCampanas
    {
        $intento ??= self::contesta('aceptada', 404, 'Not Found');
        $cuenta ??= self::valida('aceptada', 200, 'OK');

        return new PruebaLineaCampanas(
            self::asterisk($central),
            fn (string $host) => ['sip.proveedor.test' => ['10.0.0.5'], 'proxy.proveedor.test' => ['10.0.0.9']][$host] ?? [],
            function (string $host, string $ip, int $puerto) use ($contestan) {
                $this->pings[] = [$host, $ip, $puerto];

                return in_array($host, $contestan, true) ? ['codigo' => 200, 'texto' => 'OK', 'ms' => 3] : null;
            },
            function (...$d) use ($intento) {
                $this->intentos[] = $d;

                return $intento;
            },
            function (...$d) use ($cuenta) {
                $this->cuentas[] = $d;

                return $cuenta;
            },
        );
    }

    /** @var array<int, array> a quién se le mandó OPTIONS */
    private array $pings = [];

    /** Servnet (15-dic): la llamada va al servidor de la cuenta pero sale por el proxy, que no autentica. */
    public function test_con_proxy_el_proxy_contesta_y_asterisk_lo_tiene(): void
    {
        $central = self::conProxy(self::central(), 'sip:Proxy.Proveedor.test:5060;lr');
        $r = $this->pruebaConProxy($central, ['sip.proveedor.test', 'proxy.proveedor.test'])
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: 'proxy.proveedor.test');

        $this->assertTrue($r['listo']);
        $this->assertSame('Conexión correcta', $r['titulo']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'proxy' => true, 'central' => true, 'entra' => true], self::pasos($r));
        $this->assertStringContainsString('y el proxy de salida contesta', $r['texto']);
        $this->assertContains(['proxy.proveedor.test', '10.0.0.9', 5060], $this->pings);
        $this->assertSame('10.0.0.5', $this->cuentas[0][1], 'la contraseña la valida el servidor de la cuenta, no el proxy');
        $this->assertStringContainsString('Proxy en Asterisk: proxy.proveedor.test:5060', $r['output']);
    }

    public function test_sin_proxy_no_hay_paso_de_proxy(): void
    {
        $r = $this->pruebaConProxy(self::central(), ['sip.proveedor.test'])->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertSame(['servidor', 'contesta', 'central', 'entra'], array_keys(self::pasos($r)));
        $this->assertTrue($r['listo']);
        $this->assertStringNotContainsString('proxy', $r['texto']);
    }

    public function test_proxy_que_no_contesta_no_pasa(): void
    {
        $central = self::conProxy(self::central(), 'sip:proxy.proveedor.test:5060;lr');
        $r = $this->pruebaConProxy($central, ['sip.proveedor.test'])
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: 'proxy.proveedor.test');

        $this->assertFalse($r['listo']);
        $this->assertSame('No va a poder llamar', $r['titulo']);
        $this->assertFalse(self::pasos($r)['proxy']);
        $this->assertSame('El proxy de salida no contesta', $r['pasos'][2]['titulo']);
        $this->assertStringContainsString('autorizada la IP', $r['texto']);
    }

    public function test_proxy_que_no_existe_o_mal_escrito_no_pasa(): void
    {
        // El que no existe se guardó cuando el DNS respondía: Asterisk lo tiene. El mal escrito nunca llega a Asterisk.
        $casos = [
            'no-existe.proveedor.test'    => ['El proxy de salida no existe', self::conProxy(self::central(), 'sip:no-existe.proveedor.test:5060;lr')],
            // Aunque Asterisk tenga otro proxy de antes: el aviso es el del proxy mal escrito, uno solo.
            'sip:proxy.proveedor.test;lr' => ['El proxy de salida no es válido', self::conProxy(self::central(), 'sip:otro.proveedor.test:5060;lr')],
        ];
        foreach ($casos as $proxy => [$titulo, $central]) {
            $r = $this->pruebaConProxy($central, ['sip.proveedor.test'])
                ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: $proxy);

            $this->assertFalse($r['listo'], $proxy);
            $this->assertSame($titulo, $r['pasos'][2]['titulo']);
            $this->assertTrue(self::pasos($r)['central'], 'el problema lo dice el paso del proxy, no el de Asterisk');
        }
    }

    public function test_asterisk_sin_el_proxy_pide_aplicar(): void
    {
        $r = $this->pruebaConProxy(self::central(), ['sip.proveedor.test', 'proxy.proveedor.test'])
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: 'proxy.proveedor.test');

        $this->assertFalse(self::pasos($r)['central']);
        $this->assertSame('Asterisk no tiene el proxy de salida', $r['pasos'][3]['titulo']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    public function test_asterisk_con_otro_puerto_de_proxy_pide_aplicar(): void
    {
        $central = self::conProxy(self::central(), 'sip:proxy.proveedor.test:5060;lr');
        $r = $this->pruebaConProxy($central, ['sip.proveedor.test', 'proxy.proveedor.test'])
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: 'proxy.proveedor.test:5080');

        $this->assertFalse(self::pasos($r)['central']);
        $this->assertContains(['proxy.proveedor.test', '10.0.0.9', 5080], $this->pings);
    }

    public function test_asterisk_con_un_proxy_que_ya_no_esta_pide_aplicar(): void
    {
        $central = self::conProxy(self::central(), 'sip:proxy.proveedor.test:5060;lr');
        $r = $this->pruebaConProxy($central, ['sip.proveedor.test'])->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse(self::pasos($r)['central']);
        $this->assertSame('Asterisk todavía manda por un proxy', $r['pasos'][2]['titulo']);
    }

    /** Por IP el intento sale por el proxy, dirigido al servidor (como Asterisk). */
    public function test_por_ip_con_proxy_el_intento_va_al_proxy(): void
    {
        $central = self::conProxy(self::centralPorIp(), 'sip:proxy.proveedor.test:5080;lr');
        $r = $this->pruebaConProxy($central, ['sip.proveedor.test', 'proxy.proveedor.test'], self::contesta('no_paso', 503, 'Service Unavailable', conCuenta: false))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true, proxy: 'proxy.proveedor.test:5080');

        $this->assertSame('sip.proveedor.test', $this->intentos[0][0], 'dirigido al servidor');
        $this->assertSame(['10.0.0.9', 5080], [$this->intentos[0][1], $this->intentos[0][2]], 'mandado al proxy');
        $this->assertSame([], $this->cuentas);
        $this->assertTrue($r['listo']);
    }

    /** Servnet: el proxy no autentica; si pide contraseña, es la del servidor de la cuenta. */
    public function test_por_ip_con_proxy_si_pide_contrasena_dice_que_va_con_cuenta(): void
    {
        $central = self::conProxy(self::centralPorIp(), 'sip:proxy.proveedor.test:5060;lr');
        $r = $this->pruebaConProxy($central, ['sip.proveedor.test', 'proxy.proveedor.test'], self::contesta('rechazada', 401, 'Unauthorized', conCuenta: false))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: true, proxy: 'proxy.proveedor.test');

        $this->assertFalse($r['listo']);
        $this->assertSame('El proveedor pide la contraseña', $r['pasos'][4]['titulo']);
        $this->assertStringContainsString('Elige «Con usuario y contraseña»', $r['texto']);
    }

    /** Con usuario y contraseña, si el servidor no valida cuentas, el intento también sale por el proxy. */
    public function test_con_contrasena_y_sin_validacion_el_intento_va_al_proxy(): void
    {
        $central = self::conProxy(self::central(), 'sip:proxy.proveedor.test:5060;lr');
        $this->pruebaConProxy($central, ['sip.proveedor.test', 'proxy.proveedor.test'], null, self::valida('no_soporta', 405, 'Method Not Allowed'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: 'proxy.proveedor.test');

        $this->assertSame('10.0.0.9', $this->intentos[0][1]);
        $this->assertSame(self::CLAVE, $this->intentos[0][6]);
    }

    public function test_lee_el_proxy_de_la_consola(): void
    {
        foreach ([" outbound_proxy  : sip:Proxy.Test:5080;lr\n" => 'proxy.test:5080', " outbound_proxy  : sip:proxy.test;lr\n" => 'proxy.test:5060',
            " outbound_proxy  : <sip:192.0.2.9:5060;lr>\n" => '192.0.2.9:5060', " outbound_proxy  : \n" => null, " allow : (ulaw)\n" => null] as $salida => $esperado) {
            $this->assertSame($esperado, PruebaLineaCampanas::proxyDeLinea($salida), $salida);
        }
    }

    public function test_el_intento_sale_por_la_ip_del_transporte_de_asterisk(): void
    {
        $conTransporte = function (string $bind) {
            $central = self::central();
            $central['pjsip show endpoint servnet'] .= " transport                          : transport-udp\n";
            $central['pjsip show transport transport-udp'] = " Transport:  transport-udp             udp      0      0  {$bind}\n\n bind                        : {$bind}\n external_media_address      : \n";

            return $central;
        };
        $casos = ['192.168.105.20:5060' => '192.168.105.20', '0.0.0.0:5060' => null, '[::]:5060' => null, '[fd00::5]:5060' => 'fd00::5', 'basura' => null];
        foreach ($casos as $bind => $origen) {
            $this->cuentas = [];
            $r = $this->prueba($conTransporte($bind))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

            $this->assertSame($origen, $this->cuentas[0][6], $bind);
            $this->assertStringContainsString('Sale por: ' . ($origen ?? 'la IP de la ruta'), $r['output']);
        }

        // Un transporte con un nombre raro no se le pregunta a Asterisk.
        $central = self::central();
        $central['pjsip show endpoint servnet'] .= " transport                          : x;y\n";
        $asterisk = self::asterisk($central);
        (new PruebaLineaCampanas($asterisk, fn () => ['10.0.0.5'], fn () => ['codigo' => 200, 'texto' => 'OK', 'ms' => 1],
            fn (...$d) => self::contesta('aceptada', 404, 'Not Found'), fn (...$d) => self::valida('aceptada', 200, 'OK')))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);
        $this->assertSame([], array_values(array_filter($asterisk->pedidos, fn ($p) => str_starts_with($p, 'pjsip show transport'))));
    }

    // ---------------------------------------------------------------- salir por la IP pública (17-dic)

    /** La línea por un transporte amarrado a una IP (la pública): $transporte y su bind. */
    private static function porTransporte(string $transporte, string $bind, ?array $central = null): array
    {
        $central ??= self::central();
        $central['pjsip show endpoint servnet'] .= " transport                          : {$transporte}\n";
        $central["pjsip show transport {$transporte}"] = " Transport:  {$transporte}             udp      0      0  {$bind}\n\n bind                        : {$bind}\n";

        return $central;
    }

    /** Los OPTIONS al proveedor y al proxy salen de la IP de la línea: el proveedor tiene que contestarle a esa. */
    public function test_los_pings_salen_por_la_ip_de_la_linea(): void
    {
        foreach ([['transport-externo', '192.0.2.50:5080', '192.0.2.50'], ['transport-udp', '0.0.0.0:5060', null]] as [$nombre, $bind, $origen]) {
            $pings = [];
            $central = self::porTransporte($nombre, $bind, self::conProxy(self::central(), 'sip:proxy.proveedor.test:5060;lr'));
            $r = (new PruebaLineaCampanas(self::asterisk($central),
                fn (string $host) => ['sip.proveedor.test' => ['10.0.0.5'], 'proxy.proveedor.test' => ['10.0.0.9']][$host] ?? [],
                function (string $host, string $ip, int $puerto, ?string $de = null) use (&$pings) {
                    $pings[] = [$host, $de];

                    return ['codigo' => 200, 'texto' => 'OK', 'ms' => 2];
                },
                fn (...$d) => self::contesta('aceptada', 404, 'Not Found'),
                function (...$d) {
                    $this->cuentas[] = $d;

                    return self::valida('aceptada', 200, 'OK');
                }))
                ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, proxy: 'proxy.proveedor.test', transporte: $nombre);

            $this->assertSame([['sip.proveedor.test', $origen], ['proxy.proveedor.test', $origen]], $pings, $bind);
            $this->assertSame($origen, end($this->cuentas)[6], 'la cuenta se valida desde la misma IP');
            $this->assertTrue($r['listo'], $bind);
        }
    }

    /** Asterisk tiene que tener la línea en el transporte de la IP elegida. */
    public function test_asterisk_tiene_que_salir_por_la_ip_elegida(): void
    {
        // Sin la línea «transport», Asterisk usa el general: vale para la IP privada.
        $r = $this->prueba(self::central())->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-udp');
        $this->assertTrue($r['listo']);
        $this->assertStringContainsString('Transporte: el general', $r['output']);

        $r = $this->prueba(self::porTransporte('transport-externo', '192.0.2.50:5080'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-externo');
        $this->assertTrue($r['listo']);
        $this->assertStringContainsString('Transporte: transport-externo (192.0.2.50)', $r['output']);

        foreach ([[self::porTransporte('transport-udp', '0.0.0.0:5060'), 'transport-externo'], [self::central(), 'transport-externo'],
            [self::porTransporte('transport-externo', '192.0.2.50:5080'), 'transport-udp']] as [$central, $esperado]) {
            $r = $this->prueba($central)->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: $esperado);

            $paso = collect($r['pasos'])->firstWhere('clave', 'central');
            $this->assertFalse($paso['ok'], $esperado);
            $this->assertSame('Asterisk no sale por la IP elegida', $paso['titulo']);
            $this->assertStringContainsString('Guardar y aplicar', $paso['detalle']);
            $this->assertFalse($r['listo']);
        }

        // Sin transporte esperado (quien no lo pide) no se compara.
        $r = $this->prueba(self::porTransporte('transport-externo', '192.0.2.50:5080'))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);
        $this->assertTrue($r['listo']);
        $this->assertStringNotContainsString('Transporte:', $r['output']);
    }

    /** Revisión 17-dic: la línea en el transporte de la IP pública, pero Asterisk no lo tiene levantado. */
    public function test_la_ip_publica_tiene_que_estar_levantada_en_asterisk(): void
    {
        $central = self::central();
        $central['pjsip show endpoint servnet'] .= " transport                          : transport-externo\n";

        $r = $this->prueba($central)->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-externo');

        $paso = collect($r['pasos'])->firstWhere('clave', 'central');
        $this->assertFalse($paso['ok']);
        $this->assertSame('Asterisk no tiene levantada la IP pública', $paso['titulo']);
        $this->assertStringContainsString('elige «IP privada»', $paso['detalle']);
        $this->assertFalse($r['listo']);
        $this->assertStringContainsString('Transporte: transport-externo', $r['output']);

        // La privada no necesita IP propia: el transporte general escucha en todas.
        $r = $this->prueba(self::porTransporte('transport-udp', '0.0.0.0:5060'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-udp');
        $this->assertTrue($r['listo']);
    }

    /** Revisión 17-dic: si la central perdió la IP pública, «Guardar y aplicar» no basta: dice que elija la privada. */
    public function test_sin_salir_por_la_publica_dice_que_elija_la_privada(): void
    {
        $r = $this->prueba(self::porTransporte('transport-udp', '0.0.0.0:5060'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-externo');
        $this->assertStringContainsString('ya no tiene IP pública, elige «IP privada»', collect($r['pasos'])->firstWhere('clave', 'central')['detalle']);

        $r = $this->prueba(self::porTransporte('transport-externo', '192.0.2.50:5080'))
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-udp');
        $this->assertStringNotContainsString('IP privada', collect($r['pasos'])->firstWhere('clave', 'central')['detalle']);
    }

    /** Si la línea va amarrada a una IP y el proveedor no contesta, dice cuál revisar. */
    public function test_si_el_proveedor_no_contesta_dice_por_que_ip_sale(): void
    {
        $r = $this->prueba(self::porTransporte('transport-externo', '192.0.2.50:5080'), ping: null)
            ->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE, transporte: 'transport-externo');
        $this->assertStringContainsString('sale por la IP 192.0.2.50: revisa que el proveedor la tenga autorizada', collect($r['pasos'])->firstWhere('clave', 'contesta')['detalle']);

        $r = $this->prueba(self::central(), ping: null)->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);
        $this->assertStringNotContainsString('sale por la IP', collect($r['pasos'])->firstWhere('clave', 'contesta')['detalle']);
    }

    /** Por UDP de verdad: el OPTIONS sale de la IP indicada (127.0.0.2, también del equipo) y no de la de la ruta. */
    public function test_el_ping_sale_por_la_ip_indicada(): void
    {
        foreach (['127.0.0.2' => '127.0.0.2', null => '127.0.0.1'] as $origen => $esperado) {
            $origen = $origen === '' ? null : $origen;
            $servidor = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
            $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);

            $pid = pcntl_fork();
            if ($pid === 0) {
                $leer = [$servidor];
                $n = null;
                $o = null;
                if (! stream_select($leer, $n, $o, 3)) {
                    exit(2);
                }
                $pedido = stream_socket_recvfrom($servidor, 65535, 0, $de);
                preg_match('/^Call-ID: *(\S+)/mi', $pedido, $m);
                stream_socket_sendto($servidor, "SIP/2.0 200 OK\r\nCall-ID: {$m[1]}\r\nContent-Length: 0\r\n\r\n", 0, $de);
                exit(str_starts_with($de, $esperado . ':') ? 0 : 1);
            }

            $r = PruebaLineaCampanas::pingSip('localhost', '127.0.0.1', $puerto, $origen);
            pcntl_waitpid($pid, $estado);
            fclose($servidor);

            $this->assertSame(200, $r['codigo'] ?? null, (string) $origen);
            $this->assertSame(0, pcntl_wexitstatus($estado), 'salió de otra IP: ' . $origen);
        }

        // Una IP que no es de este equipo no sirve para salir: no contesta (no sale por otra).
        $this->assertNull(PruebaLineaCampanas::pingSip('localhost', '127.0.0.1', 9, '192.0.2.77'));
    }

    /** El reclamo de Irving (14-dic): nada de esto depende de VoIP. Ningún caso lo menciona ni lo consulta. */
    public function test_nada_menciona_ni_consulta_voip(): void
    {
        $casos = [
            // [Asterisk, intento de llamada, validación de la cuenta, por IP]
            [self::central(), self::contesta('aceptada', 404, 'Not Found'), self::valida('aceptada', 200, 'OK'), false],
            [self::central(), self::contesta('no_paso', 500, 'Service Unavailable'), self::valida('no_soporta', 405, 'Method Not Allowed'), false],
            [self::central(), self::contesta('rechazada', 401, 'Unauthorized'), self::valida('rechazada', 401, 'Unauthorized'), false],
            [self::central(), self::contesta('rechazada', 401, 'Unauthorized'), self::valida('rechazada', 403, 'Forbidden'), false],
            [self::central(), self::contesta('rechazada', 401, 'Unauthorized'), self::valida('no_soporta', 404, 'Not Found'), false],
            [self::central(lineaUsuario: 'otra'), self::contesta('rechazada', 403, 'Forbidden'), self::valida('no_soporta', 405, 'x'), false],
            [self::central(lineaClave: null), self::contesta('rechazada', 401, 'Unauthorized', conCuenta: false), self::valida('sin_respuesta', null), false],
            [self::central(lineaCargada: false), self::contesta('aceptada', 404, 'Not Found'), self::valida('aceptada', 200, 'OK'), false],
            [self::central(lineaClave: ''), self::contesta('sin_confirmar', 488, 'Not Acceptable Here'), self::valida('no_soporta', 405, 'x'), false],
            [self::central(), self::contesta('sin_respuesta', null, conCuenta: false, visto: null), self::valida('no_soporta', 405, 'x'), false],
            [self::centralPorIp(), self::contesta('no_paso', 503, 'Service Unavailable', conCuenta: false), self::valida('aceptada', 200, 'OK'), true],
            [self::centralPorIp(), self::contesta('rechazada', 401, 'Unauthorized', conCuenta: false), self::valida('aceptada', 200, 'OK'), true],
            [self::centralPorIp(conCuenta: true), self::contesta('aceptada', 404, 'Not Found', conCuenta: false), self::valida('aceptada', 200, 'OK'), true],
        ];
        foreach ($casos as [$central, $intento, $cuenta, $porIp]) {
            $asterisk = self::asterisk($central);
            $r = (new PruebaLineaCampanas($asterisk, fn () => ['10.0.0.5'], fn () => ['codigo' => 200, 'texto' => 'OK', 'ms' => 1], fn () => $intento, fn () => $cuenta))
                ->probar('sip.proveedor.test', 5060, self::USUARIO, porIp: $porIp, clave: self::CLAVE);
            $todo = $r['titulo'] . $r['texto'] . $r['output'] . json_encode($r['pasos'], JSON_UNESCAPED_UNICODE);   // lo que se lee en pantalla

            $this->assertDoesNotMatchRegularExpression('/VoIP|Troncal|troncal|registrad/u', $todo);
            $this->assertNotContains('pjsip show registrations', $asterisk->pedidos);
        }
    }

    public function test_la_contrasena_no_sale_en_la_respuesta(): void
    {
        $r = $this->prueba(self::central())->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertStringNotContainsString(self::CLAVE, json_encode($r));
    }

    public function test_por_ip_con_la_linea_aun_con_cuenta_pide_aplicar(): void
    {
        $r = $this->prueba(self::centralPorIp(conCuenta: true))->probar('sip.proveedor.test', 5060, '', porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertFalse(self::pasos($r)['central']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    public function test_por_ip_con_asterisk_caido_no_esta_lista(): void
    {
        $r = $this->prueba(self::centralPorIp(), caido: true)->probar('sip.proveedor.test', 5060, '', porIp: true);

        $this->assertFalse($r['listo']);
        $this->assertFalse(self::pasos($r)['central']);
    }

    /** El caso del 11-dic: «sip-proxy-02.serv.net.» (sin el «mx») salía «Registrada con Servnet». */
    public function test_servidor_que_no_existe_no_pasa_ni_intenta(): void
    {
        $r = $this->prueba(self::central())->probar('sip.proveedor.', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['registrado']);
        $this->assertSame(['servidor' => false, 'contesta' => null, 'central' => true, 'entra' => null], self::pasos($r));
        $this->assertStringContainsString('No se encuentra «sip.proveedor.»', $r['texto']);
        $this->assertSame([], $this->intentos);
    }

    public function test_proveedor_que_no_contesta_no_pasa_ni_intenta(): void
    {
        $r = $this->prueba(self::central(), ping: null)->probar('sip.proveedor.test', 5099, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['registrado']);
        $this->assertFalse(self::pasos($r)['contesta']);
        $this->assertNull(self::pasos($r)['entra']);
        $this->assertStringContainsString('sip.proveedor.test:5099 no contestó', $r['texto']);
        $this->assertSame([], $this->intentos);
    }

    public function test_una_ip_no_necesita_dns(): void
    {
        $r = $this->prueba(self::central(), dns: [])->probar('10.0.0.5', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertTrue(self::pasos($r)['servidor']);
        $this->assertTrue($r['registrado']);
    }

    public function test_linea_que_asterisk_no_tiene_no_pasa(): void
    {
        $r = $this->prueba(self::central(lineaCargada: false))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['registrado']);
        $this->assertFalse(self::pasos($r)['central']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    /** Asterisk caído: el intento sale igual (no depende de Asterisk), con la contraseña de la base. */
    public function test_asterisk_caido_lo_dice_y_valida_la_cuenta_guardada(): void
    {
        $r = $this->prueba([], caido: true)->probar('sip.proveedor.test', 5060, self::USUARIO, clave: 'la-de-la-base');

        $this->assertFalse($r['registrado']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => false, 'entra' => true], self::pasos($r));
        $this->assertStringContainsString('No se pudo preguntar a Asterisk', $r['texto']);
        $this->assertSame([self::USUARIO, 'la-de-la-base'], array_slice($this->cuentas[0], 3, 2));
    }

    /**
     * El caso del 11-dic en dev: se guardó sin escribir la contraseña (la guardada no se podía
     * leer), Asterisk recibió la cuenta sin contraseña y ni la cargó. Antes la prueba no lo veía.
     */
    public function test_linea_sin_cuenta_en_asterisk_no_pasa(): void
    {
        $r = $this->prueba(self::central(lineaClave: null))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['registrado']);
        $this->assertSame(['servidor' => true, 'contesta' => true, 'central' => false, 'entra' => true], self::pasos($r));
        $this->assertSame('Asterisk no tiene la cuenta de la línea', $r['pasos'][2]['titulo']);
        $this->assertStringContainsString('Escribe la contraseña y pulsa «Guardar y aplicar»', $r['texto']);
    }

    public function test_linea_con_contrasena_vacia_no_pasa(): void
    {
        $r = $this->prueba(self::central(lineaClave: ''))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['registrado']);
        $this->assertSame('La línea no tiene contraseña', $r['pasos'][2]['titulo']);
    }

    public function test_linea_con_otra_cuenta_pide_aplicar(): void
    {
        // Guardado en la base, pero Asterisk sigue con la cuenta anterior.
        $r = $this->prueba(self::central(lineaUsuario: 'otra'))->probar('sip.proveedor.test', 5060, self::USUARIO, clave: self::CLAVE);

        $this->assertFalse($r['registrado']);
        $this->assertSame('Asterisk tiene otra cuenta', $r['pasos'][2]['titulo']);
        $this->assertStringContainsString('Guardar y aplicar', $r['texto']);
    }

    public function test_lee_la_auth_de_la_consola(): void
    {
        $this->assertSame(['usuario' => self::USUARIO, 'password' => self::CLAVE], PruebaLineaCampanas::leerAuth(self::central()['pjsip show auth servnet-auth']));
        $this->assertSame(['usuario' => null, 'password' => null], PruebaLineaCampanas::leerAuth('Unable to find object x.'));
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
