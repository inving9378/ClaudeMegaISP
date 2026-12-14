<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\AmiFalso;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;
use Tests\Feature\CobranzaBlaster\Apoyo\VozFalsa;

/**
 * 12-dic (decisión de Irving, auditoría #15): cobranza:llamada-prueba es una prueba del técnico y nunca
 * parece la llamada de un cliente. Antes guardaba una llamada real con el primer cliente de la base, no
 * tomaba el candado ni contaba canales, guardaba el uniqueid después de marcar y, si algo fallaba,
 * dejaba una fila «pendiente». Nada llega a Asterisk: el AMI y la voz son de mentira.
 */
class LlamadaPruebaComandoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    private const CAMPANA = 'PRUEBA-VALIDACION-ITEM-67';

    private VozFalsa $voz;

    /** @var array<string, mixed>|null cómo estaba la fila en el momento de marcar */
    private ?array $alMarcar = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        $this->voz = new VozFalsa();
        $this->app->instance(CobranzaTtsService::class, $this->voz);
        // Un cliente real en la base: antes la prueba se guardaba a su nombre.
        $this->cliente('0000000400');
        $this->amiDelContenedor->alMarcar = function (int $id, string $uid) {
            $this->alMarcar = (array) DB::table('cobranza_llamadas')->where('id', $id)->first(['estado', 'ami_uniqueid', 'prueba', 'client_id']);
            $this->alMarcar['channelId'] = $uid;

            return ['success' => true, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba-0002', 'uniqueid' => $uid];
        };
    }

    private function filas(): array
    {
        $campana = DB::table('cobranza_campanas')->where('nombre', self::CAMPANA)->value('id');

        return $campana ? DB::table('cobranza_llamadas')->where('campana_id', $campana)->orderBy('id')
            ->get(['id', 'estado', 'prueba', 'client_id', 'ami_uniqueid', 'ami_channel'])->map(fn ($f) => (array) $f)->all() : [];
    }

    public function test_es_una_llamada_de_prueba_sin_cliente_y_con_su_uniqueid_antes_de_marcar(): void
    {
        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000401'])->assertExitCode(0);

        $filas = $this->filas();
        $this->assertCount(1, $filas);
        $f = $filas[0];
        $this->assertSame(1, (int) $f['prueba'], 'es de prueba: no sale en el Dashboard ni la toma el marcador');
        $this->assertNull($f['client_id'], 'no se le carga a ningún cliente');
        $this->assertSame('marcando', $f['estado']);
        $this->assertSame('PJSIP/prueba-0002', $f['ami_channel']);

        $this->assertSame('marcando', $this->alMarcar['estado'], 'ya estaba marcando al marcar');
        $this->assertSame($this->alMarcar['channelId'], $this->alMarcar['ami_uniqueid'], 'el uniqueid se guardó antes de marcar');
        $this->assertSame($f['ami_uniqueid'], $this->alMarcar['channelId']);
        $this->assertTrue(BlastCampanaJob::candado()->get(), 'suelta el candado al terminar');
    }

    public function test_no_marca_mientras_el_marcador_tiene_el_candado(): void
    {
        $candado = BlastCampanaJob::candado();
        $this->assertTrue($candado->get());

        try {
            $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000402'])->assertExitCode(1);
        } finally {
            $candado->release();
        }

        $this->assertSame([], $this->amiDelContenedor->marcadas);
        $this->assertSame([], $this->filas(), 'ni una fila pendiente');
    }

    public function test_respeta_el_tope_de_canales_de_la_troncal(): void
    {
        $this->campana(['nombre' => self::CAMPANA, 'estado' => 'borrador', 'max_canales_simultaneos' => 1]);
        $otra = $this->campana(['nombre' => 'Otra campaña']);
        $this->llamada($otra, $this->cliente('0000000403'), '0000000403', [
            'estado' => 'marcando', 'intentos' => 1, 'ultimo_intento_at' => now(), 'ami_uniqueid' => 'cob-990001-1',
        ]);

        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000404'])->assertExitCode(1);

        $this->assertSame([], $this->amiDelContenedor->marcadas);
        $this->assertSame([], $this->filas());
    }

    public function test_si_falla_la_voz_queda_fallida_y_no_pendiente(): void
    {
        $this->voz->falla = true;

        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000405'])->assertExitCode(1);

        $this->assertSame(['fallida'], array_column($this->filas(), 'estado'));
        $this->assertSame([], $this->amiDelContenedor->marcadas);
    }

    public function test_si_no_conecta_con_la_central_queda_fallida(): void
    {
        $this->amiDelContenedor->conecta = false;

        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000406'])->assertExitCode(1);

        $this->assertSame(['fallida'], array_column($this->filas(), 'estado'));
    }

    public function test_si_la_central_no_la_acepta_queda_fallida(): void
    {
        $this->amiDelContenedor->alMarcar = fn (int $id, string $uid) => ['success' => false, 'enviada' => true, 'respondio' => true, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];

        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000407'])->assertExitCode(1);

        $this->assertSame(['fallida'], array_column($this->filas(), 'estado'));
        $this->assertTrue(BlastCampanaJob::candado()->get(), 'suelta el candado también si falla');
    }

    /** 14-dic: sin respuesta de la central la llamada pudo salir (como en el marcador): no se da por fallida. */
    public function test_si_la_central_no_responde_se_queda_marcando(): void
    {
        $this->amiDelContenedor->alMarcar = fn (int $id, string $uid) => ['success' => false, 'enviada' => true, 'respondio' => false, 'channel' => 'PJSIP/prueba', 'uniqueid' => $uid];

        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000408'])
            ->expectsOutputToContain('pudo salir')
            ->assertExitCode(1);

        $this->assertSame(['marcando'], array_column($this->filas(), 'estado'));
        $this->assertNotNull(DB::table('cobranza_llamadas')->where('telefono', '0000000408')->value('ami_uniqueid'));
        $this->assertTrue(BlastCampanaJob::candado()->get(), 'suelta el candado');
    }

    public function test_un_error_a_media_orden_se_queda_marcando_y_si_no_llego_es_fallida(): void
    {
        $this->amiDelContenedor->alMarcar = fn () => throw new \RuntimeException('se cayó a media orden');
        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000409'])->assertExitCode(1);
        $this->assertSame('marcando', DB::table('cobranza_llamadas')->where('telefono', '0000000409')->value('estado'));

        $this->amiDelContenedor->alMarcar = fn (int $id, string $uid) => ['success' => false, 'enviada' => false, 'respondio' => false, 'uniqueid' => $uid];
        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000410'])->assertExitCode(1);
        $this->assertSame('fallida', DB::table('cobranza_llamadas')->where('telefono', '0000000410')->value('estado'));
    }

    public function test_sin_identificador_que_asterisk_acepte_no_marca(): void
    {
        // Un nombre con solo < > y comillas: no está vacío, pero en Asterisk queda vacío.
        $this->linea(['callerid_nombre' => '"<>"', 'callerid_numero' => null]);

        $this->artisan('cobranza:llamada-prueba', ['telefono' => '0000000409'])->assertExitCode(1);

        $this->assertSame([], $this->amiDelContenedor->marcadas);
        $this->assertSame([], $this->filas(), 'ni una fila');
    }
}
