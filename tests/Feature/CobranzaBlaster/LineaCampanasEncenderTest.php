<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Models\User;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Core\Voice\AmiClient;
use App\Modules\Core\Voice\VoiceGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Botón «Activar / Desactivar línea» de Config. VoIP de Campañas (11-dic, pedido de Irving).
 * La conexión de Asterisk (asterisk_rt) en pruebas apunta a la central de dev y no se deshace con
 * la transacción: aquí apunta a nada (cualquier uso truena) y la prueba del gateway real usa tablas
 * TEMPORARY de la base de pruebas. El gateway y el plan de marcado de los demás son de mentira.
 */
class LineaCampanasEncenderTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private GatewayDePrueba $gateway;

    private PlanDePrueba $plan;

    protected function setUp(): void
    {
        parent::setUp();
        // 21-dic: el Sandbox graba el historial SIP por la consola: aquí es de mentira.
        $this->app->instance(\App\Modules\Core\Voice\AmiClient::class, new Apoyo\ConsolaFalsa());
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        config(['database.connections.asterisk_rt' => ['driver' => 'sqlite', 'database' => '/nada/no-existe.sqlite', 'prefix' => '']]);
        DB::purge('asterisk_rt');

        $this->gateway = new GatewayDePrueba();
        $this->plan = new PlanDePrueba();
        $this->app->instance(VoiceGateway::class, $this->gateway);
        $this->app->instance(DialplanGeneratorService::class, $this->plan);

        Permission::firstOrCreate(['name' => 'cobranza.configure', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(array $permisos = ['cobranza.configure']): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($permisos) {
            $u->givePermissionTo($permisos);
        }

        return $u;
    }

    private function linea(string $estado, bool $activa, ?string $secreto = 'clave-de-prueba'): VoipConfiguracion
    {
        VoipConfiguracion::query()->delete();
        $c = new VoipConfiguracion([
            'sip_host' => '192.0.2.10', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba',
            'sip_fromuser' => 'cuenta-prueba', 'sip_fromdomain' => '192.0.2.10',
            'callerid_nombre' => 'Prueba', 'estado' => $estado, 'activa' => $activa,
        ]);
        $c->id = 1;
        if ($secreto !== null) {
            $c->sip_secret = $secreto;
        } else {
            $c->setRawAttributes(['sip_secret' => 'no-se-puede-descifrar'] + $c->getAttributes());
        }
        $c->save();

        return $c->fresh();
    }

    public function test_desactivar_la_quita_de_asterisk_y_las_campanas_dejan_de_llamar(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => false]);

        $r->assertOk()->assertJson(['ok' => true, 'estado' => 'inactiva', 'activa' => false]);
        $c = VoipConfiguracion::find(1);
        $this->assertSame('inactiva', $c->estado);
        $this->assertFalse($c->activa);
        $this->assertSame(['baja'], array_column($this->gateway->llamadas, 0));
        $this->assertSame(0, $this->plan->veces, 'apagarla no toca el plan de marcado');
        $this->assertStringContainsString('desactivada', VoipConfiguracion::motivoSinLinea($c));
    }

    public function test_activar_la_da_de_alta_con_los_datos_guardados(): void
    {
        $this->linea('inactiva', false);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true]);

        $r->assertOk()->assertJson(['ok' => true, 'estado' => 'activa', 'activa' => true]);
        $this->assertSame('activa', VoipConfiguracion::find(1)->estado);
        $this->assertCount(1, $this->gateway->llamadas);
        [$que, $cfg] = $this->gateway->llamadas[0];
        $this->assertSame('alta', $que);
        $this->assertSame('192.0.2.10', $cfg['host']);
        $this->assertSame('cuenta-prueba', $cfg['username']);
        $this->assertSame('clave-de-prueba', $cfg['secret']);
        $this->assertFalse($cfg['por_ip'], 'con usuario y contraseña, como siempre');
        $this->assertSame(1, $this->plan->veces);
        $this->assertNull(VoipConfiguracion::motivoSinLinea(VoipConfiguracion::find(1)));
    }

    public function test_dos_veces_desactivar_la_deja_desactivada(): void
    {
        $this->linea('activa', true);
        $u = $this->usuario();

        $this->actingAs($u)->postJson('/cobranza/voip/linea', ['activa' => false])->assertOk();
        $this->actingAs($u)->postJson('/cobranza/voip/linea', ['activa' => false])->assertOk()->assertJson(['estado' => 'inactiva']);

        $this->assertSame('inactiva', VoipConfiguracion::find(1)->estado);
    }

    public function test_guardar_con_la_linea_apagada_guarda_y_no_la_prende(): void
    {
        $this->linea('inactiva', false);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-nueva',
            'callerid_nombre' => 'Prueba', 'activa' => true,
        ]);

        $r->assertOk()->assertJson(['ok' => true, 'aplicada' => false]);
        $c = VoipConfiguracion::find(1);
        $this->assertSame('192.0.2.20', $c->sip_host);
        $this->assertSame('inactiva', $c->estado);
        $this->assertFalse($c->activa, '«activa» del formulario no la prende');
        $this->assertSame([], $this->gateway->llamadas);
    }

    public function test_guardar_con_la_linea_activa_la_aplica_como_antes(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-nueva', 'callerid_nombre' => 'Prueba',
        ]);

        $r->assertOk()->assertJson(['ok' => true, 'estado' => 'activa']);
        $this->assertSame('alta', $this->gateway->llamadas[0][0] ?? null);
        $this->assertSame('192.0.2.20', $this->gateway->llamadas[0][1]['host']);
        $this->assertSame('activa', VoipConfiguracion::find(1)->estado);
    }

    /** Pedido de Irving (14-dic): la línea de Blaster es aparte y sin contraseña; sale por la IP privada con NAT. */
    public function test_guardar_por_ip_la_aplica_sin_contrasena_y_borra_la_guardada(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'por_ip' => true, 'sip_username' => 'cuenta-sin-clave',
            'sip_secret' => '', 'callerid_nombre' => 'Prueba',
        ]);

        $r->assertOk()->assertJson(['ok' => true, 'estado' => 'activa']);
        [$que, $cfg] = $this->gateway->llamadas[0];
        $this->assertSame('alta', $que);
        $this->assertTrue($cfg['por_ip']);
        $this->assertSame('', $cfg['secret'], 'la contraseña de antes no va a Asterisk');
        $c = VoipConfiguracion::find(1);
        $this->assertTrue($c->por_ip);
        $this->assertSame('', $c->sip_secret, 'ni se queda guardada');
        $this->assertSame('cuenta-sin-clave', $c->sip_username);
        $this->assertSame(1, $this->plan->veces);

        $vista = $this->actingAs($this->usuario())->getJson('/cobranza/voip/configuracion');
        $vista->assertOk()->assertJson(['por_ip' => true, 'sip_secret' => '']);
    }

    public function test_por_ip_el_usuario_es_opcional(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'por_ip' => true, 'callerid_nombre' => 'Prueba',
        ]);

        $r->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('', VoipConfiguracion::find(1)->sip_username);
    }

    public function test_por_ip_el_usuario_sigue_sin_caracteres_raros(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'por_ip' => true, 'sip_username' => "cuenta\nmala", 'callerid_nombre' => 'Prueba',
        ]);

        $r->assertStatus(422)->assertJsonValidationErrors('sip_username');
        $this->assertSame([], $this->gateway->llamadas);
    }

    public function test_activar_por_ip_no_pide_contrasena(): void
    {
        $this->linea('inactiva', false, null);
        VoipConfiguracion::find(1)->update(['por_ip' => true]);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true]);

        $r->assertOk()->assertJson(['ok' => true, 'estado' => 'activa']);
        $this->assertTrue($this->gateway->llamadas[0][1]['por_ip']);
        $this->assertSame('', $this->gateway->llamadas[0][1]['secret']);
    }

    /** Aunque quedara una contraseña guardada (datos de antes), por IP nunca va a Asterisk. */
    public function test_por_ip_nunca_manda_una_contrasena_guardada(): void
    {
        $this->linea('inactiva', false, 'clave-vieja');
        VoipConfiguracion::find(1)->update(['por_ip' => true]);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true])->assertOk();

        $this->assertSame('', $this->gateway->llamadas[0][1]['secret']);
    }

    /** Una pantalla de antes (sin F5) no manda la opción: se guarda como usuario y contraseña, que es lo que validó. */
    public function test_sin_decir_por_ip_queda_con_contrasena(): void
    {
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['por_ip' => true]);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_username' => 'cuenta-prueba', 'sip_secret' => 'clave-nueva', 'callerid_nombre' => 'Prueba',
        ]);

        $r->assertOk();
        $this->assertFalse(VoipConfiguracion::find(1)->por_ip);
        $this->assertFalse($this->gateway->llamadas[0][1]['por_ip']);
    }

    /** Una «Probar conexión» falsa que anota con qué la llamó el controlador. */
    private function pruebaFalsa(): object
    {
        $prueba = new class extends \App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas {
            public array $pedidos = [];

            public function __construct()
            {
            }

            public function probar(string $host, ?int $puerto, string $usuario, ?string $endpoint = null, bool $porIp = false,
                ?string $clave = null, ?string $deUsuario = null, ?string $deDominio = null, ?string $proxy = null,
                ?string $transporte = null): array
            {
                $this->pedidos[] = compact('host', 'usuario', 'porIp', 'clave', 'deUsuario', 'deDominio', 'proxy', 'transporte');

                return ['ok' => true, 'registrado' => true, 'listo' => true, 'titulo' => 'x', 'texto' => 'x', 'pasos' => [], 'output' => ''];
            }
        };
        $this->app->instance(\App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas::class, $prueba);

        return $prueba;
    }

    /** Por IP el intento va sin contraseña, aunque quedara una guardada; la cuenta sí va de remitente. */
    public function test_probar_conexion_por_ip_no_manda_contrasena(): void
    {
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['por_ip' => true]);
        $prueba = $this->pruebaFalsa();

        $this->actingAs($this->usuario())->getJson('/cobranza/voip/test')->assertOk();

        $this->assertSame([['host' => '192.0.2.10', 'usuario' => 'cuenta-prueba', 'porIp' => true, 'clave' => null,
            'deUsuario' => 'cuenta-prueba', 'deDominio' => '192.0.2.10', 'proxy' => null, 'transporte' => 'transport-udp']], $prueba->pedidos);
    }

    /** Con usuario y contraseña: la guardada; sin From User, el remitente es la cuenta (como VoiceGateway). */
    public function test_probar_conexion_con_contrasena_manda_la_guardada_y_el_remitente(): void
    {
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['sip_fromuser' => '  ', 'sip_fromdomain' => null]);
        $prueba = $this->pruebaFalsa();

        $this->actingAs($this->usuario())->getJson('/cobranza/voip/test')->assertOk();

        $this->assertSame([['host' => '192.0.2.10', 'usuario' => 'cuenta-prueba', 'porIp' => false, 'clave' => 'clave-de-prueba',
            'deUsuario' => 'cuenta-prueba', 'deDominio' => null, 'proxy' => null, 'transporte' => 'transport-udp']], $prueba->pedidos);
    }

    // ---------------------------------------------------------------- proxy de salida (15-dic)

    /** Servnet: la llamada va al servidor de la cuenta pero sale por su proxy. */
    public function test_guardar_con_proxy_de_salida_lo_manda_a_asterisk(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
            'sip_outbound_proxy' => ' 192.0.2.40:5080 ',
        ]);

        $r->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('192.0.2.40:5080', $this->gateway->llamadas[0][1]['outbound_proxy']);
        $this->assertSame('192.0.2.40:5080', VoipConfiguracion::find(1)->sip_outbound_proxy);
        $this->actingAs($this->usuario())->getJson('/cobranza/voip/configuracion')->assertOk()->assertJson(['sip_outbound_proxy' => '192.0.2.40:5080']);
    }

    public function test_dejar_el_proxy_vacio_lo_quita(): void
    {
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['sip_outbound_proxy' => '192.0.2.40']);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
            'sip_outbound_proxy' => '',
        ])->assertOk();

        $this->assertNull($this->gateway->llamadas[0][1]['outbound_proxy']);
        $this->assertNull(VoipConfiguracion::find(1)->sip_outbound_proxy);
    }

    public function test_proxy_mal_escrito_no_se_guarda(): void
    {
        $this->linea('activa', true);
        foreach (['sip:192.0.2.40;lr', "192.0.2.40\r\nX: y", '192.0.2.40:99999', 'proxy con espacio'] as $proxy) {
            $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
                'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
                'sip_outbound_proxy' => $proxy,
            ]);

            $r->assertStatus(422)->assertJsonValidationErrors('sip_outbound_proxy');
        }
        $this->assertSame([], $this->gateway->llamadas);
        $this->assertNull(VoipConfiguracion::find(1)->sip_outbound_proxy);
    }

    public function test_proxy_que_no_existe_no_se_guarda(): void
    {
        $this->linea('activa', true);
        $this->app->instance(\App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas::class, new \App\Modules\Addons\CobranzaBlaster\Services\PruebaLineaCampanas(
            new class extends \App\Modules\Core\Voice\AmiClient {
                public function __construct()
                {
                }
            },
            fn (string $host) => [],
        ));

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
            'sip_outbound_proxy' => 'proxy.no-existe.test',
        ]);

        $r->assertStatus(422)->assertJsonValidationErrors('sip_outbound_proxy');
        $this->assertStringContainsString('proxy.no-existe.test', $r->json('errors.sip_outbound_proxy.0'));
        $this->assertSame([], $this->gateway->llamadas);
    }

    public function test_activar_la_da_de_alta_con_su_proxy(): void
    {
        $this->linea('inactiva', false);
        VoipConfiguracion::find(1)->update(['sip_outbound_proxy' => '192.0.2.40']);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true])->assertOk();

        $this->assertSame('192.0.2.40', $this->gateway->llamadas[0][1]['outbound_proxy']);
    }

    public function test_probar_conexion_manda_el_proxy(): void
    {
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['sip_outbound_proxy' => '192.0.2.40']);
        $prueba = $this->pruebaFalsa();

        $this->actingAs($this->usuario())->getJson('/cobranza/voip/test')->assertOk();

        $this->assertSame('192.0.2.40', $prueba->pedidos[0]['proxy']);
    }

    // ---------------------------------------------------------------- salir por la IP pública (17-dic)

    /** Irving: elegir la IP de salida. Solo cambia la IP: la cuenta y el proxy siguen igual. */
    public function test_salir_por_la_ip_publica_lo_manda_a_asterisk(): void
    {
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
            'sip_outbound_proxy' => '192.0.2.40', 'sip_salida' => 'publica',
        ]);

        $r->assertOk()->assertJson(['ok' => true]);
        $cfg = $this->gateway->llamadas[0][1];
        $this->assertSame('transport-externo', $cfg['transporte']);
        $this->assertSame('192.0.2.50', $cfg['ip_salida']);
        $this->assertSame('192.0.2.40', $cfg['outbound_proxy']);
        $this->assertSame('cuenta-prueba', $cfg['username']);
        $this->assertSame('publica', VoipConfiguracion::find(1)->sip_salida);
        $this->actingAs($this->usuario())->getJson('/cobranza/voip/configuracion')->assertOk()
            ->assertJson(['sip_salida' => 'publica', 'ip_publica' => '192.0.2.50']);
    }

    public function test_por_la_ip_privada_no_manda_transporte(): void
    {
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['sip_salida' => 'publica']);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
            'sip_salida' => 'privada',
        ])->assertOk();

        $this->assertNull($this->gateway->llamadas[0][1]['transporte']);
        $this->assertNull($this->gateway->llamadas[0][1]['ip_salida']);
        $this->assertSame('privada', VoipConfiguracion::find(1)->sip_salida);
    }

    /** Sin IP pública en la central (sin ASTERISK_BIND_EXTERNO) no se puede elegir, y no se toca Asterisk. */
    public function test_sin_ip_publica_no_se_puede_elegir(): void
    {
        foreach (['', '0.0.0.0:5080'] as $bind) {
            config(['voip.asterisk.bind_externo' => $bind]);
            $this->linea('activa', true);
            $this->gateway->llamadas = [];

            $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
                'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
                'sip_salida' => 'publica',
            ]);

            $r->assertStatus(422)->assertJsonValidationErrors('sip_salida');
            $this->assertStringContainsString('IP privada', $r->json('errors.sip_salida.0'));
            $this->assertSame([], $this->gateway->llamadas, $bind);
            $this->assertSame('privada', VoipConfiguracion::find(1)->sip_salida, $bind);
            $this->actingAs($this->usuario())->getJson('/cobranza/voip/configuracion')->assertOk()->assertJson(['ip_publica' => null]);
        }
    }

    /** Sin línea guardada todavía, la pantalla igual sabe si la central tiene IP pública. */
    public function test_sin_linea_guardada_dice_si_hay_ip_publica(): void
    {
        VoipConfiguracion::query()->delete();
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);

        $this->actingAs($this->usuario())->getJson('/cobranza/voip/configuracion')->assertOk()
            ->assertJsonMissingPath('id')->assertJson(['ip_publica' => '192.0.2.50']);
    }

    public function test_un_valor_raro_de_salida_no_se_guarda(): void
    {
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);
        $this->linea('activa', true);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
            'sip_salida' => 'transport-externo',
        ])->assertStatus(422)->assertJsonValidationErrors('sip_salida');

        $this->assertSame([], $this->gateway->llamadas);
    }

    /** Una pantalla vieja que no manda el campo no cambia la salida guardada. */
    public function test_sin_el_campo_se_conserva_la_salida(): void
    {
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);
        $this->linea('activa', true);
        VoipConfiguracion::find(1)->update(['sip_salida' => 'publica']);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
        ])->assertOk();

        $this->assertSame('publica', VoipConfiguracion::find(1)->sip_salida);
        $this->assertSame('transport-externo', $this->gateway->llamadas[0][1]['transporte']);
    }

    public function test_activar_la_da_de_alta_por_la_ip_elegida(): void
    {
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);
        $this->linea('inactiva', false);
        VoipConfiguracion::find(1)->update(['sip_salida' => 'publica']);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true])->assertOk();

        $this->assertSame('transport-externo', $this->gateway->llamadas[0][1]['transporte']);
        $this->assertSame('192.0.2.50', $this->gateway->llamadas[0][1]['ip_salida']);
    }

    public function test_probar_conexion_revisa_el_transporte_elegido(): void
    {
        config(['voip.asterisk.bind_externo' => '192.0.2.50:5080']);
        $this->linea('activa', true);
        $prueba = $this->pruebaFalsa();

        $this->actingAs($this->usuario())->getJson('/cobranza/voip/test')->assertOk();
        VoipConfiguracion::find(1)->update(['sip_salida' => 'publica']);
        $this->actingAs($this->usuario())->getJson('/cobranza/voip/test')->assertOk();

        $this->assertSame(['transport-udp', 'transport-externo'], array_column($prueba->pedidos, 'transporte'));
    }

    /** Cada prueba le manda un intento al proveedor: 6 por minuto. */
    public function test_probar_conexion_tiene_limite(): void
    {
        $this->linea('activa', true);
        $this->pruebaFalsa();
        $u = $this->usuario();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($u)->getJson('/cobranza/voip/test')->assertOk();
        }
        $this->actingAs($u)->getJson('/cobranza/voip/test')->assertStatus(429);
    }

    /** De por IP a usuario y contraseña: la contraseña se borró, así que hay que escribirla. */
    public function test_volver_a_contrasena_la_pide(): void
    {
        $this->linea('activa', true);
        $u = $this->usuario();
        $this->actingAs($u)->postJson('/cobranza/voip/configuracion', ['sip_host' => '192.0.2.20', 'por_ip' => true, 'callerid_nombre' => 'Prueba'])->assertOk();

        $r = $this->actingAs($u)->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'por_ip' => false, 'sip_username' => 'cuenta-prueba', 'callerid_nombre' => 'Prueba',
        ]);
        $r->assertStatus(422)->assertJsonValidationErrors('sip_secret');

        $bien = $this->actingAs($u)->postJson('/cobranza/voip/configuracion', [
            'sip_host' => '192.0.2.20', 'por_ip' => false, 'sip_username' => 'cuenta-prueba', 'sip_secret' => 'clave-nueva', 'callerid_nombre' => 'Prueba',
        ]);
        $bien->assertOk()->assertJson(['ok' => true]);
        $ultima = end($this->gateway->llamadas)[1];
        $this->assertFalse($ultima['por_ip']);
        $this->assertSame('clave-nueva', $ultima['secret']);
        $this->assertFalse(VoipConfiguracion::find(1)->por_ip);
    }

    /** Sin decir nada (pantallas o llamadas de antes) sigue siendo con usuario y contraseña. */
    public function test_sin_decir_por_ip_sigue_pidiendo_usuario(): void
    {
        $this->linea('activa', true);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/configuracion', ['sip_host' => '192.0.2.20', 'callerid_nombre' => 'Prueba']);

        $r->assertStatus(422)->assertJsonValidationErrors('sip_username');
        $this->assertFalse(VoipConfiguracion::find(1)->por_ip);
    }

    public function test_si_asterisk_falla_al_quitarla_las_campanas_igual_dejan_de_llamar(): void
    {
        $this->linea('activa', true);
        $this->gateway->fallaQuitar = true;

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => false]);

        $r->assertOk()->assertJson(['ok' => false, 'estado' => 'inactiva']);
        $this->assertStringContainsString('Las campañas ya no llaman', $r->json('msg'));
        $this->assertSame('inactiva', VoipConfiguracion::find(1)->estado);
    }

    public function test_si_asterisk_falla_al_activarla_queda_con_error(): void
    {
        $this->linea('inactiva', false);
        $this->gateway->fallaAlta = true;

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true]);

        $r->assertOk()->assertJson(['ok' => false, 'estado' => 'error']);
        $c = VoipConfiguracion::find(1);
        $this->assertSame('error', $c->estado);
        $this->assertNotNull(VoipConfiguracion::motivoSinLinea($c), 'con error no se llama');
    }

    public function test_activar_sin_contrasena_que_se_pueda_leer_no_la_da_de_alta(): void
    {
        $this->linea('inactiva', false, null);

        $r = $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true]);

        $r->assertStatus(422);
        $this->assertStringContainsString('contraseña', $r->json('message'));
        $this->assertSame([], $this->gateway->llamadas);
        $this->assertSame('inactiva', VoipConfiguracion::find(1)->estado);
    }

    public function test_si_alguien_mas_la_esta_cambiando_no_se_cruzan(): void
    {
        $this->linea('activa', true);
        $otro = \Illuminate\Support\Facades\Cache::lock('cobranza-voip-linea', 120);
        $this->assertTrue($otro->get());
        try {
            $u = $this->usuario();
            $this->actingAs($u)->postJson('/cobranza/voip/linea', ['activa' => false])->assertStatus(409);
            $this->actingAs($u)->postJson('/cobranza/voip/configuracion', [
                'sip_host' => '192.0.2.20', 'sip_port' => 5060, 'sip_username' => 'cuenta-nueva', 'callerid_nombre' => 'Prueba',
            ])->assertStatus(409);
        } finally {
            $otro->release();
        }

        $this->assertSame('activa', VoipConfiguracion::find(1)->estado);
        $this->assertSame('192.0.2.10', VoipConfiguracion::find(1)->sip_host);
        $this->assertSame([], $this->gateway->llamadas);
        // Suelto el candado, ya entra.
        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => false])->assertOk();
    }

    public function test_sin_permiso_no_cambia_nada(): void
    {
        $this->linea('activa', true);

        $this->actingAs($this->usuario([]))->postJson('/cobranza/voip/linea', ['activa' => false])->assertStatus(403);

        $this->assertSame('activa', VoipConfiguracion::find(1)->estado);
        $this->assertSame([], $this->gateway->llamadas);
    }

    public function test_sin_sesion_no_entra(): void
    {
        $this->linea('activa', true);

        $this->postJson('/cobranza/voip/linea', ['activa' => false])->assertStatus(401);
        $this->assertSame('activa', VoipConfiguracion::find(1)->estado);
    }

    public function test_pide_el_estado_deseado(): void
    {
        $this->linea('activa', true);

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', [])->assertStatus(422);
        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => 'tal vez'])->assertStatus(422);
        $this->assertSame('activa', VoipConfiguracion::find(1)->estado);
    }

    public function test_sin_linea_guardada_pide_guardarla_primero(): void
    {
        VoipConfiguracion::query()->delete();

        $this->actingAs($this->usuario())->postJson('/cobranza/voip/linea', ['activa' => true])->assertStatus(422);
        $this->assertSame([], $this->gateway->llamadas);
    }

    public function test_probar_conexion_con_la_linea_apagada_lo_dice(): void
    {
        $this->linea('inactiva', false);

        $this->actingAs($this->usuario())->getJson('/cobranza/voip/test')
            ->assertOk()->assertJson(['desactivada' => true, 'registrado' => false, 'titulo' => 'Línea desactivada']);
    }

    public function test_el_sandbox_no_llama_con_la_linea_apagada(): void
    {
        Queue::fake();
        Bus::fake();
        $this->linea('inactiva', false);
        $campana = DB::table('cobranza_campanas')->insertGetId(array_intersect_key([
            'nombre' => 'Prueba línea', 'tipo' => 'cobranza', 'estado' => 'borrador', 'solo_deudores' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('cobranza_campanas'))));

        $r = $this->actingAs($this->usuario(['cobranza.manage']))
            ->postJson('/cobranza/sandbox/probar', ['campana_id' => $campana, 'contactos' => [1]]);

        $r->assertStatus(422);
        $this->assertStringContainsString('desactivada', $r->json('error'));
        Queue::assertNothingPushed();
        Bus::assertNothingDispatched();
    }

    /** La desactivan mientras el Sandbox marca: la que ya salió sigue, las que faltan no salen. */
    public function test_si_la_desactivan_mientras_el_sandbox_llama_las_que_faltan_no_salen(): void
    {
        $this->linea('activa', true);
        $campana = DB::table('cobranza_campanas')->insertGetId([
            'nombre' => 'Prueba línea', 'tipo' => 'cobranza', 'estado' => 'borrador', 'solo_deudores' => 0,
            'audio_mensaje' => 'Mensaje de prueba.', 'max_canales_simultaneos' => 10, 'max_intentos' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ids = [];
        foreach (['0000000001', '0000000002', '0000000003'] as $tel) {
            $contacto = DB::table('cobranza_sandbox_contactos')->insertGetId([
                'nombre' => 'Prueba', 'telefono' => $tel, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[] = DB::table('cobranza_llamadas')->insertGetId([
                'campana_id' => $campana, 'prueba' => 1, 'sandbox_contacto_id' => $contacto, 'telefono' => $tel,
                'intentos' => 0, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $ami = new AmiDePrueba(fn () => VoipConfiguracion::whereKey(1)->update(['estado' => 'inactiva', 'activa' => false]));

        (new ProbarCampanaJob($campana, $ids))->handle($ami, new TtsDePrueba());

        $this->assertSame([$ids[0]], $ami->marcadas, 'solo la primera salió');
        $estados = DB::table('cobranza_llamadas')->whereIn('id', $ids)->orderBy('id')->pluck('estado')->all();
        $this->assertSame(['marcando', 'fallida', 'fallida'], $estados);
        $error = json_decode((string) DB::table('cobranza_llamada_eventos')->where('llamada_id', $ids[1])->value('payload'), true)['error'] ?? '';
        $this->assertStringContainsString('desactivada', $error);
    }

    public function test_el_motivo_distingue_apagada_de_sin_aplicar(): void
    {
        $this->assertStringContainsString('no está configurada', VoipConfiguracion::motivoSinLinea(null));
        $this->assertNull(VoipConfiguracion::motivoSinLinea(new VoipConfiguracion(['estado' => 'activa'])));
        $this->assertStringContainsString('desactivada', VoipConfiguracion::motivoSinLinea(new VoipConfiguracion(['estado' => 'inactiva'])));
        $this->assertStringContainsString('no está aplicada', VoipConfiguracion::motivoSinLinea(new VoipConfiguracion(['estado' => 'error'])));
    }

    /** El gateway de verdad contra tablas ps_* temporales: solo se va la línea de Campañas. */
    public function test_quitar_la_linea_no_toca_las_troncales_de_voip(): void
    {
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        $rt = DB::connection('asterisk_rt');
        foreach (['ps_endpoints', 'ps_aors', 'ps_auths', 'ps_registrations'] as $t) {
            $rt->statement("CREATE TEMPORARY TABLE {$t} (id VARCHAR(40) PRIMARY KEY)");
        }
        $rt->statement('CREATE TEMPORARY TABLE ps_endpoint_id_ips (id VARCHAR(40) PRIMARY KEY, endpoint VARCHAR(40), `match` VARCHAR(80))');
        foreach (['servnet', 'trunk_2'] as $id) {
            $rt->table('ps_endpoints')->insert(['id' => $id]);
            $rt->table('ps_endpoint_id_ips')->insert(['id' => $id, 'endpoint' => $id, 'match' => '192.0.2.10']);
        }
        $rt->table('ps_aors')->insert([['id' => 'servnet-aor'], ['id' => 'trunk_2']]);
        $rt->table('ps_auths')->insert([['id' => 'servnet-auth'], ['id' => 'trunk_2_auth']]);
        $rt->table('ps_registrations')->insert(['id' => 'servnet']);

        config(['voip.trunk_endpoint_id' => 'servnet', 'voip.trunk_auth_id' => 'servnet-auth', 'voip.trunk_aor_id' => 'servnet-aor']);
        $real = new VoiceGateway($this->createMock(AmiClient::class));
        $real->removeTrunk();
        $real->removeTrunk(); // otra vez: no truena

        $this->assertSame(['trunk_2'], $rt->table('ps_endpoints')->pluck('id')->all());
        $this->assertSame(['trunk_2'], $rt->table('ps_aors')->pluck('id')->all());
        $this->assertSame(['trunk_2_auth'], $rt->table('ps_auths')->pluck('id')->all());
        $this->assertSame(['trunk_2'], $rt->table('ps_endpoint_id_ips')->pluck('id')->all());
        $this->assertSame(0, $rt->table('ps_registrations')->count());
    }
}

/** Anota qué se pidió a Asterisk sin tocarlo. */
class GatewayDePrueba extends VoiceGateway
{
    public array $llamadas = [];

    public bool $fallaQuitar = false;

    public bool $fallaAlta = false;

    public function __construct()
    {
    }

    public function configureTrunk(array $cfg): array
    {
        if ($this->fallaAlta) {
            throw new \RuntimeException('Asterisk no contesta (prueba)');
        }
        $this->llamadas[] = ['alta', $cfg];

        return ['ok' => true, 'warnings' => [], 'ips' => '192.0.2.10'];
    }

    public function removeTrunk(): void
    {
        if ($this->fallaQuitar) {
            throw new \RuntimeException('Asterisk no contesta (prueba)');
        }
        $this->llamadas[] = ['baja'];
    }
}

class PlanDePrueba extends DialplanGeneratorService
{
    public int $veces = 0;

    public function __construct()
    {
    }

    public function regenerar(): void
    {
        $this->veces++;
    }
}

/** AMI de mentira: anota a quién marca y, tras la primera, corre lo que se le pida (apagar la línea). */
class AmiDePrueba extends AmiConnectionService
{
    public array $marcadas = [];

    public function __construct(private ?\Closure $trasLaPrimera = null)
    {
    }

    public function connect(bool $eventos = true): bool
    {
        return true;
    }

    public function isConnected(): bool
    {
        return true;
    }

    public function disconnect(): void
    {
    }

    public function originate(string $telefono, string $audioPath, int $llamadaId, string $clienteNombre, ?string $channelId = null, array $variables = []): array
    {
        $this->marcadas[] = $llamadaId;
        if (count($this->marcadas) === 1 && $this->trasLaPrimera) {
            ($this->trasLaPrimera)();
        }

        return ['success' => true, 'channel' => 'PJSIP/prueba-0001'];
    }
}

class TtsDePrueba extends CobranzaTtsService
{
    public function __construct()
    {
    }

    public function generateAudioCached(string $slot, string $texto, array $voz = []): string
    {
        return 'cobranza/prueba';
    }

    public function ultimoError(): ?string
    {
        return null;
    }
}
