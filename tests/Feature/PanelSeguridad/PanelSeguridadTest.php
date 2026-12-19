<?php

namespace Tests\Feature\PanelSeguridad;

use App\Models\User;
use App\Modules\Addons\Seguridad\Models\Bloqueo;
use App\Modules\Addons\Seguridad\Models\Confiable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Panel de Seguridad de punta a punta, sin el agente root: su carpeta es una temporal donde la
 * prueba deja lo que el agente escribiría (estado.json, trafico.json, ssh.jsonl) y lee lo que
 * MegaISP le pide (deseado.json). Logs falsos con el formato real; IPs de documentación.
 */
class PanelSeguridadTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/panel-seguridad-' . bin2hex(random_bytes(4));
        foreach (['agente/pedido', 'agente/estado', 'local', 'logs'] as $d) {
            mkdir("$this->dir/$d", 0777, true);
        }
        config([
            'seguridad.dir'           => "$this->dir/agente",
            'seguridad.local'         => "$this->dir/local",
            'seguridad.logs_asterisk' => ["$this->dir/logs/messages.log"],
            'seguridad.logs_web'      => ["$this->dir/logs/*access.log"],
        ]);
        Cache::put('seguridad:proveedores-voip', ['198.51.100.200'], 3600);
        Cache::lock('seguridad:recolectar')->forceRelease();
        $this->agenteVivo();
        foreach (['seguridad.ver', 'seguridad.bloquear', 'seguridad.configurar'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function agenteVivo(array $extra = []): void
    {
        file_put_contents("$this->dir/agente/estado/estado.json", json_encode(array_replace_recursive([
            'version' => '1.0.0', 'latido' => time(), 'inicio' => time() - 60,
            'nft' => ['ok' => true, 'error' => null, 'tabla_creada' => time() - 60, 'aplicado_en' => time() + 5, 'permanentes' => 0, 'temporales' => 0, 'rechazadas' => []],
            'red_local' => [['red' => '192.0.2.1', 'tipo' => 'propia'], ['red' => '192.0.2.0/24', 'tipo' => 'conectada']],
            'puertos' => [['proto' => 'udp', 'puerto' => 5060, 'direcciones' => ['0.0.0.0'], 'proceso' => 'asterisk']],
            'fail2ban' => ['instalado' => false, 'activo' => false, 'jaulas' => []],
        ], $extra)));
    }

    private function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            $u->givePermissionTo($p);
        }

        return $u;
    }

    private function sip(string $ip, int $n, string $motivo = 'Failed to authenticate'): string
    {
        $t = date('Y-m-d H:i:s');
        $out = '';
        for ($i = 0; $i < $n; $i++) {
            $out .= "[$t] NOTICE[1945] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '\"10$i\" <sip:10$i@192.0.2.1>' failed for '$ip:5060' (callid: " . Str::random(8) . ") - $motivo\n";
        }

        return $out;
    }

    private function deseado(): array
    {
        return json_decode((string) file_get_contents("$this->dir/agente/pedido/deseado.json"), true);
    }

    private function ipsDeseadas(): array
    {
        return array_column($this->deseado()['bloqueos'], 'hasta', 'ip');
    }

    /** 19-dic: al aplicar una versión el módulo queda «Instalado» sin pasar por «Instalar»; los permisos llegan por migración. */
    public function test_la_actualizacion_deja_los_permisos_a_los_dos_roles(): void
    {
        $manifiesto = json_decode((string) file_get_contents(base_path('app/Modules/Addons/Seguridad/module.json')), true)['permissions'];
        $nombres = array_column($manifiesto, 'name');
        Permission::whereIn('name', $nombres)->get()->each->delete();
        $roles = array_map(fn ($n) => Role::firstOrCreate(['name' => $n, 'guard_name' => 'web']), ['super-administrator', 'DESARROLLADOR', 'Vendedor']);

        $migracion = require base_path('app/Modules/Addons/Seguridad/migrations/2026_12_19_140000_permisos_del_panel_de_seguridad.php');
        $migracion->up();
        $migracion->up();   // repetirla no duplica ni falla

        $this->assertSame(array_column($manifiesto, 'description', 'name'), Permission::whereIn('name', $nombres)->pluck('description', 'name')->sortKeysUsing(fn ($a, $b) => array_search($a, $nombres) <=> array_search($b, $nombres))->all());
        foreach ($roles as $rol) {
            $tiene = $rol->fresh()->permissions()->whereIn('name', $nombres)->count();
            $this->assertSame($rol->name === 'Vendedor' ? 0 : 3, $tiene, $rol->name);
        }
    }

    public function test_recolecta_cuenta_y_bloquea_solo_lo_que_debe(): void
    {
        // Ya bloqueada (y vencida) dos veces esta semana: la tercera la vuelve permanente.
        foreach ([3, 2] as $dias) {
            Bloqueo::create(['ip' => '203.0.113.9', 'tipo' => Bloqueo::TEMPORAL, 'origen' => Bloqueo::AUTOMATICO, 'servicio' => 'voip',
                'desde' => now()->subDays($dias), 'hasta' => now()->subDays($dias)->addDay()]);
        }
        file_put_contents("$this->dir/logs/messages.log",
            "[Dec  1 00:00:00] VERBOSE[1] pbx.c: ruido\n"
            . $this->sip('203.0.113.5', 25)                 // atacante → 24 h
            . $this->sip('203.0.113.9', 25)                 // reincidente → para siempre
            . $this->sip('203.0.113.11', 5)                 // pocos: nada
            . $this->sip('192.168.50.5', 30)                // red privada: no se bloquea sola
            . $this->sip('192.0.2.77', 30)                  // red del servidor
            . $this->sip('198.51.100.200', 30));            // proveedor de la troncal
        $web = '';
        $hora = date('d/M/Y:H:i:s O');
        for ($i = 0; $i < 35; $i++) {
            $web .= "198.51.100.7 - - [$hora] \"GET /wp-login.php?x=$i HTTP/1.1\" 404 12 \"-\" \"zgrab\"\n";
        }
        $web .= "198.51.100.8 - - [$hora] \"GET /clientes HTTP/1.1\" 200 1024 \"-\" \"Mozilla\"\n";
        file_put_contents("$this->dir/logs/nginx-access.log", $web);
        $ssh = '';
        for ($i = 0; $i < 12; $i++) {
            $ssh .= json_encode(['t' => time(), 'p' => 100 + $i, 'm' => "Failed password for root from 203.0.113.30 port 4000$i ssh2"]) . "\n";
        }
        $ssh .= json_encode(['t' => time(), 'p' => 200, 'm' => 'Accepted publickey for deploy from 198.51.100.4 port 5000 ssh2']) . "\n";
        file_put_contents("$this->dir/agente/estado/ssh.jsonl", $ssh);

        $this->artisan('seguridad:recolectar')->assertExitCode(0);

        $this->assertSame(25, (int) DB::table('seguridad_actividad')->where('ip', '203.0.113.5')->where('servicio', 'voip')->sum('intentos'));
        $this->assertSame(35, (int) DB::table('seguridad_actividad')->where('ip', '198.51.100.7')->sum('intentos'));
        $this->assertSame(1, (int) DB::table('seguridad_actividad')->where('ip', '198.51.100.8')->sum('peticiones'));
        $this->assertSame(0, (int) DB::table('seguridad_actividad')->where('ip', '198.51.100.8')->sum('intentos'));
        $this->assertSame(1, (int) DB::table('seguridad_ips')->where('ip', '198.51.100.4')->value('entradas_ssh'));

        $activos = Bloqueo::activos()->get()->keyBy('ip');
        $this->assertSame(Bloqueo::TEMPORAL, $activos['203.0.113.5']->tipo);
        $this->assertSame(Bloqueo::AUTOMATICO, $activos['203.0.113.5']->origen);
        $this->assertEqualsWithDelta(86400, $activos['203.0.113.5']->hasta->getTimestamp() - time(), 5);
        $this->assertSame(Bloqueo::TEMPORAL, $activos['198.51.100.7']->tipo);          // web
        $this->assertSame(Bloqueo::TEMPORAL, $activos['203.0.113.30']->tipo);          // ssh
        $this->assertSame(Bloqueo::PERMANENTE, $activos['203.0.113.9']->tipo);
        $this->assertSame(Bloqueo::REINCIDENTE, $activos['203.0.113.9']->origen);
        foreach (['203.0.113.11', '192.168.50.5', '192.0.2.77', '198.51.100.200', '198.51.100.8'] as $ip) {
            $this->assertArrayNotHasKey($ip, $activos->all(), "$ip no debía bloquearse");
        }

        // El pedido al agente: lo bloqueado y los proveedores como confiables.
        $deseadas = $this->ipsDeseadas();
        $this->assertNull($deseadas['203.0.113.9']);
        $this->assertGreaterThan(time(), $deseadas['203.0.113.5']);
        $this->assertContains('198.51.100.200', $this->deseado()['confiables']);

        // La segunda pasada no vuelve a contar lo ya leído.
        $this->artisan('seguridad:recolectar')->assertExitCode(0);
        $this->assertSame(25, (int) DB::table('seguridad_actividad')->where('ip', '203.0.113.5')->sum('intentos'));
    }

    public function test_trafico_por_puerto_desde_los_contadores_del_agente(): void
    {
        $creada = time() - 60;
        // Cada lectura del agente lleva su propia hora: una lectura con la misma hora que la anterior
        // el recolector la toma por repetida («sin cambios»).
        $escribir = fn (array $e, int $t) => file_put_contents("$this->dir/agente/estado/trafico.json",
            json_encode(['t' => $t, 'tabla_creada' => $creada, 'elementos' => $e]));
        $escribir([['203.0.113.5', 'udp', 5060, 100, 50000]], time() - 30);
        $this->artisan('seguridad:recolectar')->assertExitCode(0);          // primera vez: solo la base
        $this->assertSame(0, (int) DB::table('seguridad_actividad')->where('ip', '203.0.113.5')->sum('paquetes'));

        $escribir([['203.0.113.5', 'udp', 5060, 130, 65000], ['198.51.100.9', 'tcp', 22, 4, 240]], time());
        $this->artisan('seguridad:recolectar')->assertExitCode(0);
        $fila = DB::table('seguridad_actividad')->where('ip', '203.0.113.5')->where('proto', 'udp')->where('puerto', 5060)->first();
        $this->assertSame(30, (int) $fila->paquetes);
        $this->assertSame(15000, (int) $fila->bytes);
        $this->assertSame('voip', $fila->servicio);
        $this->assertSame(4, (int) DB::table('seguridad_actividad')->where('ip', '198.51.100.9')->sum('paquetes'));

        $u = $this->usuario(['seguridad.ver']);
        $p = $this->actingAs($u)->getJson('/admin/seguridad/puertos?periodo=24h')->assertOk()->json('puertos');
        $sip = collect($p)->firstWhere('puerto', 5060);
        $this->assertTrue($sip['escucha']);
        $this->assertTrue($sip['publico']);
        $this->assertSame(30, $sip['paquetes']);
        $this->assertSame('203.0.113.5', $sip['top'][0]['ip']);
    }

    public function test_pantallas_y_acciones_con_permisos(): void
    {
        file_put_contents("$this->dir/logs/messages.log", $this->sip('203.0.113.50', 3));
        $this->artisan('seguridad:recolectar')->assertExitCode(0);

        $this->usarLayoutMinimo();
        $solo = $this->usuario(['seguridad.ver']);
        $todo = $this->usuario(['seguridad.ver', 'seguridad.bloquear', 'seguridad.configurar']);
        $nadie = $this->usuario([]);

        $this->actingAs($nadie)->get('/admin/seguridad')->assertForbidden();
        $this->actingAs($solo)->get('/admin/seguridad')->assertOk()->assertSee('Seguridad')->assertSee('data-bloquear="0"', false);
        $this->actingAs($solo)->postJson('/admin/seguridad/bloqueos', ['ip' => '203.0.113.50', 'tipo' => 'permanente'])->assertForbidden();

        $r = $this->actingAs($solo)->getJson('/admin/seguridad/resumen?periodo=24h')->assertOk()->json();
        $this->assertSame(3, $r['intentos']);
        $this->assertSame('activo', $r['agente']['estado']);
        $this->assertCount(24, $r['serie']);
        $ips = $this->actingAs($solo)->getJson('/admin/seguridad/ips?periodo=24h')->assertOk()->json();
        $this->assertSame('203.0.113.50', $ips['filas'][0]['ip']);
        $this->assertSame(['voip'], $ips['filas'][0]['servicios']);
        $det = $this->actingAs($solo)->getJson('/admin/seguridad/ip?ip=203.0.113.50&periodo=7d')->assertOk()->json();
        $this->assertSame(3, $det['intentos']);
        $this->assertCount(7, $det['serie']);
        $this->assertSame('contraseña incorrecta', $det['motivos'][0]['valor']);
        $this->actingAs($solo)->getJson('/admin/seguridad/ip?ip=no-es-ip')->assertStatus(422);

        // Bloquear: manual, reglas de protección y tamaño de red.
        $b = $this->actingAs($todo)->postJson('/admin/seguridad/bloqueos', ['ip' => '203.0.113.50', 'tipo' => 'temporal', 'duracion' => 3600, 'motivo' => 'prueba'])
            ->assertOk()->json();
        $this->assertTrue($b['aplicara']);
        $this->assertSame('203.0.113.50', $b['bloqueo']['ip']);
        $this->assertArrayHasKey('203.0.113.50', $this->ipsDeseadas());
        $this->actingAs($todo)->postJson('/admin/seguridad/bloqueos', ['ip' => '203.0.113.50', 'tipo' => 'permanente'])->assertOk();
        $this->assertNull($this->ipsDeseadas()['203.0.113.50']);
        $this->assertSame(1, Bloqueo::activos()->where('ip', '203.0.113.50')->count());
        foreach (['127.0.0.1', '192.0.2.10', '198.51.100.200', '10.0.0.0/8', 'hola'] as $ip) {
            $this->actingAs($todo)->postJson('/admin/seguridad/bloqueos', ['ip' => $ip, 'tipo' => 'permanente'])->assertStatus(422);
        }
        $this->actingAs($todo)->postJson('/admin/seguridad/bloqueos', ['ip' => '192.168.60.0/24', 'tipo' => 'temporal', 'duracion' => 600])->assertOk(); // a mano sí
        $this->actingAs($todo)->postJson('/admin/seguridad/bloqueos', ['ip' => '203.0.113.60', 'tipo' => 'temporal'])->assertStatus(422);  // falta duración

        $lista = $this->actingAs($solo)->getJson('/admin/seguridad/bloqueos?estado=activos')->assertOk()->json();
        $this->assertSame(2, $lista['total']);
        $this->assertTrue(collect($lista['filas'])->firstWhere('ip', '203.0.113.50')['aplicado']);

        // Desbloquear y marcar como confiable: ya no se puede bloquear, y el agente lo sabe.
        $this->actingAs($todo)->postJson('/admin/seguridad/desbloquear', ['ip' => '203.0.113.50', 'confiable' => true, 'motivo' => 'es un cliente'])
            ->assertOk()->assertJson(['quitados' => 1]);
        $this->assertArrayNotHasKey('203.0.113.50', $this->ipsDeseadas());
        $this->assertContains('203.0.113.50', $this->deseado()['confiables']);
        $this->actingAs($todo)->postJson('/admin/seguridad/bloqueos', ['ip' => '203.0.113.0/24', 'tipo' => 'permanente'])->assertStatus(422);
        $historial = $this->actingAs($solo)->getJson('/admin/seguridad/bloqueos?estado=historial')->json();
        $this->assertSame('es un cliente', collect($historial['filas'])->firstWhere('tipo', 'permanente')['quitado_motivo']);

        // Quitar un bloqueo por id.
        $red = Bloqueo::activos()->where('ip', '192.168.60.0/24')->firstOrFail();
        $this->actingAs($todo)->deleteJson("/admin/seguridad/bloqueos/{$red->id}", ['motivo' => 'ya no'])->assertOk();
        $this->assertFalse($red->fresh()->activo());

        // Reglas y confiables.
        $this->actingAs($solo)->putJson('/admin/seguridad/reglas/voip', ['activa' => true, 'umbral' => 5, 'ventana_seg' => 60, 'duracion_seg' => 3600])->assertForbidden();
        $reglas = $this->actingAs($todo)->putJson('/admin/seguridad/reglas/voip', ['activa' => true, 'umbral' => 5, 'ventana_seg' => 300, 'duracion_seg' => 604800])
            ->assertOk()->json('reglas');
        $voip = collect($reglas)->firstWhere('clave', 'voip');
        $this->assertSame([5, 300, 604800], [$voip['umbral'], $voip['ventana_seg'], $voip['duracion_seg']]);
        $this->actingAs($todo)->putJson('/admin/seguridad/reglas/voip', ['activa' => true, 'umbral' => 1, 'ventana_seg' => 60, 'duracion_seg' => 3600])->assertStatus(422);
        $this->actingAs($todo)->putJson('/admin/seguridad/reglas/voip', ['activa' => true, 'umbral' => 5, 'ventana_seg' => 86400, 'duracion_seg' => 3600])->assertStatus(422);
        $this->actingAs($todo)->putJson('/admin/seguridad/reglas/reincidentes', ['activa' => true, 'umbral' => 4, 'ventana_seg' => 1209600, 'duracion_seg' => null])->assertOk();

        $this->actingAs($todo)->postJson('/admin/seguridad/confiables', ['ip' => '198.51.100.0/28', 'nota' => 'oficina'])->assertOk();
        $this->actingAs($todo)->postJson('/admin/seguridad/confiables', ['ip' => '198.51.100.0/28'])->assertStatus(422);
        $this->actingAs($todo)->postJson('/admin/seguridad/confiables', ['ip' => 'x'])->assertStatus(422);
        $c = Confiable::where('ip', '198.51.100.0/28')->firstOrFail();
        $this->actingAs($todo)->deleteJson("/admin/seguridad/confiables/{$c->id}")->assertOk();
        $this->assertNotContains('198.51.100.0/28', $this->deseado()['confiables']);

        $this->assertGreaterThan(0, DB::table('activity_log')->where('log_name', 'seguridad')->count());
    }

    public function test_sin_el_servicio_instalado_avisa_y_guarda(): void
    {
        exec('rm -rf ' . escapeshellarg("$this->dir/agente"));
        $u = $this->usuario(['seguridad.ver', 'seguridad.bloquear']);

        $r = $this->actingAs($u)->getJson('/admin/seguridad/resumen')->assertOk()->json('agente');
        $this->assertSame('sin_instalar', $r['estado']);
        $b = $this->actingAs($u)->postJson('/admin/seguridad/bloqueos', ['ip' => '203.0.113.70', 'tipo' => 'permanente'])->assertOk()->json();
        $this->assertFalse($b['aplicara']);
        $this->assertSame(1, Bloqueo::activos()->where('ip', '203.0.113.70')->count());
        $this->actingAs($u)->getJson('/admin/seguridad/puertos')->assertOk()->assertJson(['leido' => false]);
    }

    public function test_sincroniza_los_bloqueos_de_fail2ban(): void
    {
        $this->agenteVivo(['fail2ban' => ['instalado' => true, 'activo' => true, 'jaulas' => [[
            'nombre' => 'asterisk', 'bloqueadas_ahora' => 2, 'bloqueos_total' => 2, 'fallos_total' => 9, 'fallando_ahora' => 0,
            'bloqueadas' => [
                ['ip' => '203.0.113.80', 'desde' => time() - 100, 'hasta' => time() + 3500],
                ['ip' => '203.0.113.81', 'desde' => time() - 100, 'hasta' => null],
            ],
        ]]]]);
        $this->artisan('seguridad:recolectar')->assertExitCode(0);
        $f = Bloqueo::activos()->where('origen', Bloqueo::FAIL2BAN)->get()->keyBy('ip');
        $this->assertSame(Bloqueo::TEMPORAL, $f['203.0.113.80']->tipo);
        $this->assertSame('asterisk', $f['203.0.113.80']->jaula);
        $this->assertSame(Bloqueo::PERMANENTE, $f['203.0.113.81']->tipo);
        $this->assertArrayNotHasKey('203.0.113.80', $this->ipsDeseadas()); // los pone fail2ban, no el agente

        // Desbloquear una de fail2ban: se le pide al agente que la saque de la jaula.
        $u = $this->usuario(['seguridad.ver', 'seguridad.bloquear']);
        $this->actingAs($u)->postJson('/admin/seguridad/desbloquear', ['ip' => '203.0.113.80'])->assertOk();
        $this->assertSame(['203.0.113.80'], array_column($this->deseado()['f2b_desbloquear'], 'ip'));
        // Mientras el agente no la suelta, fail2ban la sigue listando: no es un bloqueo nuevo.
        $this->artisan('seguridad:recolectar')->assertExitCode(0);
        $this->assertSame(['203.0.113.81'], Bloqueo::activos()->where('origen', Bloqueo::FAIL2BAN)->pluck('ip')->all());

        // Cuando fail2ban la suelta, el registro se cierra.
        file_put_contents("$this->dir/agente/estado/estado.json", json_encode(array_replace(json_decode(file_get_contents("$this->dir/agente/estado/estado.json"), true), [
            'fail2ban' => ['instalado' => true, 'activo' => true, 'jaulas' => [['nombre' => 'asterisk', 'bloqueadas' => [['ip' => '203.0.113.81', 'desde' => time() - 100, 'hasta' => null]]]]],
        ])));
        $this->artisan('seguridad:recolectar')->assertExitCode(0);
        $this->assertSame(['203.0.113.81'], Bloqueo::activos()->where('origen', Bloqueo::FAIL2BAN)->pluck('ip')->all());
    }

    /** El layout real exige public/js/app.js compilado; en un árbol sin build la página daría 500. */
    private function usarLayoutMinimo(): void
    {
        $dir = sys_get_temp_dir() . '/seguridad-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')@stack('scripts-spa')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
    }
}
