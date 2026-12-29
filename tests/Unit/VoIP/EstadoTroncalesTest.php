<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\AtaquesSip;
use App\Modules\Addons\VoIP\Services\EstadoTroncales;
use App\Modules\Addons\VoIP\Services\LogAsterisk;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Config\Repository as Config;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Estado real de las troncales (3-dic): el ataque SIP dejaba a Asterisk sin contestar las
 * acciones AMI y la pantalla decía «Sin bloque en Asterisk» o «Provisionada» sin serlo.
 * Sin base de datos: Asterisk y su log se simulan.
 */
class EstadoTroncalesTest extends TestCase
{
    private array $temporales = [];

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container();
        $app->instance('cache', new Repository(new ArrayStore()));
        $app->instance('date', new DateFactory());
        $app->instance('log', new NullLogger());
        $app->instance('config', new Config([]));
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporales as $f) {
            @unlink($f);
        }
        Facade::clearResolvedInstances();
        Container::setInstance(null);
        parent::tearDown();
    }

    /** Línea del log de Asterisk con la hora de hace $segundos (formato «[Dec  3 14:08:49]»). */
    private static function hora(int $haceSegundos, int $desfase = 0): string
    {
        $t = time() - $haceSegundos + $desfase;

        return '[' . date('M', $t) . ' ' . str_pad(date('j', $t), 2, ' ', STR_PAD_LEFT) . ' ' . date('H:i:s', $t) . ']';
    }

    private function log(array $lineas): string
    {
        $f = tempnam(sys_get_temp_dir(), 'astlog');
        file_put_contents($f, implode("\n", $lineas) . "\n");
        touch($f, time());
        $this->temporales[] = $f;

        return $f;
    }

    private static function ami(array $respuestas = [], ?string $registros = null, bool $caida = false): AmiClient
    {
        return new class ($respuestas, $registros, $caida) extends AmiClient {
            public array $pedidas = [];

            public function __construct(private array $respuestas, private ?string $registros, private bool $caida) {}

            public function send(string $actionName, array $params = [], bool $readAll = false): string
            {
                $this->pedidas[] = $actionName;
                if ($actionName === 'Command') {
                    if ($this->caida) {
                        throw new \RuntimeException('No se pudo conectar al AMI');
                    }

                    return "Response: Success\r\n" . implode('', array_map(fn ($l) => "Output: {$l}\r\n", explode("\n", (string) $this->registros)));
                }

                return array_shift($this->respuestas) ?? '';
            }
        };
    }

    private static function troncal(int $id, array $datos = []): Troncal
    {
        // Sin base de datos el modelo no sabe el formato de fecha: se le da.
        return (new Troncal())->setDateFormat('Y-m-d H:i:s')->forceFill($datos + [
            'id' => $id, 'nombre' => "T{$id}", 'tipo' => 'registro', 'activo' => true,
            'host' => "sip{$id}.proveedor.example", 'usuario' => "u{$id}", 'provisionado_at' => null,
        ]);
    }

    private const REGISTROS = <<<'TXT'

 <Registration/ServerURI..............................>  <Auth....................>  <Status.......>
==========================================================================================

 trunk_reg_5/sip:sip5.proveedor.example                  trunk_5_auth                Registered        (exp. 541s)
 trunk_reg_8/sip:sip8.proveedor.example                  trunk_8_auth                Unregistered      (exp. 22s ago)
 trunk_reg_9/sip:sip9.proveedor.example                  trunk_9_auth                Unregistered
 trunk_reg_10/sip:sip10.proveedor.example                trunk_10_auth               Rejected

Objects found: 4
TXT;

    public function test_lee_la_consola_de_registros(): void
    {
        $r = EstadoTroncales::leerRegistraciones(self::REGISTROS);

        $this->assertSame(['trunk_reg_5', 'trunk_reg_8', 'trunk_reg_9', 'trunk_reg_10'], array_keys($r));
        $this->assertSame(['estado' => 'Registered', 'servidor' => 'sip:sip5.proveedor.example', 'vence_en' => 541, 'vencio_hace' => null], $r['trunk_reg_5']);
        $this->assertSame('Unregistered', $r['trunk_reg_8']['estado']);
        $this->assertSame('Rejected', $r['trunk_reg_10']['estado']);

        // 29-dic: «exp. 22s ago» = le tocaba registrarse hace 22 s; no es «vence en 22 s».
        $this->assertNull($r['trunk_reg_8']['vence_en']);
        $this->assertSame(22, $r['trunk_reg_8']['vencio_hace']);
        $this->assertNull($r['trunk_reg_9']['vence_en']);
        $this->assertNull($r['trunk_reg_9']['vencio_hace'], 'sin tiempo en la consola');
    }

    /**
     * 29-dic: se corrige la contraseña de una troncal rechazada y se guarda. Mientras Asterisk hace el
     * intento nuevo, la pantalla seguía mostrando el rechazo de antes («No registra… lo vuelve a
     * intentar cada minuto»), como si el cambio no hubiera servido.
     */
    public function test_un_fallo_anterior_a_la_ultima_vez_que_se_aplico_la_troncal_no_cuenta(): void
    {
        $log = $this->log([
            self::hora(30) . " WARNING[1946] res_pjsip_outbound_registration.c: No response received from 'sip:192.0.2.9' on registration attempt to 'sip:u8@sip8.proveedor.example', retrying in '60'",
            self::hora(0) . " NOTICE[1] otra cosa",
        ]);
        $estado = fn (?int $aplicadaHace) => (new EstadoTroncales(self::ami([], self::REGISTROS), $log))->de([
            self::troncal(8, ['provisionado_at' => $aplicadaHace === null ? null : date('Y-m-d H:i:s', time() - $aplicadaHace)]),
        ])[8];

        $this->assertSame('registrando', $estado(5)['estado'], 'se aplicó hace 5 s: el fallo de hace 30 s es de lo que tenía antes');
        $this->assertStringContainsString('pidiendo el registro', $estado(5)['detalle']);

        $despues = $estado(120);
        $this->assertSame('rechazada', $despues['estado'], 'el fallo es posterior a la última vez que se aplicó');
        $this->assertStringContainsString('no contesta', $despues['detalle']);

        $this->assertSame('rechazada', $estado(null)['estado'], 'sin fecha de aplicación cuenta como siempre');
    }

    public function test_traduce_el_motivo_del_log(): void
    {
        $base = "[Dec  3 14:37:39] WARNING[1946] res_pjsip_outbound_registration.c: ";

        $this->assertStringContainsString('no contesta', EstadoTroncales::traducirMotivo($base . "No response received from 'sip:192.0.2.9' on registration attempt to 'sip:u1@sip1.proveedor.example', retrying in '60'"));
        $this->assertStringContainsString('usuario o la contraseña (código 401)', EstadoTroncales::traducirMotivo($base . "Fatal response '401' received from 'sip:192.0.2.9' on registration attempt"));
        $this->assertStringContainsString('código 404', EstadoTroncales::traducirMotivo($base . "Fatal response '404' received"));
        $this->assertStringContainsString('fallando (código 503)', EstadoTroncales::traducirMotivo($base . "Temporal response '503' received"));
        $this->assertStringStartsWith('Asterisk reportó:', EstadoTroncales::traducirMotivo($base . 'algo raro'));
    }

    public function test_la_hora_del_log_se_mide_contra_su_ultima_linea(): void
    {
        // Asterisk con otra zona horaria (una hora adelante): lo que cuenta es la distancia a la última línea.
        $f = $this->log([self::hora(90, 3600) . ' NOTICE vieja', self::hora(0, 3600) . ' NOTICE nueva']);
        $log = LogAsterisk::cola(1024 * 1024, null, $f);

        $this->assertTrue($log->leido);
        $this->assertEqualsWithDelta(90, $log->hace($log->lineas[0]), 3);
        $this->assertEqualsWithDelta(0, $log->hace($log->lineas[1]), 3);
        $this->assertNull($log->hace('sin hora'));
    }

    public function test_cuenta_el_ataque_del_ultimo_minuto(): void
    {
        $ataque = fn (string $ip, int $hace) => self::hora($hace) . " NOTICE[1948] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '\"82\" <sip:82@192.0.2.1>' failed for '{$ip}:5204' (callid: 1) - No matching endpoint found";
        $lineas = [];
        for ($i = 0; $i < 50; $i++) {
            $lineas[] = $ataque('203.0.113.5', 150); // de hace más de un minuto: no cuenta
        }
        for ($i = 0; $i < 400; $i++) {
            $lineas[] = $ataque('203.0.113.77', 20);
        }
        for ($i = 0; $i < 5; $i++) {
            $lineas[] = $ataque('198.51.100.3', 10);
        }

        $r = (new AtaquesSip())->resumen($this->log($lineas));

        $this->assertTrue($r['leido']);
        $this->assertSame(405, $r['por_minuto']);
        $this->assertTrue($r['ataque']);
        $this->assertSame(['ip' => '203.0.113.77', 'intentos' => 400], $r['ips'][0]);
        $this->assertSame(['ip' => '198.51.100.3', 'intentos' => 5], $r['ips'][1]);
    }

    public function test_un_telefono_mal_configurado_no_es_ataque(): void
    {
        $lineas = [];
        for ($i = 0; $i < 6; $i++) {
            $lineas[] = self::hora(5) . " NOTICE[1948] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '<sip:1001@192.168.105.11>' failed for '192.168.105.40:5060' (callid: 2) - Failed to authenticate";
        }
        $r = (new AtaquesSip())->resumen($this->log($lineas));

        $this->assertSame(6, $r['por_minuto']);
        $this->assertFalse($r['ataque']);
    }

    public function test_recargar_distingue_hecho_ocupado_aplicando_y_error(): void
    {
        $ok = "Response: Success\r\nMessage: Module Reloaded\r\n";
        $ocupado = "Response: Error\r\nMessage: A reload is in progress\r\n";

        $this->assertSame('ok', self::ami([$ok])->recargar('res_pjsip_outbound_registration.so', 2, 0)['estado']);
        $this->assertSame('ok', self::ami([$ocupado, $ok])->recargar('x.so', 2, 0)['estado'], 'reintenta si otra recarga terminó');
        $this->assertSame('ocupado', self::ami([$ocupado, $ocupado])->recargar('x.so', 2, 0)['estado']);
        // Asterisk contesta el Reload hasta terminarlo: sin respuesta, sigue aplicándolo (dev, 3-dic: ~2 min).
        $this->assertSame('aplicando', self::ami([''])->recargar('x.so', 2, 0)['estado']);
        $error = self::ami(["Response: Error\r\nMessage: No such module\r\n"])->recargar('x.so', 2, 0);
        $this->assertSame(['estado' => 'error', 'mensaje' => 'No such module'], $error);
    }

    public function test_estado_de_cada_troncal(): void
    {
        $log = $this->log([
            self::hora(400) . " WARNING[1946] res_pjsip_outbound_registration.c: No response received from 'sip:192.0.2.9' on registration attempt to 'sip:u9@sip9.proveedor.example', retrying in '60'",
            self::hora(30) . " WARNING[1946] res_pjsip_outbound_registration.c: No response received from 'sip:192.0.2.9' on registration attempt to 'sip:u8@sip8.proveedor.example', retrying in '60'",
            self::hora(0) . " NOTICE[1] otra cosa",
        ]);
        $troncales = [
            self::troncal(4, ['activo' => false]),
            self::troncal(5),
            self::troncal(6),
            self::troncal(8),
            self::troncal(9),
            self::troncal(10),
            self::troncal(11, ['tipo' => 'ip', 'provisionado_at' => '2026-12-03 10:00:00']),
            self::troncal(12, ['tipo' => 'ip']),
        ];

        $e = (new EstadoTroncales(self::ami([], self::REGISTROS), $log))->de($troncales);

        $this->assertSame('inactiva', $e[4]['estado']);
        $this->assertSame('registrada', $e[5]['estado']);
        $this->assertSame(541, $e[5]['vence_en']);
        $this->assertSame('sin_cargar', $e[6]['estado'], 'no está en Asterisk y nada la está cargando');
        $this->assertSame('rechazada', $e[8]['estado'], 'falló hace 30 s');
        $this->assertStringContainsString('no contesta', $e[8]['detalle']);
        $this->assertSame('registrando', $e[9]['estado'], 'el fallo es de hace casi 7 min: ya no cuenta');
        $this->assertSame('rechazada', $e[10]['estado']);
        $this->assertSame('por_ip', $e[11]['estado']);
        $this->assertSame('sin_cargar', $e[12]['estado']);

        Cache::forever(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES, now()->subMinutes(2)->toDateTimeString());
        $e = (new EstadoTroncales(self::ami([], self::REGISTROS), $log))->de([self::troncal(6)]);
        $this->assertSame('cargando', $e[6]['estado'], 'con la recarga pendiente dice que se está cargando');

        // Sin nadie que la reintente (dev no corre el programador, 4-dic) la marca envejece: ya no
        // se promete «cargando», se dice cuánto lleva y qué hacer.
        Cache::forever(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES, now()->subMinutes(25)->toDateTimeString());
        $e = (new EstadoTroncales(self::ami([], self::REGISTROS), $log))->de([self::troncal(6)]);
        $this->assertSame('sin_cargar', $e[6]['estado']);
        $this->assertStringContainsString('lleva 25 min', $e[6]['detalle']);
    }

    public function test_la_marca_guarda_desde_cuando_y_los_reintentos_no_la_mueven(): void
    {
        $ocupado = "Response: Error\r\nMessage: A reload is in progress\r\n";
        app()->instance(AmiClient::class, self::ami([$ocupado, $ocupado, $ocupado, $ocupado]));
        $prov = new AsteriskProvisioningService();

        Cache::forever(AsteriskProvisioningService::PENDIENTE_PLAN, '2026-12-04 08:00:00');
        $r = $prov->recargarModulo('pbx_config.so', AsteriskProvisioningService::PENDIENTE_PLAN);

        $this->assertSame('pendiente', $r['estado']);
        $this->assertSame('2026-12-04 08:00:00', Cache::get(AsteriskProvisioningService::PENDIENTE_PLAN));

        app()->instance(AmiClient::class, self::ami(["Response: Success\r\nMessage: Module Reloaded\r\n"]));
        $this->assertSame('ok', $prov->recargarModulo('pbx_config.so', AsteriskProvisioningService::PENDIENTE_PLAN)['estado']);
        $this->assertFalse(Cache::has(AsteriskProvisioningService::PENDIENTE_PLAN), 'al entrar se quita la marca');
    }

    public function test_la_pantalla_reintenta_lo_pendiente_una_vez_por_minuto(): void
    {
        $ok = "Response: Success\r\nMessage: Module Reloaded\r\n";
        $ami = self::ami([$ok, $ok, $ok]);
        app()->instance(AmiClient::class, $ami);
        $prov = new AsteriskProvisioningService();

        // Recién marcada (Asterisk la sigue aplicando): no se le insiste todavía.
        Cache::forever(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES, now()->subSeconds(20)->toDateTimeString());
        $prov->aplicarPendientesSiToca();
        $this->assertSame([], $ami->pedidas);

        // Con un minuto o más, se reintenta y al entrar se quita.
        Cache::forever(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES, now()->subMinutes(3)->toDateTimeString());
        $prov->aplicarPendientesSiToca();
        $this->assertSame(['Reload'], $ami->pedidas);
        $this->assertFalse(Cache::has(AsteriskProvisioningService::PENDIENTE_REGISTRACIONES));

        // Otra pendiente vieja en el mismo minuto: espera al siguiente (la pantalla pregunta cada 5 s).
        Cache::forever(AsteriskProvisioningService::PENDIENTE_COLAS, now()->subMinutes(3)->toDateTimeString());
        $prov->aplicarPendientesSiToca();
        $this->assertSame(['Reload'], $ami->pedidas);

        // Sin pendientes no toca la central.
        Cache::flush();
        $prov->aplicarPendientesSiToca();
        $this->assertSame(['Reload'], $ami->pedidas);
    }

    public function test_sin_central_lo_dice_en_vez_de_inventar(): void
    {
        $e = (new EstadoTroncales(self::ami([], null, caida: true), $this->log([])))->de([self::troncal(5), self::troncal(4, ['activo' => false])]);

        $this->assertSame('sin_central', $e[5]['estado']);
        $this->assertStringContainsString('No se pudo conectar', $e[5]['detalle']);
        $this->assertSame('inactiva', $e[4]['estado']);
    }

    public function test_una_sola_consulta_para_todas(): void
    {
        $ami = self::ami([], self::REGISTROS);
        (new EstadoTroncales($ami, $this->log([])))->de([self::troncal(5), self::troncal(8), self::troncal(9)]);

        $this->assertSame(['Command'], $ami->pedidas);
    }
}
