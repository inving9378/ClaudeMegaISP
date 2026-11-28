<?php

namespace Tests\Feature\GestionRed;

use App\Models\Olt;
use App\Models\OltOnu;
use App\Services\OLTsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\CreatesApplication;

/**
 * #2112: freno de borrado de ONUs ante respuestas vacías o parciales de SmartOLT. La respuesta es
 * simulada: nada sale a la red. Correr SOLO por nombre (megaisp_test).
 */
class SmartOltFrenoBorradoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $oltId;

    protected function setUp(): void
    {
        parent::setUp();
        $olt = new Olt();
        $olt->forceFill(['id' => 990000, 'name' => 'OLT SINTETICA'])->save();
        $this->oltId = $olt->id;

        foreach (range(1, 20) as $n) {
            (new OltOnu())->forceFill([
                'sn' => "SINT{$n}", 'unique_external_id' => "sint-{$n}", 'olt_id' => $this->oltId,
                'signal' => 'Warning', 'status' => 'Offline',
            ])->save();
        }
    }

    public static function sincronizaciones(): array
    {
        return [
            'señales' => ['syncOnusSignals', 'getONUsSignals', 'signal', 'Very good'],
            'estados' => ['syncOnusStatus', 'getONUsStatus', 'status', 'Online'],
        ];
    }

    /** @dataProvider sincronizaciones */
    public function test_una_respuesta_vacia_no_borra(string $sync, string $consulta): void
    {
        $resultado = $this->servicio($consulta, [])->$sync();

        $this->assertFalse($resultado['success']);
        $this->assertSame('No existen datos para sincronizar', $resultado['message']);
        $this->assertSame(20, $this->locales());
    }

    /** @dataProvider sincronizaciones */
    public function test_una_respuesta_parcial_no_borra_y_deja_log(string $sync, string $consulta, string $campo, string $nuevo): void
    {
        $log = Log::spy();

        // Llegan 13 de 20: se irían 7 (35%), por encima del umbral del 30%.
        $resultado = $this->servicio($consulta, $this->filas(13, $campo, $nuevo))->$sync();

        $this->assertTrue($resultado['success'], $resultado['message'] ?? '');
        $this->assertSame(20, $this->locales());
        $this->assertSame(13, OltOnu::where('olt_id', $this->oltId)->where($campo, $nuevo)->count());
        $log->shouldHaveReceived('warning')->withArgs(fn ($m, $c = []) => str_starts_with($m, $sync . ': borrado omitido')
            && $c['a_borrar'] === 7 && $c['locales'] === 20)->once();
    }

    /** @dataProvider sincronizaciones */
    public function test_una_respuesta_normal_actualiza_y_borra_las_ausentes(string $sync, string $consulta, string $campo, string $nuevo): void
    {
        // Llegan 14 de 20: se van 6 (30%), dentro del umbral.
        $resultado = $this->servicio($consulta, $this->filas(14, $campo, $nuevo))->$sync();

        $this->assertTrue($resultado['success'], $resultado['message'] ?? '');
        $this->assertSame(14, $this->locales());
        $this->assertSame(14, OltOnu::where('olt_id', $this->oltId)->where($campo, $nuevo)->count());
    }

    private function locales(): int
    {
        return OltOnu::where('olt_id', $this->oltId)->count();
    }

    private function filas(int $cuantas, string $campo, string $valor): array
    {
        return array_map(fn ($n) => [
            'sn' => "SINT{$n}", 'unique_external_id' => "sint-{$n}", 'olt_id' => $this->oltId,
            'board' => 1, 'port' => 1, 'onu' => $n, 'zone_id' => null,
            'signal_1310' => '-20.00', 'signal_1490' => '-21.00',
            $campo => $valor,
        ], range(1, $cuantas));
    }

    private function servicio(string $consulta, array $filas): OLTsService
    {
        $servicio = Mockery::mock(OLTsService::class)->makePartial();
        $servicio->shouldReceive($consulta)->andReturn(['success' => true, 'response' => $filas]);

        return $servicio;
    }
}
