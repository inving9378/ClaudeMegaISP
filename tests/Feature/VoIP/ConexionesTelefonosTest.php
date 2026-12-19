<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas;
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
 */
class ConexionesTelefonosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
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

    private function contacto(string $endpoint, string $agente, int $vence): void
    {
        DB::connection('asterisk_rt')->table('ps_contacts')->insert([
            'id' => "{$endpoint};@" . Str::random(12), 'endpoint' => $endpoint, 'user_agent' => $agente, 'expiration_time' => $vence,
        ]);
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
