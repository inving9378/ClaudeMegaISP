<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\AmiFalso;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;

/**
 * 12-dic (decisión de Irving): sin CDR a los 10 minutos, antes de dar una llamada por no contestada se le
 * pregunta a la central (solo lectura) si sigue viva. El CDR se escribe al colgar: con el listener caído,
 * una llamada contestada de más de 10 minutos se tomaba como «no contestó» y se volvía a marcar.
 * El AMI es de mentira y no hay CDR (asterisk_rt apunta a nada).
 */
class LlamadaVivaSinCdrTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    private int $campanaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        $this->campanaId = $this->campana(['max_intentos' => 3]);
    }

    private function marcando(string $uid, int $minutos): int
    {
        return $this->llamada($this->campanaId, $this->cliente('0000000050'), '0000000050', [
            'estado' => 'marcando', 'intentos' => 1, 'ultimo_intento_at' => now()->subMinutes($minutos), 'ami_uniqueid' => $uid,
        ]);
    }

    private function ami(?array $canales, bool $conecta = true): AmiFalso
    {
        $ami = new AmiFalso();
        $ami->conecta = $conecta;
        $ami->canales = $canales;

        return $ami;
    }

    private function eventos(int $id): array
    {
        return DB::table('cobranza_llamada_eventos')->where('llamada_id', $id)->orderBy('id')->pluck('evento')->all();
    }

    public function test_si_sigue_en_la_linea_y_contestada_queda_contestada_y_no_se_vuelve_a_marcar(): void
    {
        $id = $this->marcando('cob-880001-1', 15);
        $ami = $this->ami([['uniqueid' => 'cob-880001-1', 'linkedid' => 'cob-880001-1', 'estado' => 'Up']]);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(['contestada'], $this->estados([$id]));
        $this->assertNull(DB::table('cobranza_llamadas')->where('id', $id)->value('proximo_intento_at'), 'no se reprograma');
        $this->assertSame(['ANSWER'], $this->eventos($id));
        $this->assertSame(1, CobranzaLlamada::canalesEnUso(), 'sigue ocupando su canal');
        $this->assertSame(1, $ami->preguntas);
        $this->assertSame([], $ami->marcadas, 'solo se pregunta; nada se marca');
        $this->assertFalse($ami->isConnected(), 'la conexión que abrió para preguntar la cierra');
    }

    public function test_tambien_cuenta_un_canal_ligado_a_la_llamada(): void
    {
        // El cliente ya habla con un asesor del grupo: ese canal trae el Linkedid de la llamada.
        $id = $this->marcando('cob-880002-1', 20);
        $ami = $this->ami([
            ['uniqueid' => 'cob-880002-1', 'linkedid' => 'cob-880002-1', 'estado' => 'Ring'],
            ['uniqueid' => '1765500000.42', 'linkedid' => 'cob-880002-1', 'estado' => 'Up'],
        ]);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(['contestada'], $this->estados([$id]));
    }

    public function test_si_sigue_viva_sin_contestar_se_espera(): void
    {
        $id = $this->marcando('cob-880003-1', 15);
        $ami = $this->ami([['uniqueid' => 'cob-880003-1', 'linkedid' => 'cob-880003-1', 'estado' => 'Ringing']]);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(['marcando'], $this->estados([$id]));
        $this->assertSame([], $this->eventos($id));
    }

    public function test_un_canal_colgado_en_la_central_no_la_deja_marcando_para_siempre(): void
    {
        // 12-dic: el canal sigue en la central sin contestar (se quedó colgado) y pasaron las 2 horas.
        $id = $this->marcando('cob-880009-1', BlastCampanaJob::HORAS_SIN_CENTRAL * 60 + 5);
        $ami = $this->ami([['uniqueid' => 'cob-880009-1', 'linkedid' => 'cob-880009-1', 'estado' => 'Ringing']]);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(['pendiente'], $this->estados([$id]), 'se resuelve como no contestada y libera su canal');
        $this->assertSame(['NOANSWER'], $this->eventos($id));
        $this->assertSame(0, CobranzaLlamada::canalesEnUso());
    }

    public function test_si_cuelga_entre_leer_el_cdr_y_preguntar_se_toma_del_cdr(): void
    {
        // 12-dic: sin CDR al leerlo; al preguntarle a la central ya colgó (su canal ya no está) y el CDR llega
        // justo después. Antes se tomaba como no contestada y se le volvía a marcar.
        $id = $this->marcando('cob-880010-1', 15);
        $this->cdrDePrueba([]);
        $ami = $this->ami([]);
        $ami->alPreguntar = fn () => DB::connection('asterisk_rt')->table('voip_llamadas')->insert([
            'uniqueid' => 'cob-880010-1', 'linkedid' => 'cob-880010-1', 'disposition' => 'ANSWERED', 'duration' => 900, 'billsec' => 880,
        ]);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(1, $ami->preguntas);
        $this->assertSame(['contestada'], $this->estados([$id]), 'contestó: no se le vuelve a marcar');
        $this->assertNull(DB::table('cobranza_llamadas')->where('id', $id)->value('proximo_intento_at'));
        $this->assertSame(['ANSWER', 'HANGUP'], $this->eventos($id), 'con CDR ya colgó: no ocupa canal');
    }

    public function test_si_ya_no_esta_en_la_central_se_resuelve_como_antes(): void
    {
        $id = $this->marcando('cob-880004-1', 15);
        $otra = $this->ami([['uniqueid' => 'cob-999999-1', 'linkedid' => 'cob-999999-1', 'estado' => 'Up']]);

        BlastCampanaJob::recuperarSinNoticias(ami: $otra);

        $this->assertSame(['pendiente'], $this->estados([$id]), 'no contestó: vuelve a la fila con su intento gastado');
        $this->assertNotNull(DB::table('cobranza_llamadas')->where('id', $id)->value('proximo_intento_at'));
        $this->assertSame(['NOANSWER'], $this->eventos($id));
    }

    public function test_si_no_se_puede_preguntar_espera_hasta_dos_horas(): void
    {
        $reciente = $this->marcando('cob-880005-1', 15);
        $vieja = $this->marcando('cob-880006-1', BlastCampanaJob::HORAS_SIN_CENTRAL * 60 + 5);
        $ami = $this->ami(null, conecta: false);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(['marcando', 'pendiente'], $this->estados([$reciente, $vieja]));
        $this->assertSame(0, $ami->preguntas, 'sin conexión no hay a quién preguntar');
    }

    public function test_antes_de_los_diez_minutos_ni_se_pregunta(): void
    {
        $id = $this->marcando('cob-880007-1', 5);
        $ami = $this->ami([]);

        BlastCampanaJob::recuperarSinNoticias(ami: $ami);

        $this->assertSame(['marcando'], $this->estados([$id]));
        $this->assertSame(0, $ami->preguntas);
    }

    public function test_la_pantalla_del_sandbox_no_le_pregunta_a_la_central(): void
    {
        // 12-dic: la pantalla consulta cada 4 s y, con una central lenta, cada consulta se quedaba esperando. Las
        // que necesitan preguntarle esperan al pase del blaster o del cron.
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = $this->usuario(['cobranza.manage']);
        $contacto = DB::table('cobranza_sandbox_contactos')->insertGetId([
            'nombre' => 'Contacto de prueba', 'telefono' => '0000000051', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $prueba = $this->llamada($this->campanaId, null, '0000000051', [
            'prueba' => 1, 'sandbox_contacto_id' => $contacto, 'estado' => 'marcando', 'intentos' => 1,
            'ultimo_intento_at' => now()->subMinutes(15), 'ami_uniqueid' => 'cob-880008-1',
        ]);
        $this->amiDelContenedor->canales = [['uniqueid' => 'cob-880008-1', 'linkedid' => 'cob-880008-1', 'estado' => 'Up']];

        $this->actingAs($u)->getJson('/cobranza/sandbox/llamadas')->assertOk();
        $this->actingAs($u)->deleteJson("/cobranza/sandbox/contactos/{$contacto}")->assertStatus(422);

        $this->assertSame(0, $this->amiDelContenedor->preguntas, 'ni pregunta');
        $this->assertSame([], $this->amiDelContenedor->esperas, 'ni conecta');
        $this->assertSame(['marcando'], $this->estados([$prueba]), 'espera al pase del blaster o del cron');
    }

    public function test_el_cron_le_pregunta_a_la_central_con_espera_corta(): void
    {
        // 12-dic: sin campañas activas, el cron resuelve las «marcando» preguntándole a la central con espera corta;
        // el AMI (el mismo con que se marca) se queda con la suya.
        $id = $this->marcando('cob-880011-1', 15);
        $this->amiDelContenedor->canales = [['uniqueid' => 'cob-880011-1', 'linkedid' => 'cob-880011-1', 'estado' => 'Up']];
        DB::table('cobranza_campanas')->where('estado', 'activa')->update(['estado' => 'pausada']);
        Queue::fake();

        $cron = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'cobranza:blast-activas');
        $cron->run($this->app);

        $this->assertSame(['contestada'], $this->estados([$id]));
        $this->assertSame(1, $this->amiDelContenedor->preguntas);
        $this->assertSame([BlastCampanaJob::SEGUNDOS_CENTRAL_DESDE_EL_CRON], $this->amiDelContenedor->esperas, 'conectó con la espera corta');
        $this->assertFalse($this->amiDelContenedor->isConnected(), 'la conexión que abrió para preguntar la cierra');
        $this->amiDelContenedor->connect(false);
        $this->assertSame(5.0, end($this->amiDelContenedor->esperas), 'marcar conserva sus 5 s');
    }

    public function test_que_hacer_sin_cdr(): void
    {
        $ahora = Carbon::parse('2026-12-12 12:00:00');
        $hace = fn (int $min) => $ahora->copy()->subMinutes($min);
        $up = [['uniqueid' => 'cob-1-1', 'linkedid' => 'cob-1-1', 'estado' => 'Up']];

        $this->assertSame('contestada', BlastCampanaJob::sinCdr($up, 'cob-1-1', $hace(15), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr($up, 'cob-2-1', $hace(15), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr([], 'cob-1-1', $hace(15), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr($up, '', $hace(15), $ahora), 'sin uniqueid no hay cómo encontrarla');
        $this->assertSame('esperar', BlastCampanaJob::sinCdr(null, 'cob-1-1', $hace(119), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr(null, 'cob-1-1', $hace(120), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr(null, 'cob-1-1', null, $ahora));
        // Viva sin contestar: el mismo tope de 2 horas (12-dic). Contestada no tiene tope.
        $ring = [['uniqueid' => '1765500000.9', 'linkedid' => 'cob-1-1', 'estado' => 'Ringing']];
        $this->assertSame('esperar', BlastCampanaJob::sinCdr($ring, 'cob-1-1', $hace(119), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr($ring, 'cob-1-1', $hace(120), $ahora));
        $this->assertSame('resolver', BlastCampanaJob::sinCdr($ring, 'cob-1-1', null, $ahora));
        $this->assertSame('contestada', BlastCampanaJob::sinCdr($up, 'cob-1-1', $hace(500), $ahora));
    }

    // ── La lista de canales que manda la central ────────────────────────────────

    /** @return array{0: AmiConnectionService, 1: resource} servicio con un socket local y el otro extremo («Asterisk») */
    private function amiConSocket(): array
    {
        [$nuestro, $asterisk] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($nuestro, 1);
        $ami = new class extends AmiConnectionService {
            public function __construct()
            {
            }

            protected function nuevoActionId(string $prefijo): string
            {
                return $prefijo . '-prueba';
            }
        };
        (new \ReflectionProperty(AmiConnectionService::class, 'socket'))->setValue($ami, $nuestro);

        return [$ami, $asterisk];
    }

    public function test_la_lista_de_canales_se_lee_completa_y_solo_la_suya(): void
    {
        [$ami, $asterisk] = $this->amiConSocket();
        fwrite($asterisk, "Event: Newchannel\r\nUniqueid: cob-5-1\r\n\r\n"
            . "Response: Success\r\nEventList: start\r\nActionID: canales-prueba\r\nMessage: Channels will follow\r\n\r\n"
            . "Event: CoreShowChannel\r\nActionID: canales-prueba\r\nChannel: PJSIP/troncal-00000001\r\nChannelStateDesc: Up\r\nUniqueid: cob-5-1\r\nLinkedid: cob-5-1\r\n\r\n"
            . "Event: Hangup\r\nUniqueid: cob-6-1\r\n\r\n"
            . "Event: CoreShowChannel\r\nActionID: canales-prueba\r\nChannel: PJSIP/101-00000002\r\nChannelStateDesc: Ringing\r\nUniqueid: 1765500000.7\r\nLinkedid: cob-5-1\r\n\r\n"
            . "Event: CoreShowChannelsComplete\r\nActionID: canales-prueba\r\nEventList: Complete\r\nListItems: 2\r\n\r\n");

        $this->assertSame([
            ['uniqueid' => 'cob-5-1', 'linkedid' => 'cob-5-1', 'estado' => 'Up'],
            ['uniqueid' => '1765500000.7', 'linkedid' => 'cob-5-1', 'estado' => 'Ringing'],
        ], $ami->canalesVivos());
        $this->assertStringContainsString("Action: CoreShowChannels\r\nActionID: canales-prueba", fread($asterisk, 200), 'solo pide la lista');
    }

    public function test_una_lista_cortada_o_un_error_no_es_una_lista_vacia(): void
    {
        [$ami, $asterisk] = $this->amiConSocket();
        fwrite($asterisk, "Response: Error\r\nActionID: canales-prueba\r\nMessage: Permission denied\r\n\r\n");
        $this->assertNull($ami->canalesVivos(), 'sin permiso no se sabe qué está vivo');

        [$ami, $asterisk] = $this->amiConSocket();
        fwrite($asterisk, "Response: Success\r\nActionID: canales-prueba\r\n\r\n"
            . "Event: CoreShowChannel\r\nActionID: canales-prueba\r\nChannelStateDesc: Up\r\nUniqueid: cob-5-1\r\n\r\n");
        stream_socket_shutdown($asterisk, STREAM_SHUT_WR);   // la central deja de mandar: la lista quedó a medias
        $this->assertNull($ami->canalesVivos(), 'se cortó antes de terminar la lista');
    }

    public function test_con_espera_corta_una_central_que_no_contesta_no_detiene(): void
    {
        // 12-dic: la espera para conectar y para cada respuesta es la de conEspera. La «central» es un socket local
        // que acepta la conexión y no dice nada (nunca la de verdad).
        $servidor = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);
        $ami = new class($puerto) extends AmiConnectionService {
            public function __construct(int $puerto)
            {
                $this->host = '127.0.0.1';
                $this->port = $puerto;
                $this->username = 'prueba';
                $this->secret = 'clave-de-prueba';
            }
        };

        $inicio = microtime(true);
        $conecto = $ami->conEspera(0.5, fn (AmiConnectionService $a) => $a->connect(false));
        $tardo = microtime(true) - $inicio;
        fclose($servidor);

        $this->assertFalse($conecto, 'sin saludo ni respuesta al login no conecta');
        $this->assertLessThan(2.5, $tardo, 'con medio segundo de espera no se queda los 10 s de antes');
    }
}
