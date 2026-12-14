<?php

namespace Tests\Feature\VoIP;

use App\Models\User;
use App\Modules\Addons\VoIP\Console\ImportarQueueLogCommand;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\SincronizadorAsterisk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Auditoría de llamadas (11-dic). La conexión de Asterisk (asterisk_rt) no se deshace con la
 * transacción: aquí apunta a tablas TEMPORARY de la base de pruebas, nunca a la central de dev.
 */
class AuditoriaLlamadasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function asteriskDePrueba(): \Illuminate\Database\Connection
    {
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        $rt = DB::connection('asterisk_rt');
        $rt->statement('CREATE TEMPORARY TABLE ps_endpoints (id VARCHAR(40) PRIMARY KEY, identify_by VARCHAR(40) NULL)');
        $rt->statement('CREATE TEMPORARY TABLE ps_endpoint_id_ips (id VARCHAR(40) PRIMARY KEY, endpoint VARCHAR(40), `match` VARCHAR(80))');

        return $rt;
    }

    private function soloPorIp(bool $aplicar, string $id, string $quien, ?Troncal $troncal): array
    {
        $s = app(SincronizadorAsterisk::class);
        $ep = DB::connection('asterisk_rt')->table('ps_endpoints')->where('id', $id)->first();
        $m = new \ReflectionMethod($s, 'soloPorIp');
        $m->invoke($s, $aplicar, $id, $quien, $ep, $troncal);

        $leer = fn (string $p) => (new \ReflectionProperty($s, $p))->getValue($s);

        return ['tareas' => $leer('tareas'), 'pendientes' => $leer('pendientes'), 'fallas' => $leer('fallas')];
    }

    public function test_una_troncal_que_aceptaba_el_from_pasa_a_reconocerse_solo_por_ip(): void
    {
        // Antes: «ip,username». Cualquiera en internet entraba con «From: trunk_2».
        $rt = $this->asteriskDePrueba();
        $rt->table('ps_endpoints')->insert(['id' => 'trunk_2', 'identify_by' => 'ip,username']);
        $rt->table('ps_endpoint_id_ips')->insert(['id' => 'trunk_2', 'endpoint' => 'trunk_2', 'match' => '192.0.2.10']);

        $revision = $this->soloPorIp(false, 'trunk_2', 'Troncal «Prueba»', new Troncal(['host' => '192.0.2.10']));
        $this->assertCount(1, $revision['tareas'], 'la revisión lo anuncia');
        $this->assertSame('ip,username', $rt->table('ps_endpoints')->where('id', 'trunk_2')->value('identify_by'), 'revisar no cambia nada');

        $hecho = $this->soloPorIp(true, 'trunk_2', 'Troncal «Prueba»', new Troncal(['host' => '192.0.2.10']));
        $this->assertSame([], $hecho['fallas']);
        $this->assertSame(AsteriskProvisioningService::IDENTIFICAR_POR, $rt->table('ps_endpoints')->where('id', 'trunk_2')->value('identify_by'));
        $this->assertSame('ip', AsteriskProvisioningService::IDENTIFICAR_POR);
    }

    public function test_sin_ip_del_proveedor_se_le_pone_la_de_su_servidor(): void
    {
        // Revisión 4 (14-dic): antes solo pedía «vuelve a guardarla», y guardarla sin cambios no la tocaba en Asterisk.
        $rt = $this->asteriskDePrueba();
        $rt->table('ps_endpoints')->insert([['id' => 'trunk_4', 'identify_by' => 'ip,username'], ['id' => 'trunk_5', 'identify_by' => 'ip,username'],
            ['id' => 'servnet', 'identify_by' => 'ip,username']]);
        $rt->table('ps_endpoint_id_ips')->insert(['id' => 'trunk_4', 'endpoint' => 'trunk_4', 'match' => '']);
        $troncal = new Troncal(['host' => '192.0.2.44']);
        $troncal->id = 4;

        $revision = $this->soloPorIp(false, 'trunk_4', 'Troncal «Otra»', $troncal);
        $this->assertCount(1, $revision['tareas'], 'la revisión lo anuncia');
        $this->assertSame('', $rt->table('ps_endpoint_id_ips')->where('endpoint', 'trunk_4')->value('match'), 'revisar no cambia nada');

        $hecho = $this->soloPorIp(true, 'trunk_4', 'Troncal «Otra»', $troncal);
        $this->assertSame([], $hecho['fallas']);
        $this->assertSame([], $hecho['pendientes']);
        $this->assertSame('192.0.2.44', $rt->table('ps_endpoint_id_ips')->where('endpoint', 'trunk_4')->value('match'));
        $this->assertSame(AsteriskProvisioningService::IDENTIFICAR_POR, $rt->table('ps_endpoints')->where('id', 'trunk_4')->value('identify_by'));

        // Un servidor que no se encuentra: no se cambia (dejarían de entrar sus llamadas) y se dice qué revisar.
        $perdida = new Troncal(['host' => 'no-existe.invalid']);
        $perdida->id = 5;
        $r = $this->soloPorIp(true, 'trunk_5', 'Troncal «Perdida»', $perdida);
        $this->assertSame([], $r['tareas']);
        $this->assertCount(1, $r['pendientes']);
        $this->assertStringContainsString('revisa el servidor', $r['pendientes'][0]);
        $this->assertSame('ip,username', $rt->table('ps_endpoints')->where('id', 'trunk_5')->value('identify_by'));

        // La línea de Campañas se guarda en su pantalla: aquí no se avisa ni se toca.
        $linea = $this->soloPorIp(true, 'servnet', 'Línea de Campañas', null);
        $this->assertSame([], $linea['tareas']);
        $this->assertSame([], $linea['pendientes']);
    }

    public function test_la_que_ya_va_por_ip_no_genera_tareas(): void
    {
        $rt = $this->asteriskDePrueba();
        $rt->table('ps_endpoints')->insert(['id' => 'servnet', 'identify_by' => 'ip']);
        $rt->table('ps_endpoint_id_ips')->insert(['id' => 'servnet', 'endpoint' => 'servnet', 'match' => '192.0.2.20']);

        $r = $this->soloPorIp(true, 'servnet', 'Línea de Campañas', null);
        $this->assertSame([], $r['tareas']);
    }

    private function usuario(bool $conTelefono): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($conTelefono) {
            DB::table('voip_extensiones')->insert(array_intersect_key([
                'numero' => (string) random_int(10000000, 99999999), 'nombre' => 'Prueba', 'user_id' => $id, 'activo' => 1, 'secret' => 'x',
                'created_at' => now(), 'updated_at' => now(),
            ], array_flip(Schema::getColumnListing('voip_extensiones'))));
        }

        return User::findOrFail($id);
    }

    public function test_disponibilidad_solo_con_telefono_y_solo_numeros(): void
    {
        // 11-dic: cualquier cuenta preguntaba por cualquier nombre de Asterisk (troncales incluidas).
        Http::fake(['*' => Http::response(['state' => 'online'])]);

        $this->actingAs($this->usuario(false))->getJson('/voip/mi-telefono/disponibilidad/1001')->assertStatus(403);

        $conTelefono = $this->usuario(true);
        $this->actingAs($conTelefono)->getJson('/voip/mi-telefono/disponibilidad/servnet')
            ->assertOk()->assertJson(['disponible' => false, 'estado' => 'invalido']);
        $this->actingAs($conTelefono)->getJson('/voip/mi-telefono/disponibilidad/1001')
            ->assertOk()->assertJson(['disponible' => true]);
        Http::assertSentCount(1);

        // Su tope tiene contador propio: no gasta el de otras pantallas con tope por persona.
        $ruta = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->first(fn ($r) => $r->getName() === 'voip.mi-telefono.disponibilidad');
        $this->assertContains('throttle:120,1,voip-disponibilidad', $ruta->gatherMiddleware());
    }

    public function test_la_ficha_del_que_llama_tiene_tope(): void
    {
        $u = $this->usuario(true);
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($u)->getJson('/voip/mi-telefono/ficha/abc')->assertOk();
        }
        $this->actingAs($u)->getJson('/voip/mi-telefono/ficha/abc')->assertStatus(429);
    }

    public function test_el_importador_de_kpis_no_corre_dos_veces_a_la_vez(): void
    {
        // 11-dic: el cron y la pantalla de KPIs leían a la vez desde el mismo punto y duplicaban filas.
        $log = tempnam(sys_get_temp_dir(), 'queue_log');
        file_put_contents($log, time() . "|1765400000.1|cola_1|PJSIP/1001|ADDMEMBER|\n");
        config(['voip.queue_log_path' => $log]);
        $antes = DB::table('voip_queue_log')->count();

        $candado = Cache::lock(ImportarQueueLogCommand::CANDADO, 30);
        $this->assertTrue($candado->get());
        try {
            $this->artisan('megavoz:importar-queue-log')->expectsOutputToContain('otra importación')->assertSuccessful();
            $this->assertSame($antes, DB::table('voip_queue_log')->count(), 'no importó nada');
        } finally {
            $candado->release();
            @unlink($log);
        }
    }

    public function test_cambiar_el_numero_de_una_extension_actualiza_la_cola_de_su_grupo(): void
    {
        // 11-dic: la cola seguía llamando al número viejo (en dev, la cola de Atención a Clientes tenía
        // miembros que ya no existen y le faltaban los de ahora).
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'voip.extensiones.edit', 'guard_name' => 'web']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $u = $this->usuario(false);
        $u->givePermissionTo('voip.extensiones.edit');

        $viejo = '19' . random_int(10, 99);
        do { $nuevo = '19' . random_int(10, 99); } while ($nuevo === $viejo);
        DB::table('voip_extensiones')->whereIn('numero', [$viejo, $nuevo])->delete();
        $ext = DB::table('voip_extensiones')->insertGetId(array_intersect_key([
            'numero' => $viejo, 'nombre' => 'Prueba', 'activo' => 1, 'secret' => 'x', 'es_webrtc' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('voip_extensiones'))));
        $grupo = DB::table('voip_grupos_timbrado')->insertGetId(array_intersect_key([
            'nombre' => 'Cola de prueba', 'estrategia' => 'ringall', 'es_cola' => 1, 'ring_time' => 20,
            'destino_fallback' => 'colgar', 'activo' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('voip_grupos_timbrado'))));
        DB::table('voip_grupo_extension')->insert(['grupo_id' => $grupo, 'extension_id' => $ext]);

        $prov = new ProvisionadorDePrueba();
        $this->app->instance(AsteriskProvisioningService::class, $prov);
        $plan = new PlanAuditoria();
        $this->app->instance(\App\Modules\Addons\VoIP\Services\DialplanGeneratorService::class, $plan);

        $this->actingAs($u)->putJson("/voip/extensiones/{$ext}", ['numero' => $nuevo, 'nombre' => 'Prueba'])->assertOk();

        $this->assertSame([[$grupo, [$nuevo]]], $prov->colas, 'la cola quedó con el número nuevo');
        $this->assertSame(1, $plan->veces);

        // Sin cambiar el número no se toca la cola.
        $this->actingAs($u)->putJson("/voip/extensiones/{$ext}", ['numero' => $nuevo, 'nombre' => 'Otro nombre'])->assertOk();
        $this->assertCount(1, $prov->colas);
    }

    public function test_adivinar_los_apellidos_llamando_varias_veces_tiene_tope(): void
    {
        // 11-dic: los 6 intentos eran por llamada; colgando y volviendo a llamar se probaban los
        // apellidos más comunes hasta atinar.
        $V = \App\Modules\Addons\VoIP\Services\Voz\VerificacionTitular::class;
        $id = random_int(100000, 999999);
        $titular = ['found' => true, 'id' => $id, 'nombres' => 'JUAN CARLOS', 'apellidos' => 'PÉREZ LÓPEZ'];
        $otro = ['found' => true, 'id' => $id + 1, 'nombres' => 'ANA', 'apellidos' => 'RUIZ SOTO'];
        Cache::forget("voz-verificacion-fallas:{$id}");

        // Platicar sin decir el nombre no cuenta como intento.
        for ($i = 0; $i < 10; $i++) {
            $this->assertFalse($V::conTope([], '¿Cuánto debo este mes?', $titular));
        }
        $this->assertTrue($V::conTope([], 'Soy Juan Pérez López', $titular), 'sin intentos fallidos, verifica');

        // Una llamada por intento, como haría quien adivina.
        foreach (['García Hernández', 'Martínez Rodríguez', 'González Sánchez', 'Ramírez Torres', 'Flores Rivera', 'Gómez Díaz'] as $par) {
            $this->assertFalse($V::conTope([], "Soy Juan {$par}", $titular));
        }
        $this->assertFalse($V::conTope([], 'Soy Juan Pérez López', $titular), 'agotados los intentos, ya no verifica por voz');
        // Revisión 4: la frase correcta que se rechazó por el tope no verifica en el turno siguiente.
        $this->assertFalse($V::conTope([['rol' => 'user', 'contenido' => 'Soy Juan Pérez López']], 'oiga', $titular), 'lo ya dicho tampoco se salta el tope');
        $guardado = Cache::get("voz-verificacion-fallas:{$id}");
        $this->assertSame(6, $guardado['n']);
        $this->assertGreaterThan(now()->getTimestamp(), $guardado['vence'], 'la cuenta guarda cuándo vence');
        $this->assertLessThanOrEqual(now()->addDay()->getTimestamp(), $guardado['vence']);
        $this->assertTrue($V::conTope([], 'Ana Ruiz Soto', $otro), 'otra cuenta no se afecta');

        // Quien ya lo dijo en esta llamada sigue verificado.
        $this->assertTrue($V::conTope([['rol' => 'user', 'contenido' => 'Ana Ruiz Soto']], '¿y mi saldo?', $otro));

        // «Probar asistente» no cuenta intentos: no bloquea a un cliente real.
        Cache::forget('voz-verificacion-fallas:' . ($id + 1));
        for ($i = 0; $i < 10; $i++) {
            $this->assertFalse($V::conTope([], 'Ana García López', $otro, false));
        }
        $this->assertTrue($V::conTope([], 'Ana Ruiz Soto', $otro));
        Cache::forget("voz-verificacion-fallas:{$id}");
        Cache::forget('voz-verificacion-fallas:' . ($id + 1));
    }
}

class ProvisionadorDePrueba extends AsteriskProvisioningService
{
    public array $colas = [];

    public function __construct()
    {
    }

    public function provisionarExtension(\App\Modules\Addons\VoIP\Models\Extension $ext): void
    {
    }

    public function desprovisionarExtension(\App\Modules\Addons\VoIP\Models\Extension $ext): void
    {
    }

    public function provisionarCola(\App\Modules\Addons\VoIP\Models\GrupoTimbrado $grupo): void
    {
        $this->colas[] = [$grupo->id, $grupo->extensiones->pluck('numero')->all()];
    }
}

class PlanAuditoria extends \App\Modules\Addons\VoIP\Services\DialplanGeneratorService
{
    public int $veces = 0;

    public function regenerar(): void
    {
        $this->veces++;
    }
}
