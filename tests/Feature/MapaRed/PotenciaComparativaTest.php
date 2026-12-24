<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\PotenciaCapturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #3026 — comparativa antes/después por cliente. Datos inventados; solo megaisp_test. */
class PotenciaComparativaTest extends TestCase
{
    use DatabaseTransactions;

    private const CAJA = 987026;

    private function captura(string $tipo, string $fecha, array $lecturas): void
    {
        $id = DB::table('mapared_potencia_capturas')->insertGetId([
            'layer_id' => self::CAJA, 'tipo' => $tipo, 'capturada_at' => $fecha, 'created_at' => $fecha, 'updated_at' => $fecha,
        ]);
        foreach ($lecturas as [$cliente, $rx]) {
            DB::table('mapared_potencia_captura_lecturas')->insert([
                'captura_id' => $id, 'client_id' => $cliente, 'rx_dbm' => $rx, 'en_vivo' => false,
                'created_at' => $fecha, 'updated_at' => $fecha,
            ]);
        }
    }

    public function test_compara_la_ultima_de_cada_tipo_por_cliente(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->captura('antes', now()->subDays(3)->toDateTimeString(), [[987001, -10]]);
        $this->captura('antes', now()->subDays(2)->toDateTimeString(), [[987001, -25], [987002, -20]]);
        $this->captura('despues', now()->subDay()->toDateTimeString(), [[987001, -21], [987003, null]]);
        $this->captura('automatica', now()->toDateTimeString(), [[987001, -5]]);

        $r = app(PotenciaCapturaService::class)->comparar(self::CAJA);
        $filas = collect($r['clientes'])->keyBy('client_id');

        $this->assertSame([987001, 987002, 987003], $filas->keys()->sort()->values()->all());
        $this->assertEquals(4.0, $filas[987001]['diferencia_db']);
        $this->assertNull($filas[987002]['diferencia_db']);
        $this->assertNull($filas[987003]['antes_dbm']);
    }

    public function test_sin_capturas_no_falla(): void
    {
        $r = app(PotenciaCapturaService::class)->comparar(self::CAJA);

        $this->assertSame([null, null, []], [$r['antes'], $r['despues'], $r['clientes']]);
    }
}
