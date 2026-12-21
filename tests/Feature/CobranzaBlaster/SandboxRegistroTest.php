<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Jobs\GuardarRegistroPruebaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProcessCallResultJob;
use App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada;
use App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas;
use App\Modules\Core\Voice\HistorialSip;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\AmiFalso;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;
use Tests\Feature\CobranzaBlaster\Apoyo\VozFalsa;

/**
 * 21-dic (pedido del usuario): el Sandbox decía «Falló» y para saber por qué había que ir a Logs de terceros a
 * adivinar. Ahora cada llamada de prueba guarda su registro: el motivo, la conversación con el proveedor y las
 * líneas de los logs que son suyas. Nada llega a Asterisk: la consola y el AMI son de mentira.
 */
class SandboxRegistroTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    private const TEL = '0000000201';

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        Cache::forget('asterisk.historial_sip.usos');
        Cache::forget('voip.diagnostico.sip_desde');
        Permission::findOrCreate('cobranza.manage', 'web');
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->carpeta = sys_get_temp_dir() . '/registro-' . bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        $this->app->bind(RegistroLlamada::class, fn ($app) => new RegistroLlamada($app->make(HistorialSip::class), $this->carpeta, "{$this->carpeta}/messages.log"));
        file_put_contents("{$this->carpeta}/messages.log", '');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->carpeta}/*"));
        rmdir($this->carpeta);
        parent::tearDown();
    }

    private function prueba(string $tel = self::TEL, array $cambios = []): int
    {
        return $this->llamada($this->campana(), null, $tel, $cambios + ['prueba' => 1]);
    }

    /** Lanza la prueba con la cola en espera y regresa el trabajo que guarda el registro. */
    private function lanzar(array $ids): GuardarRegistroPruebaJob
    {
        Queue::fake();
        (new ProbarCampanaJob((int) DB::table('cobranza_llamadas')->where('id', $ids[0])->value('campana_id'), $ids))->handle(new AmiFalso(), new VozFalsa());
        $trabajo = null;
        Queue::assertPushed(GuardarRegistroPruebaJob::class, function ($j) use (&$trabajo) {
            $trabajo = $j;

            return true;
        });

        return $trabajo;
    }

    private function correr(GuardarRegistroPruebaJob $trabajo): void
    {
        $this->app->call([$trabajo, 'handle']);
    }

    private function registro(int $id): array
    {
        return $this->actingAs($this->usuario(['cobranza.manage']))->getJson("/cobranza/sandbox/llamadas/{$id}/registro")->assertOk()->json('registro');
    }

    public function test_la_llamada_rechazada_dice_por_que_y_guarda_la_conversacion(): void
    {
        $id = $this->prueba();
        $trabajo = $this->lanzar([$id]);
        $this->assertSame(['pjsip set history clear', 'pjsip set history on'], $this->consola->comandos, 'graba solo, antes de marcar');
        $this->assertSame([$id], $trabajo->llamadaIds);

        // Todavía marcando: no guarda nada y sigue grabando.
        $this->correr($trabajo);
        $this->assertDatabaseMissing('cobranza_llamada_registros', ['llamada_id' => $id]);
        $this->assertTrue($this->registro($id)['en_curso']);
        $this->assertNotContains('pjsip set history off', $this->consola->comandos);

        $this->consola->llamadaRechazada(self::TEL, time(), '500 Service Unavailable', 'aaa@x');
        $uid = DB::table('cobranza_llamadas')->where('id', $id)->value('ami_uniqueid');
        (new ProcessCallResultJob('FAILED', $uid, ['Reason' => '8', 'Uniqueid' => $uid]))->handle();
        (new ProcessCallResultJob('HANGUP', $uid, ['Cause' => '38', 'Cause-txt' => 'Network out of order', 'TechCause' => '500']))->handle();
        $this->correr($trabajo);

        $this->assertSame(['pjsip set history off', 'pjsip set history clear'], array_slice($this->consola->comandos, -2), 'terminó la última: se apaga y se vacía');
        $r = $this->registro($id);
        $this->assertStringContainsString('«500 Service Unavailable»', $r['motivo']);
        $this->assertFalse($r['por_guardar']);
        $this->assertCount(6, $r['sip']);
        $this->assertSame('SIP/2.0 500 Service Unavailable', $r['sip'][4]['linea']);
        $this->assertStringContainsString('response="(oculta)"', $r['texto']);
        $this->assertStringNotContainsString('0123456789abcdef', json_encode($r));
        $this->assertStringContainsString('servidor 192.0.2.10:5060', $r['linea']);
        $this->assertStringNotContainsString('clave-de-prueba', json_encode($r));

        // Y en la lista, sin abrir nada.
        $lista = $this->getJson('/cobranza/sandbox/llamadas')->assertOk()->json('llamadas');
        $this->assertStringContainsString('«500 Service Unavailable»', collect($lista)->firstWhere('id', $id)['error']);
    }

    public static function ordenes(): array
    {
        return ['termina primero la primera' => [[0, 1]], 'termina primero la segunda' => [[1, 0]]];
    }

    /** @dataProvider ordenes */
    public function test_dos_pruebas_al_mismo_telefono_no_comparten_conversacion(array $orden): void
    {
        $campana = $this->campana();
        $ids = [$this->llamada($campana, null, self::TEL, ['prueba' => 1]), $this->llamada($campana, null, self::TEL, ['prueba' => 1])];
        $trabajo = $this->lanzar($ids);
        $this->consola->llamadaRechazada(self::TEL, time(), '500 Service Unavailable', 'uno@x');
        $this->consola->llamadaRechazada(self::TEL, time(), '403 Forbidden', 'dos@x');
        foreach ($orden as $k => $cual) {
            DB::table('cobranza_llamadas')->where('id', $ids[$cual])->update(['estado' => 'fallida']);
            $this->correr($trabajo);
            $this->assertSame($k === 0, $this->consola->grabando, 'se apaga hasta que termina la última');
        }

        $this->assertStringContainsString('500', $this->registro($ids[0])['motivo']);
        $this->assertStringContainsString('403', $this->registro($ids[1])['motivo']);
    }

    public function test_a_su_plazo_guarda_lo_que_haya_y_deja_de_grabar(): void
    {
        $id = $this->prueba();
        $trabajo = $this->lanzar([$id]);
        $this->assertTrue($this->consola->grabando);
        $trabajo->desde = time() - GuardarRegistroPruebaJob::SEGUNDOS_MAXIMO;
        $this->correr($trabajo);

        $this->assertDatabaseHas('cobranza_llamada_registros', ['llamada_id' => $id]);
        $this->assertFalse($this->consola->grabando);
    }

    /** No saber no es lo mismo que «no salió»: no se le echa la culpa a la central sin haberlo visto. */
    public function test_sin_poder_grabar_o_leer_se_llama_igual_y_no_se_inventa_que_no_salio(): void
    {
        foreach (['no responde' => null, 'no confirma que graba' => 'pjsip set history on', 'no enseña el historial' => 'pjsip show history'] as $caso => $muda) {
            $this->consola->responde = $muda !== null;
            $this->consola->muda = array_filter([$muda]);
            $id = $this->prueba();
            $trabajo = $this->lanzar([$id]);
            $this->assertSame('marcando', $this->estados([$id])[0], "{$caso}: grabar no puede impedir la llamada");
            DB::table('cobranza_llamadas')->where('id', $id)->update(['estado' => 'fallida']);
            $this->correr($trabajo);

            $r = $this->registro($id);
            $this->assertSame([], $r['sip'], $caso);
            $this->assertStringContainsString('No se pudo grabar', $r['sip_nota'], $caso);
            $this->assertNull($r['motivo'], $caso);
        }
    }

    public function test_la_pantalla_sigue_preguntando_hasta_tener_el_registro(): void
    {
        $id = $this->prueba();
        $trabajo = $this->lanzar([$id]);
        // Contestó hace rato y acaba de colgar: el registro está por llegar.
        DB::table('cobranza_llamadas')->where('id', $id)->update(['estado' => 'contestada', 'ultimo_intento_at' => now()->subMinutes(3), 'updated_at' => now()->subMinutes(3)]);
        $this->assertTrue($this->registro($id)['en_curso']);
        $this->evento($id, 'HANGUP', ['Cause' => '16'], now());
        $r = $this->registro($id);
        $this->assertFalse($r['en_curso']);
        $this->assertTrue($r['por_guardar']);
        $this->correr($trabajo);
        $this->assertFalse($this->registro($id)['por_guardar']);

        // En la lista, la que falló y aún no tiene su registro.
        $fila = fn (int $id) => collect($this->getJson('/cobranza/sandbox/llamadas')->json('llamadas'))->firstWhere('id', $id);
        $otra = $this->prueba();
        $trabajo = $this->lanzar([$otra]);
        DB::table('cobranza_llamadas')->where('id', $otra)->update(['estado' => 'no_contesto', 'updated_at' => now()]);
        $this->assertTrue($fila($otra)['registro_pendiente']);
        $this->correr($trabajo);
        $this->assertFalse($fila($otra)['registro_pendiente']);
        // Una contestada a la que se le perdió el «colgó» no se queda «en curso» para siempre.
        $perdida = $this->prueba(self::TEL, ['estado' => 'contestada', 'ami_uniqueid' => 'cob-1-1', 'ultimo_intento_at' => now()->subHours(2)]);
        $this->assertFalse($this->registro($perdida)['por_guardar']);
    }

    public function test_separa_lo_de_la_llamada_de_lo_demas_y_tapa_otros_telefonos(): void
    {
        $id = $this->prueba();
        $trabajo = $this->lanzar([$id]);
        $h = date('M j H:i:s');
        file_put_contents("{$this->carpeta}/messages.log", implode("\n", [
            '[' . date('M j H:i:s', time() - 3600) . "] ERROR[1] a.c: de hace una hora 'servnet'",
            "[{$h}] ERROR[2] res_pjsip.c: Endpoint 'servnet': no transport",
            "[{$h}] ERROR[3] res_pjsip.c: Endpoint '1002': Could not create dialog to invalid URI '1002'",
            "[{$h}] WARNING[4] app.c: 0000009999 no contesta",
            "[{$h}] NOTICE[5] res_pjsip.c: Request 'INVITE' from 'x' failed for '198.51.100.7:5060' - No matching endpoint found",
        ]) . "\n");
        $hoy = date('Y-m-d');
        file_put_contents("{$this->carpeta}/laravel-{$hoy}.log", "[{$hoy} " . date('H:i:s') . "] local.WARNING: Sandbox: algo pasó\n#0 pila\n[{$hoy} " . date('H:i:s') . "] local.ERROR: otra cosa de facturas\n");
        DB::table('cobranza_llamadas')->where('id', $id)->update(['estado' => 'fallida']);
        $this->correr($trabajo);

        $r = $this->registro($id);
        $this->assertCount(1, $r['asterisk']['lineas']);
        $this->assertStringContainsString('no transport', $r['asterisk']['lineas'][0]);
        $this->assertCount(2, $r['asterisk']['otras'], 'sin la de hace una hora ni la del ataque');
        $this->assertStringNotContainsString('0000009999', $r['texto']);
        $this->assertCount(1, $r['sistema']);
        $this->assertStringContainsString('Sandbox: algo pasó', $r['sistema'][0]);
        $this->assertStringContainsString('no llegó a salir', $r['motivo'], 'no hay conversación: no salió de la central');
    }

    public function test_si_la_central_no_encuentra_el_servidor_no_se_culpa_al_proveedor(): void
    {
        $id = $this->prueba();
        $trabajo = $this->lanzar([$id]);
        DB::table('cobranza_llamadas')->where('id', $id)->update(['estado' => 'fallida']);
        $this->evento($id, 'HANGUP', ['Cause' => '34', 'TechCause' => '503'], now());
        $this->correr($trabajo);
        $this->assertStringContainsString('no encontró el servidor', $this->registro($id)['motivo']);
    }

    /** Las de antes no tienen registro, pero el listener ya guardaba el código del proveedor. */
    public function test_una_de_antes_dice_el_motivo_con_lo_que_dejo_el_listener(): void
    {
        $antes = now()->subDays(3);
        $id = $this->prueba(self::TEL, ['estado' => 'fallida', 'ami_uniqueid' => 'cob-1-1', 'ultimo_intento_at' => $antes, 'created_at' => $antes, 'updated_at' => $antes]);
        $this->evento($id, 'Originate', ['success' => true], $antes);
        $this->evento($id, 'HANGUP', ['Cause' => '38', 'Cause-txt' => 'Network out of order', 'TechCause' => '503'], $antes);

        $r = $this->registro($id);
        $this->assertStringContainsString('código 503', $r['motivo']);
        $this->assertFalse($r['por_guardar']);
        $this->assertStringContainsString('no se guardó la conversación', $r['sip_nota']);
        $this->assertFalse($r['asterisk']['llega'], 'el log no llega a hace 3 días');
        $this->assertStringContainsString('503', collect($this->getJson('/cobranza/sandbox/llamadas')->json('llamadas'))->firstWhere('id', $id)['error']);
    }

    public function test_solo_llamadas_de_prueba_y_con_permiso(): void
    {
        $real = $this->llamada($this->campana(), $this->cliente(self::TEL), self::TEL);
        $this->actingAs($this->usuario(['cobranza.manage']))->getJson("/cobranza/sandbox/llamadas/{$real}/registro")->assertNotFound();
        $this->actingAs($this->usuario([]))->getJson("/cobranza/sandbox/llamadas/{$this->prueba()}/registro")->assertForbidden();
    }

    public function test_la_grabacion_se_comparte_y_nunca_se_queda_encendida(): void
    {
        $borradas = fn () => count(array_keys($this->consola->comandos, 'pjsip set history clear', true));
        $h = $this->app->make(HistorialSip::class);
        $h->usar('a', 60);
        $h->usar('b', 60);
        $this->assertSame(1, $borradas(), 'la segunda no borra lo de la primera');
        $h->soltar('a', vaciar: true);
        $this->assertTrue($this->consola->grabando);

        // El «Diagnóstico» de VoIP no la apaga ni la borra mientras el Sandbox graba.
        $d = $this->app->make(DiagnosticoLlamadas::class);
        $d->grabandoDesde();
        $d->grabar();
        $d->detener();
        $this->assertTrue($this->consola->grabando);

        // Y al revés: el Sandbox no le apaga ni le borra la suya.
        $d->grabar();
        $h->soltar('b', vaciar: true);
        $this->assertTrue($this->consola->grabando);
        $this->assertSame(1, $borradas());
        $d->detener();
        $this->assertFalse($this->consola->grabando);
        $this->assertSame(1, $borradas(), 'lo del Diagnóstico se queda para leerlo');
        $d->grabar();
        $d->grabar();
        $this->assertSame(3, $borradas(), 'cada grabación del Diagnóstico empieza en blanco');
        $d->detener();

        // Si el trabajo se cayó sin soltarla, la apaga el cron al pasar su plazo, y solo entonces le habla a la central.
        $this->consola->comandos = [];
        $h->apagarSiVencio();
        $this->assertSame([], $this->consola->comandos);
        $h->usar('caido', 60);
        $h->apagarSiVencio();
        $this->assertTrue($this->consola->grabando);
        $this->travelTo(now()->addMinutes(2));
        Cache::put('asterisk.historial_sip.usos', ['caido' => time() - 5], 600);
        $h->apagarSiVencio();
        $this->assertFalse($this->consola->grabando);

        // La central no contestó al apagar: el cron lo intenta hasta que lo confirme.
        $h->usar('c', 60);
        $this->consola->muda = ['pjsip set history off'];
        for ($i = 0; $i < 2; $i++) {
            $this->assertNull(rescue(fn () => $i ? $h->apagarSiVencio() : $h->soltar('c'), null, false));
            $this->assertTrue($this->consola->grabando);
        }
        $this->consola->muda = [];
        $h->apagarSiVencio();
        $this->assertFalse($this->consola->grabando);
        $this->consola->comandos = [];
        $h->apagarSiVencio();
        $this->assertSame([], $this->consola->comandos);
    }
}
