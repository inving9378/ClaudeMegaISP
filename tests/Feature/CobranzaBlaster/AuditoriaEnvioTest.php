<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Models\User;
use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Auditoría de llamadas (11-dic): cómo salen las llamadas de Campañas. Nada llega a Asterisk: el AMI
 * y la voz son de mentira y asterisk_rt apunta a nada. Los teléfonos son de prueba (0000…).
 */
class AuditoriaEnvioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // 21-dic: el Sandbox graba el historial SIP por la consola: aquí es de mentira.
        $this->app->instance(\App\Modules\Core\Voice\AmiClient::class, new Apoyo\ConsolaFalsa());
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        config(['database.connections.asterisk_rt' => ['driver' => 'sqlite', 'database' => '/nada/no-existe.sqlite', 'prefix' => '']]);
        DB::purge('asterisk_rt');
        // Que la pasada no se encuentre llamadas «marcando» de otras pruebas (todo se deshace al final).
        DB::table('cobranza_llamadas')->where('estado', 'marcando')->update(['estado' => 'fallida']);
        $this->addon(true);
        $this->linea();
        $this->autor = $this->usuario([])->id;
    }

    private int $autor;

    private function addon(bool $encendido): void
    {
        DB::table('module_registry')->where('slug', BlastCampanaJob::ADDON)->delete();
        DB::table('module_registry')->insert([
            'slug' => BlastCampanaJob::ADDON, 'name' => 'Campañas/Blaster', 'active' => $encendido,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function linea(array $cambios = []): void
    {
        VoipConfiguracion::query()->delete();
        $c = new VoipConfiguracion($cambios + [
            'sip_host' => '192.0.2.10', 'sip_port' => 5060, 'sip_username' => 'cuenta-prueba',
            'callerid_nombre' => 'Prueba', 'estado' => 'activa', 'activa' => true,
        ]);
        $c->id = 1;
        $c->sip_secret = 'clave-de-prueba';
        $c->save();
    }

    private function campana(array $cambios = []): int
    {
        return DB::table('cobranza_campanas')->insertGetId(array_intersect_key($cambios + [
            'nombre' => 'Auditoría', 'tipo' => 'cobranza', 'clase' => 'temporal', 'periodo' => 'diario', 'estado' => 'activa',
            'solo_deudores' => 0, 'audio_mensaje' => 'Mensaje de prueba.', 'max_canales_simultaneos' => 10,
            'max_intentos' => 3, 'minutos_entre_intentos' => 30, 'hora_inicio' => '00:00:00', 'hora_fin' => '23:59:59',
            'ultima_carga' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('cobranza_campanas'))));
    }

    /** Un cliente de prueba con sus teléfonos en la ficha. */
    private function cliente(?string $tel, ?string $tel2 = null): int
    {
        $id = DB::table('clients')->insertGetId(['created_by' => $this->autor, 'updated_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(array_intersect_key([
            'client_id' => $id, 'name' => 'Cliente de prueba', 'phone' => $tel, 'phone2' => $tel2,
            'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('client_main_information'))));

        return $id;
    }

    private function llamada(int $campana, int $cliente, string $tel): int
    {
        return DB::table('cobranza_llamadas')->insertGetId([
            'campana_id' => $campana, 'prueba' => 0, 'client_id' => $cliente, 'telefono' => $tel,
            'intentos' => 0, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function estados(array $ids): array
    {
        return DB::table('cobranza_llamadas')->whereIn('id', $ids)->orderBy('id')->pluck('estado')->all();
    }

    public function test_con_el_addon_apagado_no_marca_ni_desde_el_sandbox(): void
    {
        // Antes el cron seguía llamando y, sin sus pantallas, nadie podía pausar la campaña.
        $this->addon(false);
        $campana = $this->campana();
        $ids = [$this->llamada($campana, $this->cliente('0000000001'), '0000000001')];
        $ami = new AmiAuditoria();

        (new BlastCampanaJob($campana))->handle($ami, new TtsAuditoria());

        $this->assertSame([], $ami->marcadas);
        $this->assertSame(['pendiente'], $this->estados($ids));

        $prueba = DB::table('cobranza_llamadas')->insertGetId([
            'campana_id' => $campana, 'prueba' => 1, 'telefono' => '0000000009', 'intentos' => 0,
            'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        (new ProbarCampanaJob($campana, [$prueba]))->handle($ami, new TtsAuditoria());
        $this->assertSame([], $ami->marcadas);
        $this->assertSame(['fallida'], $this->estados([$prueba]));
    }

    public function test_pausar_a_media_pasada_detiene_las_que_faltan(): void
    {
        $campana = $this->campana();
        $ids = [];
        foreach (['0000000001', '0000000002', '0000000003'] as $tel) {
            $ids[] = $this->llamada($campana, $this->cliente($tel), $tel);
        }
        $ami = new AmiAuditoria(fn () => DB::table('cobranza_campanas')->where('id', $campana)->update(['estado' => 'pausada']));

        (new BlastCampanaJob($campana))->handle($ami, new TtsAuditoria());

        $this->assertSame([$ids[0]], $ami->marcadas, 'solo salió la que ya estaba marcando');
        $this->assertSame(['marcando', 'pendiente', 'pendiente'], $this->estados($ids));
        $this->assertSame([1, 0, 0], DB::table('cobranza_llamadas')->whereIn('id', $ids)->orderBy('id')->pluck('intentos')->map(fn ($i) => (int) $i)->all(), 'las que esperan no gastan intento');
    }

    public function test_apagar_el_addon_a_media_pasada_detiene_las_que_faltan(): void
    {
        // Revisión (14-dic): antes el add-on solo se revisaba al empezar y el resto del lote seguía marcando.
        $campana = $this->campana();
        $ids = [];
        foreach (['0000000001', '0000000002', '0000000003'] as $tel) {
            $ids[] = $this->llamada($campana, $this->cliente($tel), $tel);
        }
        $ami = new AmiAuditoria(fn () => $this->addon(false));

        (new BlastCampanaJob($campana))->handle($ami, new TtsAuditoria());

        $this->assertSame([$ids[0]], $ami->marcadas);
        $this->assertSame(['marcando', 'pendiente', 'pendiente'], $this->estados($ids));
        $this->assertSame([1, 0, 0], DB::table('cobranza_llamadas')->whereIn('id', $ids)->orderBy('id')->pluck('intentos')->map(fn ($i) => (int) $i)->all(), 'las que esperan no gastan intento');

        // En el Sandbox, igual: las que faltan no salen.
        $this->addon(true);
        $pruebas = [];
        foreach (['0000000008', '0000000009'] as $tel) {
            $pruebas[] = DB::table('cobranza_llamadas')->insertGetId([
                'campana_id' => $campana, 'prueba' => 1, 'telefono' => $tel, 'intentos' => 0,
                'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $ami = new AmiAuditoria(fn () => $this->addon(false));
        (new ProbarCampanaJob($campana, $pruebas))->handle($ami, new TtsAuditoria());
        $this->assertSame([$pruebas[0]], $ami->marcadas);
        $this->assertSame(['marcando', 'fallida'], $this->estados($pruebas));
    }

    public function test_un_numero_que_ya_no_esta_en_la_ficha_no_se_marca(): void
    {
        // La lista se cargó con un número que el cliente ya cambió: otra persona oiría su nombre y adeudo.
        $campana = $this->campana();
        $cambio = $this->llamada($campana, $this->cliente('0000000011'), '0000000010');
        $sigue = $this->llamada($campana, $this->cliente('0000000020', '0000000021'), '0000000021');
        $ami = new AmiAuditoria();

        (new BlastCampanaJob($campana))->handle($ami, new TtsAuditoria());

        $this->assertSame([$sigue], $ami->marcadas, 'el Teléfono 2 de la ficha sí se marca');
        $this->assertSame(['excluida', 'marcando'], $this->estados([$cambio, $sigue]));
    }

    public function test_dos_fichas_con_el_mismo_telefono_no_suenan_a_la_vez(): void
    {
        $campana = $this->campana();
        $a = $this->llamada($campana, $this->cliente('0000000030'), '0000000030');
        $b = $this->llamada($campana, $this->cliente('0000000030'), '00 0000 0030');
        $c = $this->llamada($campana, $this->cliente('0000000031'), '0000000031');

        $lote = BlastCampanaJob::porMarcar($campana, 10)->pluck('id')->all();

        $this->assertSame([$a, $c], $lote, 'la segunda ficha con el mismo número espera otra pasada');
        $this->assertContains($b, DB::table('cobranza_llamadas')->where('estado', 'pendiente')->pluck('id')->all());
    }

    public function test_un_identificador_que_no_sirve_no_gasta_intentos(): void
    {
        // «N/A» pasaba la revisión; el Originate no salía y cada llamada quemaba un intento.
        $this->linea(['callerid_nombre' => '', 'callerid_numero' => 'N/A']);
        $campana = $this->campana();
        $ids = [$this->llamada($campana, $this->cliente('0000000040'), '0000000040')];
        $ami = new AmiAuditoria();

        (new BlastCampanaJob($campana))->handle($ami, new TtsAuditoria());

        $this->assertSame([], $ami->marcadas);
        $this->assertSame(['pendiente'], $this->estados($ids));
        $this->assertSame(0, (int) DB::table('cobranza_llamadas')->where('id', $ids[0])->value('intentos'));
    }

    public function test_eliminar_una_de_corte_pide_el_permiso_de_corte(): void
    {
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'cobranza.corte.lanzar', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $corte = $this->campana(['tipo' => 'corte', 'estado' => 'pausada']);
        $normal = $this->campana(['estado' => 'pausada']);

        $gestor = $this->usuario(['cobranza.manage']);
        $this->actingAs($gestor)->deleteJson("/cobranza/campanas/{$corte}")->assertStatus(403);
        $this->assertNull(DB::table('cobranza_campanas')->where('id', $corte)->value('deleted_at'));
        $this->actingAs($gestor)->deleteJson("/cobranza/campanas/{$normal}")->assertOk();

        $this->actingAs($this->usuario(['cobranza.manage', 'cobranza.corte.lanzar']))
            ->deleteJson("/cobranza/campanas/{$corte}")->assertOk();
    }

    public function test_un_audio_que_se_reusa_no_lo_borra_la_limpieza_y_se_van_los_cortados(): void
    {
        // 11-dic: el audio de una llamada que se reusaba conservaba su fecha vieja y la limpieza lo podía
        // borrar mientras timbraba; un WAV cortado por un worker muerto se quedaba para siempre.
        $dir = sys_get_temp_dir() . '/auditoria-tts-' . Str::random(8) . '/';
        mkdir($dir);
        config(['cobranza.blaster_audio_base_path' => $dir]);
        $tts = new CobranzaTtsService();
        $version = (new \ReflectionClassConstant(CobranzaTtsService::class, 'VERSION_AUDIO'))->getValue();
        $texto = 'Hola, le llamamos de prueba.';
        $audio = $dir . 'blaster_77_' . substr(md5($version . '|' . $texto . '|' . json_encode([])), 0, 10) . '.wav';
        file_put_contents($audio, 'RIFF');
        touch($audio, time() - 4 * 86400);
        $cortado = $dir . '.tmp-123-slot_x.wav';
        file_put_contents($cortado, 'RI');
        touch($cortado, time() - 2 * 86400);

        try {
            $this->assertSame($audio, $tts->generateAudio(77, $texto), 'se reusa sin llamar a la IA');
            clearstatcache();
            $this->assertGreaterThan(time() - 60, filemtime($audio), 'quedó con la fecha de hoy');

            $tts->limpiarAudiosViejos();
            $this->assertFileExists($audio);
            $this->assertFileDoesNotExist($cortado);
        } finally {
            array_map('unlink', glob($dir . '{,.}*.wav', GLOB_BRACE) ?: []);
            @rmdir($dir);
        }
    }

    public function test_la_conversion_deja_el_wav_completo_y_ningun_temporal(): void
    {
        if (trim((string) shell_exec('command -v ffmpeg')) === '') {
            $this->markTestSkipped('sin ffmpeg');
        }
        $dir = sys_get_temp_dir() . '/auditoria-wav-' . Str::random(8) . '/';
        mkdir($dir);
        $mp3 = $dir . 'origen.mp3';
        exec('ffmpeg -y -hide_banner -loglevel error -f lavfi -i sine=frequency=440:duration=1 ' . escapeshellarg($mp3));
        $wav = $dir . 'slot_prueba.wav';
        try {
            $m = new \ReflectionMethod(CobranzaTtsService::class, 'convertToWav');
            $m->invoke(new TtsConvierte(), $mp3, $wav);
            $this->assertFileExists($wav);
            $this->assertGreaterThan(1000, filesize($wav));
            $this->assertSame([], glob($dir . '.tmp-*') ?: [], 'no queda el temporal');
        } finally {
            array_map('unlink', glob($dir . '{,.}*.{wav,mp3}', GLOB_BRACE) ?: []);
            @rmdir($dir);
        }
    }

    private function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::findOrFail($id);
        $u->givePermissionTo($permisos);

        return $u;
    }
}

/** AMI de mentira: anota a quién marca y, tras la primera, corre lo que se le pida. */
class AmiAuditoria extends AmiConnectionService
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

/** Voz de mentira: no genera ni borra archivos. */
class TtsAuditoria extends CobranzaTtsService
{
    public function __construct()
    {
    }

    public function generateAudioCached(string $slot, string $texto, array $voz = []): string
    {
        return 'cobranza/prueba';
    }

    public function generateAudio(int $llamadaId, string $texto, array $voz = []): string
    {
        return 'cobranza/prueba';
    }

    public function limpiarAudiosViejos(int $dias = 3): void
    {
    }

    public function ultimoError(): ?string
    {
        return null;
    }
}

/** El servicio de voz real, sin leer la configuración (solo para convertir). */
class TtsConvierte extends CobranzaTtsService
{
    public function __construct()
    {
    }
}
