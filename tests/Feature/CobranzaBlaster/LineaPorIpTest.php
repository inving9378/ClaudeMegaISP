<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Core\Voice\AmiClient;
use App\Modules\Core\Voice\VoiceGateway;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * 14-dic (Irving): la línea de Campañas por IP, sin contraseña. El alta en Asterisk no lleva cuenta
 * (ni outbound_auth): sale por la IP privada y el NAT la lleva a la IP que reconoce el proveedor. Volver a usuario y contraseña la pone
 * de nuevo.
 *
 * Las tablas de Asterisk son TEMPORARY en la base de pruebas (nunca la central de dev) y el AMI es de
 * prueba: si se le llamara, la prueba falla. Host y cuenta sintéticos.
 */
class LineaPorIpTest extends TestCase
{
    use CreatesApplication;

    private const TABLAS = [
        'ps_auths'           => 'id VARCHAR(40) PRIMARY KEY, auth_type VARCHAR(20), username VARCHAR(80), password VARCHAR(80)',
        'ps_aors'            => 'id VARCHAR(40) PRIMARY KEY, contact VARCHAR(200), max_contacts INT, qualify_frequency INT',
        'ps_endpoints'       => 'id VARCHAR(40) PRIMARY KEY, transport VARCHAR(40), media_address VARCHAR(40), bind_rtp_to_media_address VARCHAR(5), aors VARCHAR(200), outbound_auth VARCHAR(40), '
            . 'context VARCHAR(40), disallow VARCHAR(200), allow VARCHAR(200), direct_media VARCHAR(5), from_user VARCHAR(80), '
            . 'from_domain VARCHAR(80), outbound_proxy VARCHAR(255), send_pai VARCHAR(5), callerid VARCHAR(80), identify_by VARCHAR(40)',
        'ps_registrations'   => 'id VARCHAR(40) PRIMARY KEY',
        'ps_endpoint_id_ips' => 'id VARCHAR(40) PRIMARY KEY, endpoint VARCHAR(40), `match` VARCHAR(200)',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        foreach (self::TABLAS as $tabla => $columnas) {
            DB::connection('asterisk_rt')->statement("CREATE TEMPORARY TABLE {$tabla} ({$columnas})");
        }
        config([
            'voip.trunk_endpoint_id' => 'linea-prueba', 'voip.trunk_auth_id' => 'linea-prueba-auth',
            'voip.trunk_aor_id' => 'linea-prueba', 'voip.trunk_context' => 'from-prueba',
            'voip.reserved_trunk_ids' => [], 'voip.reserved_extension_range' => [0, -1],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::TABLAS) as $tabla) {
            DB::connection('asterisk_rt')->statement("DROP TEMPORARY TABLE IF EXISTS {$tabla}");
        }
        parent::tearDown();
    }

    private function alta(array $cfg): array
    {
        $gateway = new VoiceGateway(new class extends AmiClient {
            public function __construct()
            {
            }

            public function action(string $action, bool $readAll = false): string
            {
                throw new \LogicException('Esta prueba no habla con Asterisk.');
            }
        });

        return $gateway->configureTrunk($cfg + ['host' => '192.0.2.30', 'port' => 5060, 'callerid_nombre' => 'Prueba']);
    }

    private function rt()
    {
        return DB::connection('asterisk_rt');
    }

    /**
     * 15-dic (Servnet): proxy de salida. Asterisk manda la llamada al proxy con «Route: <sip:proxy;lr>».
     * En las tablas realtime el «;» separa valores: va como «^3B», que Asterisk lee como «;».
     */
    public function test_proxy_de_salida_va_con_lr(): void
    {
        foreach (['Proxy.Prueba.test' => 'sip:Proxy.Prueba.test:5060^3Blr', '192.0.2.40:5080' => 'sip:192.0.2.40:5080^3Blr'] as $proxy => $esperado) {
            $r = $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'outbound_proxy' => $proxy]);

            $this->assertSame([], $r['warnings']);
            $this->assertSame($esperado, $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('outbound_proxy'));
            $this->assertSame('sip:192.0.2.30:5060', $this->rt()->table('ps_aors')->where('id', 'linea-prueba')->value('contact'), 'la llamada sigue dirigida al servidor');
        }
    }

    public function test_sin_proxy_lo_quita(): void
    {
        $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'outbound_proxy' => '192.0.2.40']);
        $this->assertNotNull($this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('outbound_proxy'));
        $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'outbound_proxy' => '  ']);

        $this->assertNull($this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('outbound_proxy'));
    }

    /**
     * 17-dic (Irving): «Salir por» la IP pública. Solo cambia la IP: sigue con la cuenta de la troncal y
     * por el proxy. La señalización por el transporte amarrado a esa IP y el audio desde la misma IP.
     */
    public function test_por_la_ip_publica_sale_por_su_transporte_con_la_cuenta_y_el_proxy(): void
    {
        $r = $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'outbound_proxy' => '192.0.2.40',
            'transporte' => 'transport-externo', 'ip_salida' => '192.0.2.50']);

        $this->assertSame([], $r['warnings']);
        $e = $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->first();
        $this->assertSame('transport-externo', $e->transport);
        $this->assertSame('192.0.2.50', $e->media_address);
        $this->assertSame('yes', $e->bind_rtp_to_media_address);
        $this->assertSame('linea-prueba-auth', $e->outbound_auth, 'se sigue autenticando con la cuenta');
        $this->assertSame('sip:192.0.2.40:5060^3Blr', $e->outbound_proxy, 'sigue saliendo por el proxy');
        $this->assertSame('sip:192.0.2.30:5060', $this->rt()->table('ps_aors')->where('id', 'linea-prueba')->value('contact'), 'la llamada sigue dirigida al servidor');
    }

    public function test_volver_a_la_ip_privada_lo_limpia(): void
    {
        $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'transporte' => 'transport-externo', 'ip_salida' => '192.0.2.50']);
        $r = $this->alta(['username' => 'cuenta', 'secret' => 'clave']);

        $this->assertSame([], $r['warnings']);
        $e = $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->first();
        $this->assertSame('transport-udp', $e->transport);
        $this->assertNull($e->media_address);
        $this->assertNull($e->bind_rtp_to_media_address);
    }

    /** Sin una IP pública válida (o con un transporte con caracteres raros) sale por la privada y lo avisa. */
    public function test_una_salida_invalida_sale_por_la_privada(): void
    {
        foreach ([['transport-externo', null], ['transport-externo', ''], ['transport-externo', 'basura'], ['transport-externo', 'fd00::5'],
            ['x;y', '192.0.2.50'], ["transport-externo\nX", '192.0.2.50']] as [$transporte, $ip]) {
            $r = $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'transporte' => $transporte, 'ip_salida' => $ip]);

            $e = $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->first();
            $caso = json_encode([$transporte, $ip]);
            $this->assertSame('transport-udp', $e->transport, $caso);
            $this->assertNull($e->media_address, $caso);
            $this->assertNull($e->bind_rtp_to_media_address, $caso);
            $this->assertStringContainsString('salen por la IP privada', implode(' ', $r['warnings']), $caso);
        }
    }

    public function test_un_proxy_invalido_no_llega_a_asterisk(): void
    {
        foreach (['sip:192.0.2.40;lr', "192.0.2.40\nX: y", 'proxy;lr', '192.0.2.40:0'] as $proxy) {
            $r = $this->alta(['username' => 'cuenta', 'secret' => 'clave', 'outbound_proxy' => $proxy]);

            $this->assertNull($this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('outbound_proxy'), json_encode($proxy));
            $this->assertStringContainsString('proxy de salida no es válido', implode(' ', $r['warnings']));
        }
    }

    public function test_por_ip_la_linea_no_lleva_cuenta(): void
    {
        // Antes tenía cuenta con contraseña: se quita.
        $this->alta(['username' => 'cuenta-prueba', 'secret' => 'clave-vieja']);
        $this->assertSame('linea-prueba-auth', $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('outbound_auth'));

        $r = $this->alta(['username' => 'cuenta-prueba', 'secret' => '', 'por_ip' => true]);

        $this->assertTrue($r['ok']);
        $this->assertSame(0, $this->rt()->table('ps_auths')->count(), 'sin cuenta: ni la de antes');
        $endpoint = $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->first();
        $this->assertNull($endpoint->outbound_auth);
        $this->assertSame('ip', $endpoint->identify_by);
        $this->assertSame('192.0.2.30', $this->rt()->table('ps_endpoint_id_ips')->where('id', 'linea-prueba')->value('match'),
            'lo que entra del proveedor se sigue reconociendo por su IP');
        $this->assertSame('sip:192.0.2.30:5060', $this->rt()->table('ps_aors')->where('id', 'linea-prueba')->value('contact'));
        $this->assertSame(0, $this->rt()->table('ps_registrations')->count());
    }

    public function test_volver_a_contrasena_pone_otra_vez_la_cuenta(): void
    {
        $this->alta(['username' => 'cuenta-prueba', 'secret' => '', 'por_ip' => true]);

        $this->alta(['username' => 'cuenta-prueba', 'secret' => 'clave-nueva']);

        $auth = $this->rt()->table('ps_auths')->where('id', 'linea-prueba-auth')->first();
        $this->assertSame('cuenta-prueba', $auth->username);
        $this->assertSame('clave-nueva', $auth->password);
        $this->assertSame('linea-prueba-auth', $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('outbound_auth'));
    }

    /**
     * 14-dic (Irving): «mándale no solo el número del identificador, también el SIP». Sin «From User»
     * el remitente de cada llamada era «asterisk» y Servnet no reconocía la línea. Ahora va la cuenta;
     * el número que se muestra, en P-Asserted-Identity.
     */
    public function test_el_remitente_de_la_llamada_es_la_cuenta_y_el_numero_va_aparte(): void
    {
        $this->alta(['username' => 'cuenta-prueba', 'secret' => '', 'por_ip' => true, 'fromdomain' => 'sip.proveedor.test', 'callerid_numero' => '5500000000']);

        $endpoint = $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->first();
        $this->assertSame('cuenta-prueba', $endpoint->from_user);
        $this->assertSame('sip.proveedor.test', $endpoint->from_domain);
        $this->assertSame('yes', $endpoint->send_pai, 'el número que se muestra viaja en P-Asserted-Identity');
        $this->assertStringContainsString('5500000000', $endpoint->callerid);
    }

    /** 14-dic (Irving): el número lo pone Servnet y cambia por llamada. Sin número fijo no va P-Asserted-Identity. */
    public function test_sin_numero_fijo_no_se_manda_p_asserted_identity(): void
    {
        foreach ([null, '', '  '] as $numero) {
            $this->alta(['username' => 'cuenta-prueba', 'secret' => '', 'por_ip' => true, 'callerid_numero' => $numero]);

            $endpoint = $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->first();
            $this->assertSame('no', $endpoint->send_pai, var_export($numero, true));
            $this->assertSame('cuenta-prueba', $endpoint->from_user, 'la cuenta sí va');
        }
    }

    public function test_un_from_user_escrito_gana_a_la_cuenta(): void
    {
        $this->alta(['username' => 'cuenta-prueba', 'secret' => 'clave', 'fromuser' => ' otro-remitente ']);

        $this->assertSame('otro-remitente', $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('from_user'));
    }

    /** Asterisk descarta la línea entera con un From inválido; se llama sin remitente y se avisa. */
    public function test_un_remitente_con_caracteres_invalidos_no_rompe_la_linea(): void
    {
        foreach (['cuenta@prueba', 'cuenta#1'] as $cuenta) {
            $r = $this->alta(['username' => $cuenta, 'secret' => 'clave']);

            $this->assertTrue($r['ok']);
            $this->assertNull($this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('from_user'), $cuenta);
            $this->assertStringContainsString('no pueden ir como remitente', implode(' ', $r['warnings']), $cuenta);
        }
        $r = $this->alta(['username' => "cuenta-1.a_b~c%d!e\$f&g'h(i)j*k+l,m;n=o:p", 'secret' => 'clave']);
        $this->assertSame("cuenta-1.a_b~c%d!e\$f&g'h(i)j*k+l,m;n=o:p", $this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('from_user'),
            'lo que Asterisk sí acepta pasa tal cual');
        $this->assertSame([], array_values(array_filter($r['warnings'], fn ($w) => str_contains($w, 'remitente'))));
    }

    public function test_sin_cuenta_ni_from_user_no_inventa_remitente(): void
    {
        $this->alta(['username' => '', 'secret' => '', 'por_ip' => true, 'fromuser' => '']);

        $this->assertNull($this->rt()->table('ps_endpoints')->where('id', 'linea-prueba')->value('from_user'));
    }
}
