<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Core\Voice\TextoAsterisk;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * Auditoría de VoIP (11-dic): lo que se escribe en pantalla llegaba tal cual a Asterisk.
 *  - Plan de marcado: el nombre de un grupo o troncal va dentro de NoOp(); `${SHELL(…)}` ahí
 *    ejecuta un comando en el servidor cuando entra una llamada, y un salto de línea agrega
 *    líneas propias.
 *  - megaisp_registrations.conf: un salto de línea en nombre, servidor o usuario agregaba
 *    secciones de PJSIP (p. ej. un endpoint sin contraseña).
 *  - AMI: un salto de línea en el CallerID de Campañas metía otra acción.
 * Sin base de datos ni Asterisk: se arma el texto y se revisa.
 */
class InyeccionAsteriskTest extends TestCase
{
    /** Lo que intentaría alguien con permiso de VoIP: ejecutar un comando y agregar una sección. */
    private const MALO = "Ventas \${SHELL(id)} \$[1+1] (a,b);x\n[evil]\nexten => s,1,System(id)\r\n";

    protected function setUp(): void
    {
        $app = new Container();
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        $app->instance('config', new Repository([
            'requisitos-voip' => ['asterisk' => ['generados_dir' => '/tmp']],
            'voip'            => ['trunk_endpoint_id' => 'servnet'],
        ]));
        $app->instance('log', new class {
            public function __call($m, $a) {}
        });
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Container::setInstance(null);
    }

    private static function invocar(string $metodo, ...$args): string
    {
        $m = new \ReflectionMethod(DialplanGeneratorService::class, $metodo);
        $m->setAccessible(true);

        return $m->invoke(new DialplanGeneratorService(), ...$args);
    }

    /** Ningún rastro de lo inyectado: ni funciones, ni expresiones, ni líneas propias. */
    private function assertSinInyeccion(string $plan): void
    {
        $this->assertStringNotContainsString('${SHELL', $plan);
        $this->assertStringNotContainsString('$[1+1]', $plan);
        $this->assertStringNotContainsString('System(id)', $plan);
        $this->assertDoesNotMatchRegularExpression('/^\[evil\]/m', $plan);
        $this->assertStringNotContainsString("\r", $plan);
    }

    private static function grupo(string $nombre): GrupoTimbrado
    {
        $g = new GrupoTimbrado(['nombre' => $nombre, 'estrategia' => 'ringall', 'es_cola' => false, 'ring_time' => 20, 'destino_fallback' => 'colgar']);
        $g->id = 7;
        $g->setRelation('extensiones', collect([new Extension(['numero' => '1001'])]));

        return $g;
    }

    private static function troncal(string $nombre, string $host = 'sip.proveedor.test', ?string $usuario = 'cuenta-prueba', ?string $proveedor = null): Troncal
    {
        $t = new Troncal(['nombre' => $nombre, 'proveedor' => $proveedor, 'tipo' => 'registro', 'host' => $host, 'puerto' => 5060, 'usuario' => $usuario]);
        $t->id = 9;

        return $t;
    }

    public function test_grupo_con_nombre_malicioso_no_inyecta_en_el_plan(): void
    {
        $plan = self::invocar('buildGrupoContext', self::grupo(self::MALO));

        $this->assertSinInyeccion($plan);
        $this->assertStringContainsString('NoOp(Grupo 7 — Ventas SHELL id 1+1 a b x evil exten => s 1 System id — ringall)', $plan);
    }

    public function test_grupo_con_nombre_normal_queda_igual(): void
    {
        $plan = self::invocar('buildGrupoContext', self::grupo('Atención a Clientes'));

        $this->assertStringContainsString(';── Grupo: Atención a Clientes (id=7, estrategia=ringall) ──', $plan);
        $this->assertStringContainsString('NoOp(Grupo 7 — Atención a Clientes — ringall)', $plan);
    }

    public function test_extension_con_numero_que_no_son_digitos_no_entra_al_grupo(): void
    {
        // 11-dic (auditoría de llamadas): el número va crudo dentro de Dial(PJSIP/…).
        $g = self::grupo('Soporte');
        $g->setRelation('extensiones', collect([
            new Extension(['numero' => '1001']),
            new Extension(['numero' => '10${SHELL(id)}']),
            new Extension(['numero' => "1002\n[evil]\nexten => s,1,System(id)"]),
        ]));
        $plan = self::invocar('buildGrupoContext', $g);

        $this->assertSinInyeccion($plan);
        $this->assertStringContainsString('PJSIP/1001', $plan);
        $this->assertStringNotContainsString('PJSIP/1002', $plan);
    }

    public function test_el_numero_de_una_extension_solo_acepta_digitos(): void
    {
        $regla = (new \ReflectionClassConstant(\App\Modules\Addons\VoIP\Controllers\ExtensionController::class, 'NUMERO'))->getValue();
        $patron = substr($regla, strlen('regex:'));
        foreach (['1005', '2010', '10'] as $bien) {
            $this->assertSame(1, preg_match($patron, $bien), $bien);
        }
        foreach (['10${SHELL(id)}', "1005\n", 'servnet', '1', '12a4', '+1005', '1 005', '12345678901'] as $mal) {
            $this->assertSame(0, preg_match($patron, $mal), json_encode($mal));
        }
    }

    public function test_troncal_entrante_con_nombres_maliciosos_no_inyecta(): void
    {
        $t = self::troncal(self::MALO);
        $t->grupo_entrante_id = 7;
        $t->setRelation('grupoEntrante', self::grupo(self::MALO));

        // Los grupos activos (12-dic): el de la troncal está entre ellos.
        $plan = self::invocar('buildInboundTrunkContext', $t, collect([self::grupo(self::MALO)]));

        $this->assertSinInyeccion($plan);
        // Lo que sí tiene que quedar: el contexto y el salto al grupo.
        $this->assertStringContainsString("[inbound-trunk-9]\n", $plan);
        $this->assertStringContainsString(' same = n,Goto(grupo-7,s,1)', $plan);
    }

    public function test_salida_a_la_calle_no_usa_un_servidor_que_no_es_nombre_ni_ip(): void
    {
        $plan = (new DialplanGeneratorService())->contextoSalida(self::troncal('Calle', "sip.proveedor.test,60)\n same = n,System(id"));

        $this->assertStringNotContainsString('Dial(', $plan);
        $this->assertStringNotContainsString('System(id)', $plan);
        $this->assertStringContainsString('servidor no válido', $plan);
    }

    public function test_salida_a_la_calle_normal_marca_por_la_troncal(): void
    {
        $plan = (new DialplanGeneratorService())->contextoSalida(self::troncal(self::MALO));

        $this->assertSinInyeccion($plan);
        $this->assertMatchesRegularExpression('/ same = n,Dial\(PJSIP\/\S+\/sip:\$\{EXTEN\}@sip\.proveedor\.test:5060,60\)/', $plan);
    }

    public function test_plan_de_campanas_limpia_el_nombre_del_grupo(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 7, self::MALO);

        $this->assertSinInyeccion($plan);
    }

    public function test_registracion_con_nombre_malicioso_es_una_sola_seccion(): void
    {
        $bloque = AsteriskProvisioningService::bloqueRegistracion(self::troncal(self::MALO, proveedor: "Prov\n[otra]\ntype=endpoint"));

        $lineas = explode("\n", $bloque);
        $this->assertCount(11, $lineas, 'comentario + 10 líneas de la sección');
        $this->assertSame(1, preg_match_all('/^\[/m', $bloque), 'una sola sección');
        $this->assertSame('[trunk_reg_9]', $lineas[1]);
        $this->assertDoesNotMatchRegularExpression('/^type=endpoint/m', $bloque, 'lo inyectado se queda dentro del comentario');
        $this->assertStringStartsWith('; ── ', $lineas[0]);
    }

    public function test_registracion_rechaza_servidor_o_usuario_con_saltos(): void
    {
        foreach ([["sip.proveedor.test\n[evil]", 'cuenta'], ['sip.proveedor.test', "cuenta\n[evil]"], ['sip.proveedor.test', 'cuenta con espacio']] as [$host, $usuario]) {
            try {
                AsteriskProvisioningService::bloqueRegistracion(self::troncal('T', $host, $usuario));
                $this->fail('debió rechazar ' . json_encode([$host, $usuario]));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_callerid_sin_saltos_para_ami(): void
    {
        $this->assertSame('Meganet <5550001111>', TextoAsterisk::callerId('Meganet', '5550001111'));
        $this->assertSame('Meganet', TextoAsterisk::callerId(' Meganet ', ''));
        $this->assertNull(TextoAsterisk::callerId('', ''));

        $id = TextoAsterisk::callerId("Meganet\r\n\r\nAction: Originate\r\nApplication: System", "555\r\nData: id");
        $this->assertStringNotContainsString("\r", $id);
        $this->assertStringNotContainsString("\n", $id);
        $this->assertStringEndsWith('<555>', $id);
    }

    public function test_reglas_de_texto(): void
    {
        $this->assertSame('a b', TextoAsterisk::linea("a\r\n\x00b"));
        $this->assertSame('Atención a Clientes', TextoAsterisk::dato('Atención a Clientes'));
        $this->assertSame('x SHELL id', TextoAsterisk::dato('x ${SHELL(id)}'));

        foreach (['sip.proveedor.mx', '10.0.0.5', 'localhost'] as $bien) {
            $this->assertTrue(TextoAsterisk::hostValido($bien), $bien);
        }
        foreach (['', "sip.proveedor.mx\n", 'sip:sip.proveedor.mx', 'sip.proveedor.mx:5060', 'a,b', '::1'] as $mal) {
            $this->assertFalse(TextoAsterisk::hostValido($mal), json_encode($mal));
        }
        foreach (['cuenta-prueba', 'Cuenta_1.2', 'usuario@dominio.mx'] as $bien) {
            $this->assertTrue(TextoAsterisk::usuarioValido($bien), $bien);
        }
        foreach (['', "a\nb", 'a b', 'a;b', 'a:b', '[evil]'] as $mal) {
            $this->assertFalse(TextoAsterisk::usuarioValido($mal), json_encode($mal));
        }
    }

    /** Revisión 4 (14-dic): el nombre del miembro de la cola es el «agente» del queue_log, separado por «|». */
    public function test_el_nombre_del_miembro_de_la_cola_va_limpio(): void
    {
        $e = new \App\Modules\Addons\VoIP\Models\Extension(['nombre' => "Ventas | Turno A\n1765|cola|PJSIP/1001|CONNECT|1"]);
        $nombre = \App\Modules\Addons\VoIP\Services\AsteriskProvisioningService::nombreMiembro($e);
        $this->assertSame('Ventas Turno A 1765 cola PJSIP/1001 CONNECT 1', $nombre);
    }

    /** 15-dic: proxy de salida, «servidor» o «servidor:puerto»; va tal cual a outbound_proxy de Asterisk. */
    public function test_host_y_puerto_del_proxy(): void
    {
        $this->assertSame(['proxy.proveedor.mx', 5060], \App\Modules\Core\Voice\TextoAsterisk::hostYPuerto(' proxy.proveedor.mx '));
        $this->assertSame(['192.0.2.4', 5080], \App\Modules\Core\Voice\TextoAsterisk::hostYPuerto('192.0.2.4:5080'));
        foreach (['', 'sip:proxy.mx', 'proxy.mx;lr', "proxy.mx\r\nX: y", 'proxy.mx:0', 'proxy.mx:65536', 'proxy.mx:', ':5060', 'pro xy.mx', '[::1]:5060', 'proxy.mx:50:60'] as $malo) {
            $this->assertNull(\App\Modules\Core\Voice\TextoAsterisk::hostYPuerto($malo), json_encode($malo));
        }
    }
}
