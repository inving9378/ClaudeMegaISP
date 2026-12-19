<?php

namespace Tests\Unit\Seguridad;

use App\Modules\Addons\Seguridad\Services\Acumulador;
use App\Modules\Addons\Seguridad\Services\Red;
use App\Modules\Addons\Seguridad\Services\Servicios;
use PHPUnit\Framework\TestCase;

/**
 * Lo que decide el agente root (sin ejecutar nftables: eso lo prueba
 * system/tests/agente-nft.sh con nft de verdad) y las ayudas de red que comparte con MegaISP.
 */
class AgenteTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        Red::parsear('127.0.0.1'); // carga la clase del agente
        $this->dir = sys_get_temp_dir() . '/seguridad-agente-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/pedido', 0700, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function agente(array $deseado): \AgenteSeguridad
    {
        file_put_contents($this->dir . '/pedido/deseado.json', json_encode($deseado));
        $a = new \AgenteSeguridad([
            'dir' => $this->dir, 'usuario_web' => posix_getpwuid(posix_geteuid())['name'],
            'nft' => null, 'ip' => null, 'ss' => null, 'journalctl' => null, 'fail2ban_client' => null,
        ]);
        $a->cargarDeseado();

        return $a;
    }

    public function test_red_normaliza_y_compara(): void
    {
        $this->assertSame('203.0.113.0/24', Red::normalizar('203.0.113.77/24'));
        $this->assertSame('203.0.113.7', Red::normalizar('203.0.113.7/32'));
        $this->assertSame('203.0.113.7', Red::normalizar('::ffff:203.0.113.7'));
        $this->assertSame('2001:db8::/48', Red::normalizar('2001:DB8:0:0::1/48'));
        $this->assertNull(Red::normalizar('203.0.113.300'));
        $this->assertNull(Red::normalizar('203.0.113.7/33'));
        $this->assertNull(Red::normalizar('hola'));
        $this->assertNull(Red::normalizar('1.2.3.4; rm -rf /'));

        $this->assertTrue(Red::contiene(Red::parsear('203.0.113.0/24'), Red::parsear('203.0.113.9')));
        $this->assertFalse(Red::contiene(Red::parsear('203.0.113.9'), Red::parsear('203.0.113.0/24')));
        $this->assertTrue(Red::traslapan(Red::parsear('203.0.113.9'), Red::parsear('203.0.113.0/24')));
        $this->assertFalse(Red::traslapan(Red::parsear('203.0.113.0/24'), Red::parsear('2001:db8::/32')));

        $this->assertTrue(Red::esPrivada(Red::parsear('192.168.1.20')));
        $this->assertTrue(Red::esPrivada(Red::parsear('100.64.3.3')));
        $this->assertFalse(Red::esPrivada(Red::parsear('203.0.113.9')));
        $this->assertSame(16, Red::prefijoMinimo(4));
        $this->assertSame(48, Red::prefijoMinimo(6));
    }

    public function test_plan_de_bloqueos(): void
    {
        $ahora = time();
        $a = $this->agente(['bloqueos' => [
            ['ip' => '203.0.113.7', 'hasta' => null],
            ['ip' => '203.0.113.7', 'hasta' => $ahora + 100],          // ya la cubre la permanente
            ['ip' => '198.51.100.0/24', 'hasta' => $ahora + 3600],
            ['ip' => '198.51.100.9', 'hasta' => $ahora + 7200],        // dentro de la /24: se junta, gana el tiempo mayor
            ['ip' => '192.0.2.5', 'hasta' => $ahora - 1],              // vencida
            ['ip' => '2001:db8:5::/48', 'hasta' => $ahora + 60],
            ['ip' => '10.0.0.0/8', 'hasta' => null],                   // demasiado grande
            ['ip' => '127.0.0.1', 'hasta' => null],                    // reservada
            ['ip' => '100.64.1.1', 'hasta' => null],                   // confiable
            ['ip' => 'no-es-ip', 'hasta' => null],
            ['ip' => '192.0.2.8', 'hasta' => 'mañana'],                // tipo inválido: se descarta al validar
        ], 'confiables' => ['100.64.0.0/16']]);

        $plan = $a->planear($ahora);

        $this->assertSame(['203.0.113.7'], $plan['permanente4']);
        $this->assertSame([], $plan['permanente6']);
        $this->assertSame(['198.51.100.0/24'], array_keys($plan['temporal4']));
        $this->assertEqualsWithDelta(7200, $plan['temporal4']['198.51.100.0/24'], 2);
        $this->assertSame(['2001:db8:5::/48'], array_keys($plan['temporal6']));
        $rech = array_column($plan['rechazadas'], 'motivo', 'ip');
        $this->assertStringContainsString('demasiado grande', $rech['10.0.0.0/8']);
        $this->assertStringContainsString('protegida', $rech['127.0.0.1']);
        $this->assertStringContainsString('confiable', $rech['100.64.1.1']);
        $this->assertSame('no es una IP o red válida', $rech['no-es-ip']);
        $this->assertArrayNotHasKey('192.0.2.8', $rech);
    }

    public function test_validar_deseado(): void
    {
        $this->assertNull(\AgenteSeguridad::validarDeseado(['nada' => 1]));
        $v = \AgenteSeguridad::validarDeseado([
            'generado' => '2026-12-08', 'bloqueos' => [['ip' => '203.0.113.1', 'hasta' => null], ['ip' => ['x']], 'basura', ['ip' => str_repeat('1', 65)]],
            'confiables' => ['198.51.100.1', 7], 'f2b_desbloquear' => [['id' => 3, 'ip' => '203.0.113.2'], ['id' => '3', 'ip' => 'x']],
        ]);
        $this->assertSame([['ip' => '203.0.113.1', 'hasta' => null]], $v['bloqueos']);
        $this->assertSame(['198.51.100.1'], $v['confiables']);
        $this->assertSame([['id' => 3, 'ip' => '203.0.113.2']], $v['f2b_desbloquear']);
    }

    public function test_pedido_que_es_un_enlace_no_se_lee(): void
    {
        symlink('/etc/hostname', $this->dir . '/pedido/deseado.json');
        $a = new \AgenteSeguridad(['dir' => $this->dir, 'usuario_web' => 'root', 'nft' => null, 'ip' => null]);
        $a->cargarDeseado();
        $this->assertSame([], $a->planear(time())['permanente4']);
    }

    public function test_guion_de_conjuntos_en_trozos(): void
    {
        $ips = [];
        for ($i = 0; $i < 1200; $i++) {
            $ips[] = '203.0.' . intdiv($i, 250) . '.' . ($i % 250 + 1);
        }
        $g = \AgenteSeguridad::guionConjuntos(['permanente4' => $ips, 'permanente6' => [], 'temporal4' => ['198.51.100.0/24' => 90], 'temporal6' => [], 'rechazadas' => []],
            [['proto' => 'udp', 'puerto' => 5060], ['proto' => 'tcp', 'puerto' => 22]]);
        $this->assertStringContainsString('flush set inet megaisp_seguridad permanente4', $g);
        $this->assertSame(3, substr_count($g, 'add element inet megaisp_seguridad permanente4'));
        $this->assertStringContainsString('198.51.100.0/24 timeout 90s', $g);
        $this->assertMatchesRegularExpression('/puertos_udp \{ 5060 \}/', $g);
        $this->assertMatchesRegularExpression('/puertos_tcp \{ 22 \}/', $g);
    }

    public function test_puertos_de_ss(): void
    {
        $salida = <<<'SS'
udp   UNCONN 0      0            0.0.0.0:5060       0.0.0.0:*    users:(("asterisk",pid=10,fd=20))
udp   UNCONN 0      0          127.0.0.1:53         0.0.0.0:*    users:(("named",pid=11,fd=5))
tcp   LISTEN 0      511          0.0.0.0:80         0.0.0.0:*    users:(("nginx",pid=12,fd=6))
tcp   LISTEN 0      511             [::]:80            [::]:*    users:(("nginx",pid=12,fd=7))
tcp   LISTEN 0      128        127.0.0.1:3306       0.0.0.0:*    users:(("mysqld",pid=13,fd=8))
tcp   LISTEN 0      128    192.168.105.11:22         0.0.0.0:*    users:(("sshd",pid=14,fd=3))
tcp   ESTAB  0      0      192.168.105.11:22    192.168.105.2:5000 users:(("sshd",pid=15,fd=4))
SS;
        $p = \AgenteSeguridad::puertosDeSs($salida);
        $this->assertSame(['tcp/22', 'tcp/80', 'udp/5060'], array_map(fn ($x) => $x['proto'] . '/' . $x['puerto'], $p));
        $this->assertSame(['0.0.0.0', '::'], $p[1]['direcciones']);
        $this->assertSame('asterisk', $p[2]['proceso']);
    }

    public function test_fail2ban(): void
    {
        $this->assertSame(['asterisk', 'sshd'], \AgenteSeguridad::jaulasDeStatus("Status\n|- Number of jail:\t2\n`- Jail list:\tasterisk, sshd\n"));
        $status = "Status for the jail: asterisk\n|- Filter\n|  |- Currently failed:\t3\n|  |- Total failed:\t120\n`- Actions\n   |- Currently banned:\t2\n   |- Total banned:\t9\n";
        $bans = "203.0.113.5 \t2026-12-08 14:00:00 + 86400 = 2026-12-09 14:00:00\n203.0.113.6 \t2026-12-08 14:00:00 + -1 = 9999-12-31 23:59:59\n";
        $j = \AgenteSeguridad::estadoJaula('asterisk', $status, $bans);
        $this->assertSame([3, 120, 2, 9], [$j['fallando_ahora'], $j['fallos_total'], $j['bloqueadas_ahora'], $j['bloqueos_total']]);
        $this->assertSame(86400, $j['bloqueadas'][0]['hasta'] - $j['bloqueadas'][0]['desde']);
        $this->assertNull($j['bloqueadas'][1]['hasta']); // permanente
    }

    public function test_elementos_de_trafico(): void
    {
        $json = json_encode(['nftables' => [['set' => ['elem' => [
            ['elem' => ['val' => ['concat' => ['203.0.113.5', 'udp', 5060]], 'counter' => ['packets' => 7, 'bytes' => 896]]],
            ['elem' => ['val' => '203.0.113.6']],
        ]]]]]);
        $this->assertSame([['203.0.113.5', 'udp', 5060, 7, 896]], \AgenteSeguridad::elementosTrafico($json));
    }

    public function test_servicio_por_puerto(): void
    {
        $this->assertSame('voip', Servicios::dePuerto('udp', 5060, 'asterisk'));
        $this->assertSame('voip-audio', Servicios::dePuerto('udp', 12000, 'asterisk'));
        $this->assertSame('ssh', Servicios::dePuerto('tcp', 22, 'sshd'));
        $this->assertSame('web', Servicios::dePuerto('tcp', 443, 'nginx'));
    }

    public function test_juntar_conteos_y_detalle(): void
    {
        $this->assertSame(['b' => 5, 'a' => 3], Acumulador::juntarConteos(['a' => 1, 'b' => 5], ['a' => 2]));
        $d = Acumulador::juntarDetalle(['usuarios' => ['100' => 2], 'entradas' => [['t' => 1]]], ['usuarios' => ['100' => 1, '200' => 1], 'entradas' => [['t' => 2]]]);
        $this->assertSame(['100' => 3, '200' => 1], $d['usuarios']);
        $this->assertSame([['t' => 1], ['t' => 2]], $d['entradas']);
    }
}
