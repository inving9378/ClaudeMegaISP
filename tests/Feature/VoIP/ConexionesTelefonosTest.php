<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas;
use App\Modules\Core\Voice\AmiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 18-dic: Grupos de timbrado pintaba en gris («sin teléfono conectado») a miembros que sí tenían teléfono, y
 * el «Diagnóstico» decía «conectados 0 de N ✘ nadie puede contestar». conexiones() juntaba los contactos en un
 * arreglo con la extensión de llave, y PHP vuelve entero una llave como «1001»: llegaba 1001 y la pantalla
 * lo comparaba (estricto) contra el texto «1001». Ahora la lista es de textos, igual que el número de la
 * extensión. ps_contacts es TEMPORARY en la base de pruebas (nunca la central de dev); números sintéticos.
 *
 * 24-dic: un registro vigente no es un teléfono que contesta. Al teléfono que sigue registrado pero ya no le
 * responde a Asterisk (se le cayó la red en silencio) ni siquiera se le manda la llamada, y aquí seguía saliendo
 * «Conectada» hasta que vencía el registro (10 min en el teléfono web). La consola de Asterisk es de mentira.
 */
class ConexionesTelefonosTest extends TestCase
{
    /** La consola de Asterisk de mentira: qué contesta a «pjsip show contacts» y cuántas veces se le preguntó. */
    private object $consola;

    protected function setUp(): void
    {
        parent::setUp();
        $this->consola = new class extends AmiClient {
            public ?string $contactos = '';
            public array $comandos = [];

            public function __construct()
            {
            }

            public function comando(string $comando): string
            {
                $this->comandos[] = $comando;
                if ($this->contactos === null) {
                    throw new \RuntimeException('AMI connect failed: [111] Connection refused');
                }

                return $this->contactos;
            }
        };
        $this->app->instance(AmiClient::class, $this->consola);
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', (string) $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE ps_contacts (id VARCHAR(255) PRIMARY KEY,
            endpoint VARCHAR(40) NULL, user_agent VARCHAR(255) NULL, expiration_time BIGINT NULL)');

        // Dos con teléfono ahora (uno con número y otro con nombre), uno cuyo registro ya venció.
        $this->contacto('8801', 'Grandstream GXP1610 1.0.4.10', time() + 300);
        $this->contacto('prueba-web', 'Z 5.6.6 v2.10.20.5', time() + 300);
        $this->contacto('8802', 'Yealink SIP-T21P', time() - 60);

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\User::findOrFail($id));
    }

    protected function tearDown(): void
    {
        DB::connection('asterisk_rt')->statement('DROP TEMPORARY TABLE IF EXISTS ps_contacts');
        parent::tearDown();
    }

    /** Un contacto como lo guarda Asterisk: `<extensión>^3B@<md5>`; `$n` distingue dos teléfonos de la misma extensión. */
    private function contacto(string $endpoint, string $agente, int $vence, int $n = 1): void
    {
        DB::connection('asterisk_rt')->table('ps_contacts')->insert([
            'id' => "{$endpoint}^3B@" . md5("{$endpoint}-{$n}"), 'endpoint' => $endpoint, 'user_agent' => $agente, 'expiration_time' => $vence,
        ]);
    }

    /** Lo que la consola contestó se guarda unos segundos: entre un paso y otro de una prueba, se olvida. */
    private function consolaDice(?string $contactos): void
    {
        $this->consola->contactos = $contactos;
        Cache::forget(AsteriskProvisioningService::CACHE_SIN_RESPUESTA);
    }

    private static function ordenadas(array $extensiones): array
    {
        sort($extensiones, SORT_STRING);

        return $extensiones;
    }

    /** La salida de «pjsip show contacts» de Asterisk 22 con estos contactos: [extensión, estado, cuál teléfono (1)]. */
    private static function listado(array $estados): string
    {
        $s = "\n  Contact:  <Aor/ContactUri..............................> <Hash....> <Status> <RTT(ms)..>\n"
            . "==========================================================================================\n\n";
        foreach ($estados as $fila) {
            [$extension, $estado, $n] = $fila + [2 => 1];
            // La huella: los 10 primeros caracteres del md5 del id del contacto.
            $s .= sprintf("  Contact:  %-47s %s %-8s %9s\n", "{$extension}/sip:{$extension}@192.0.2.10:5060;transport=ws", substr(md5("{$extension}-{$n}"), 0, 10),
                $estado, $estado === 'Avail' ? '12.345' : 'nan');
        }

        return $s . "\nObjects found: " . count($estados) . "\n";
    }

    public function test_el_telefono_registrado_que_ya_no_responde_no_cuenta_como_conectado(): void
    {
        $this->contacto('8804', 'JsSIP 3.13.8', time() + 500);
        $this->consolaDice(self::listado([['8801', 'Avail'], ['prueba-web', 'NonQual'], ['8804', 'Unavail']]));

        [$conectadas, $agentes] = app(AsteriskProvisioningService::class)->conexiones();

        $this->assertSame(['8801', 'prueba-web'], $conectadas, 'la 8804 sigue registrada, pero Asterisk dice que no responde');
        $this->assertArrayNotHasKey('8804', $agentes);
        $this->assertSame(['pjsip show contacts'], $this->consola->comandos);

        // Lo mismo en las pantallas y en el Diagnóstico… sin volver a preguntarle a la consola cada vez.
        $this->assertSame(['8801', 'prueba-web'], $this->getJson('/voip/extensiones/estados')->assertOk()->json('conectadas'));
        $this->assertArrayNotHasKey('8804', $this->getJson('/voip/extensiones/estados')->json('equipos'));
        $this->assertSame(['8801', 'prueba-web'], $this->getJson('/voip/grupos-timbrado/estados')->assertOk()->json('conectadas'));
        $this->assertCount(1, $this->consola->comandos, 'cuatro consultas seguidas, una sola pregunta a la consola');
    }

    /**
     * Revisión del 24-dic: Extensiones y Grupos consultan cada 10 s desde cada pantalla abierta, y cada consulta
     * abría una sesión con la consola de Asterisk. Ahora comparten la respuesta 5 s; y si la consola no contesta,
     * medio minuto sin insistir (cada intento puede tardar segundos y anotaba un aviso por consulta).
     */
    public function test_a_la_consola_se_le_pregunta_poco_y_si_no_contesta_no_se_insiste(): void
    {
        $this->contacto('8804', 'JsSIP 3.13.8', time() + 500);
        $servicio = app(AsteriskProvisioningService::class);
        $this->consolaDice(self::listado([['8804', 'Unavail']]));

        $servicio->conexiones();
        $servicio->conexiones();
        $this->assertCount(1, $this->consola->comandos);
        $this->travel(6)->seconds();
        $this->assertNotContains('8804', $servicio->conexiones()[0]);
        $this->assertCount(2, $this->consola->comandos, 'pasados 5 s se vuelve a preguntar');

        // El teléfono mudo se vuelve a conectar: trae un contacto nuevo y cuenta desde ya, aunque la última
        // respuesta de la consola (todavía guardada) siga diciendo que el contacto anterior no responde.
        DB::connection('asterisk_rt')->table('ps_contacts')->where('endpoint', '8804')->delete();
        $this->contacto('8804', 'JsSIP 3.13.8', time() + 600, 2);
        $this->assertContains('8804', $servicio->conexiones()[0]);
        $this->assertCount(2, $this->consola->comandos);

        // La consola deja de contestar: un intento, y medio minuto con la lista por registro.
        $this->travel(6)->seconds();
        $this->consola->contactos = null;
        $servicio->conexiones();
        $this->travel(20)->seconds();
        $this->assertContains('8804', $servicio->conexiones()[0]);
        $this->assertCount(3, $this->consola->comandos, 'no se insiste en cada consulta');
        $this->travel(11)->seconds();
        $servicio->conexiones();
        $this->assertCount(4, $this->consola->comandos);
        $this->travelBack();
    }

    public function test_solo_cuenta_el_no_responde_que_dice_asterisk(): void
    {
        $this->contacto('8804', 'JsSIP 3.13.8', time() + 500);
        $this->contacto('8805', 'JsSIP 3.13.8', time() + 500);
        $servicio = app(AsteriskProvisioningService::class);

        // Recién registrado o sin revisar («NonQual», «Unknown»), o que Asterisk todavía no lista: conectado.
        $this->consolaDice(self::listado([['8801', 'Avail'], ['8804', 'Unknown'], ['prueba-web', 'NonQual']]));
        $this->assertSame(['8801', '8804', '8805', 'prueba-web'], self::ordenadas($servicio->conexiones()[0]));

        // Dos teléfonos en la misma extensión: basta con que uno responda.
        $this->contacto('8804', 'Z 5.6.6', time() + 500, 2);
        $this->contacto('8805', 'Z 5.6.6', time() + 500, 2);
        $this->consolaDice(self::listado([['8804', 'Unavail', 1], ['8804', 'Avail', 2], ['8805', 'Unavail', 1], ['8805', 'Unavail', 2]]));
        $this->assertSame(['8801', '8804', 'prueba-web'], self::ordenadas($servicio->conexiones()[0]));
        $this->assertSame('Z 5.6.6', $servicio->conexiones()[1]['8804'], 'el equipo que se muestra es el que sí responde');

        // Una salida que no se entiende no descarta a nadie.
        $this->consolaDice("No such command 'pjsip show contacts'");
        $this->assertSame(['8801', '8804', '8805', 'prueba-web'], self::ordenadas($servicio->conexiones()[0]));
    }

    public function test_si_la_consola_de_asterisk_no_contesta_se_queda_la_lista_por_registro(): void
    {
        $this->contacto('8804', 'JsSIP 3.13.8', time() + 500);
        $this->consolaDice(null);   // la consola no contesta

        $this->assertSame(['8801', '8804', 'prueba-web'], self::ordenadas(app(AsteriskProvisioningService::class)->conexiones()[0]));
        $this->assertContains('8804', $this->getJson('/voip/extensiones/estados')->assertOk()->json('conectadas'));
    }

    public function test_sin_nadie_registrado_no_se_le_pregunta_a_asterisk(): void
    {
        DB::connection('asterisk_rt')->table('ps_contacts')->delete();

        $this->assertSame([[], []], app(AsteriskProvisioningService::class)->conexiones());
        $this->assertSame([], $this->consola->comandos);
    }

    public function test_la_lista_de_conectadas_trae_textos_como_el_numero_de_la_extension(): void
    {
        [$conectadas, $agentes] = app(AsteriskProvisioningService::class)->conexiones();

        $this->assertSame(['8801', 'prueba-web'], $conectadas);
        $this->assertSame('Grandstream GXP1610 1.0.4.10', $agentes['8801']);
        $this->assertSame('Z 5.6.6 v2.10.20.5', $agentes['prueba-web']);
    }

    public function test_grupos_de_timbrado_recibe_las_conectadas_como_texto(): void
    {
        $json = $this->getJson('/voip/grupos-timbrado/estados')->assertOk()->getContent();

        // Lo que compara la pantalla: "8801" (texto), no 8801 (número).
        $this->assertSame(['8801', 'prueba-web'], json_decode($json, true)['conectadas']);
        $this->assertStringContainsString('"conectadas":["8801","prueba-web"]', $json);
    }

    public function test_extensiones_recibe_las_conectadas_como_texto_y_su_equipo(): void
    {
        $json = $this->getJson('/voip/extensiones/estados')->assertOk()->getContent();
        $body = json_decode($json, true);

        $this->assertStringContainsString('"conectadas":["8801","prueba-web"]', $json);
        $this->assertSame('fisico', $body['equipos']['8801']['tipo']);
        $this->assertSame('softphone', $body['equipos']['prueba-web']['tipo']);
    }

    /** 18-dic: la pantalla vuelve a preguntar en cuanto un teléfono web se registra; antes había 10 s de caché. */
    public function test_extensiones_ve_al_telefono_recien_registrado_sin_esperar(): void
    {
        $this->assertStringNotContainsString('"8803"', $this->getJson('/voip/extensiones/estados')->assertOk()->getContent());

        $this->contacto('8803', 'JsSIP 3.13.8', time() + 600);

        $this->assertContains('8803', $this->getJson('/voip/extensiones/estados')->assertOk()->json('conectadas'));
    }

    public function test_el_diagnostico_cuenta_a_los_miembros_conectados(): void
    {
        DB::table('voip_extensiones')->whereIn('numero', ['8801', '8802'])->delete();
        $conectada = Extension::create(['numero' => '8801', 'nombre' => 'Prueba conectada', 'secret' => Str::random(16)]);
        $vencida   = Extension::create(['numero' => '8802', 'nombre' => 'Prueba vencida', 'secret' => Str::random(16)]);
        DB::table('voip_grupos_timbrado')->update(['activo' => false]);
        $grupo = GrupoTimbrado::create(['nombre' => 'Prueba ' . Str::random(8), 'estrategia' => 'ringall', 'es_cola' => false,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => true]);
        $grupo->extensiones()->attach([$conectada->id => ['orden' => 0], $vencida->id => ['orden' => 1]]);

        $m = new \ReflectionMethod(DiagnosticoLlamadas::class, 'telefonos');
        $m->setAccessible(true);
        $lineas = $m->invoke(app(DiagnosticoLlamadas::class));

        $this->assertContains('== Teléfonos conectados a esta central: 2', $lineas);
        $this->assertContains("Grupo «{$grupo->nombre}» (grupo-{$grupo->id}): conectados 1 de 2 → 8801", $lineas);
    }
}
