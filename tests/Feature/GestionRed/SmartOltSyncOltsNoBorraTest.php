<?php

namespace Tests\Feature\GestionRed;

use App\Services\OLTsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\CreatesApplication;

/**
 * #2116: ningún sync da de baja OLTs (borrarían en cascada ONUs, tarjetas y puertos). Las respuestas
 * de SmartOLT son sintéticas: nada sale a la red. Correr SOLO por nombre (megaisp_test).
 */
class SmartOltSyncOltsNoBorraTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PRESENTE = 990001;

    private const AUSENTE = 990002;

    private const TABLAS = ['olts', 'olt_onus', 'olt_cards', 'olt_pon_ports'];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        foreach ([self::PRESENTE, self::AUSENTE] as $id) {
            DB::table('olts')->insert(['id' => $id, 'name' => "OLT-PRUEBA-{$id}"]);
            DB::table('olt_onus')->insert(['olt_id' => $id, 'sn' => "SN-PRUEBA-{$id}"]);
            DB::table('olt_cards')->insert(['olt_id' => $id, 'slot' => 1]);
            DB::table('olt_pon_ports')->insert(['olt_id' => $id, 'board' => 1, 'pon_port' => 1]);
        }
    }

    public function test_sync_olts_con_menos_olts_no_borra_y_avisa_las_ausentes(): void
    {
        $antes = $this->conteos();
        $log = Log::spy();
        $servicio = $this->servicio([['id' => self::PRESENTE, 'name' => 'OLT-RENOMBRADA']]);

        $this->assertTrue($servicio->syncOlts()['success']);

        $this->assertSame($antes, $this->conteos());
        $this->assertDatabaseHas('olts', ['id' => self::PRESENTE, 'name' => 'OLT-RENOMBRADA']);
        $log->shouldHaveReceived('warning')->withArgs(function ($mensaje, $contexto = []) {
            $ids = array_column($contexto['ausentes'] ?? [], 'id');

            return str_contains($mensaje, 'OLTs ausentes')
                && in_array(self::AUSENTE, $ids) && !in_array(self::PRESENTE, $ids);
        })->once();
        $aviso = DB::table('general_notifications')->where('code', 'olt-ausente-smartolt')->latest('id')->first();
        $this->assertStringContainsString('OLT-PRUEBA-' . self::AUSENTE, $aviso->description);
    }

    public function test_sync_olts_sin_olts_no_borra_nada_y_no_repite_el_aviso_del_dia(): void
    {
        $antes = $this->conteos();
        $servicio = $this->servicio([]);

        $this->assertTrue($servicio->syncOlts()['success']);
        $this->assertTrue($servicio->syncOlts()['success']);

        $this->assertSame($antes, $this->conteos());
        $this->assertSame(1, DB::table('general_notifications')->where('code', 'olt-ausente-smartolt')->count());
    }

    public function test_sync_temperaturas_con_menos_olts_solo_actualiza_y_no_borra(): void
    {
        $antes = $this->conteos();
        $servicio = $this->servicio([], [
            ['olt_id' => self::PRESENTE, 'olt_name' => 'OLT-PRUEBA-' . self::PRESENTE, 'uptime' => '3 días', 'env_temp' => '41'],
        ]);

        $this->assertTrue($servicio->syncTemperatures()['success']);

        $this->assertSame($antes, $this->conteos());
        $this->assertDatabaseHas('olts', ['id' => self::PRESENTE, 'env_temp' => '41', 'uptime' => '3 días']);
    }

    public function test_sync_temperaturas_sin_olts_conocidas_no_borra_ni_crea(): void
    {
        $antes = $this->conteos();

        $vacia = $this->servicio([], [])->syncTemperatures();
        $this->assertFalse($vacia['success']);

        $ajena = $this->servicio([], [
            ['olt_id' => 990099, 'olt_name' => 'OLT-AJENA', 'uptime' => '1', 'env_temp' => '30'],
        ])->syncTemperatures();
        $this->assertTrue($ajena['success'], $ajena['message'] ?? '');

        $this->assertSame($antes, $this->conteos());
    }

    private function conteos(): array
    {
        return array_map(fn ($tabla) => DB::table($tabla)->count(), array_combine(self::TABLAS, self::TABLAS));
    }

    private function servicio(array $olts, array $temperaturas = []): OLTsService
    {
        return new class($olts, $temperaturas) extends OLTsService {
            public function __construct(private array $olts, private array $temperaturas)
            {
                parent::__construct();
            }

            public function getOlts()
            {
                return ['success' => true, 'data' => $this->olts];
            }

            public function getUpTimeEnviromentTemperatureByOlt()
            {
                return ['success' => true, 'response' => $this->temperaturas];
            }
        };
    }
}
