<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\PotenciaCapturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #3074 — serie mensual de capturas. Datos inventados; solo megaisp_test. */
class PotenciaHistorialMensualTest extends TestCase
{
    use DatabaseTransactions;

    private const CAJA = 987074;

    private function captura(string $fecha, array $lecturas): void
    {
        $id = DB::table('mapared_potencia_capturas')->insertGetId([
            'layer_id' => self::CAJA, 'tipo' => 'antes', 'capturada_at' => $fecha, 'created_at' => $fecha, 'updated_at' => $fecha,
        ]);
        foreach ($lecturas as [$cliente, $rx]) {
            DB::table('mapared_potencia_captura_lecturas')->insert([
                'captura_id' => $id, 'client_id' => $cliente, 'rx_dbm' => $rx, 'en_vivo' => false,
                'created_at' => $fecha, 'updated_at' => $fecha,
            ]);
        }
    }

    public function test_agrupa_por_mes_y_cliente_sin_contar_doble_el_puerto(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $mes = now()->startOfMonth();
        $anterior = $mes->copy()->subMonth();
        $this->captura($anterior->toDateTimeString(), [[987001, -18], [987001, -18], [987002, -22], [987003, null]]);
        $this->captura($mes->toDateTimeString(), [[987001, -20]]);
        $this->captura($mes->copy()->subMonths(30)->toDateTimeString(), [[987001, -10]]);

        $r = app(PotenciaCapturaService::class)->mensual(self::CAJA);

        $this->assertSame([$anterior->format('Y-m'), $mes->format('Y-m')], array_column($r['meses'], 'mes'));
        $this->assertSame(2, $r['meses'][0]['lecturas']);
        $this->assertEquals(-20.0, $r['meses'][0]['promedio']);
        $this->assertEquals(-22.0, $r['meses'][0]['minima']);
        $this->assertEquals(-18.0, $r['meses'][0]['maxima']);
        $this->assertSame([987001, 987002], array_column($r['clientes'], 'client_id'));
        $this->assertCount(2, $r['clientes'][0]['meses']);
    }
}
