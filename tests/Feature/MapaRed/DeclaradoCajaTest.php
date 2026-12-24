<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\DeclaradoCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #3338 — suma de lo declarado hasta la caja de servicio: medición en la caja de empalme − fusiones − derivación.
 * Lo estimado o sin capturar no suma. Ids sintéticos; solo la base de pruebas.
 */
class DeclaradoCajaTest extends TestCase
{
    use DatabaseTransactions;

    private const CAJA = 990001;
    private const EMPALME = 990002;
    private const HILO = 990003;

    private function pasos(): array
    {
        return [
            ['concepto' => 'pon', 'caja_id' => null, 'fibra_id' => null, 'detalle' => []],
            ['concepto' => 'troncal', 'caja_id' => null, 'fibra_id' => self::HILO, 'detalle' => []],
            ['concepto' => 'empalme_caja', 'caja_id' => self::EMPALME, 'fibra_id' => null, 'detalle' => []],
            ['concepto' => 'splitter', 'caja_id' => self::CAJA, 'fibra_id' => null, 'puerto_id' => null, 'detalle' => []],
        ];
    }

    private function sembrar(bool $medicion = true, bool $splitterMedido = true): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $t = now();
        if ($medicion) {
            DB::table('mapared_fiber_power_readings')->insert(['layer_id' => self::EMPALME, 'fiber_id' => self::HILO, 'dbm' => -12.5,
                'medido_at' => $t, 'medido_por' => 1, 'user_id' => 1, 'created_at' => $t, 'updated_at' => $t]);
        }
        $hilo = DB::table('mapared_caja_hilos')->insertGetId(['layer_id' => self::EMPALME, 'entrada_id' => 990004, 'fiber_id' => self::HILO,
            'estado' => 'fusion', 'created_at' => $t, 'updated_at' => $t]);
        $emp = DB::table('mapared_caja_empalmes')->insertGetId(['layer_id' => self::EMPALME, 'union' => 'hilo_hilo', 'tipo' => 'fusion',
            'perdida_db' => 0.5, 'estimado' => 0, 'created_at' => $t, 'updated_at' => $t]);
        DB::table('mapared_caja_empalme_extremos')->insert(['empalme_id' => $emp, 'orden' => 1, 'caja_hilo_id' => $hilo, 'created_at' => $t, 'updated_at' => $t]);
        DB::table('mapared_caja_splitters')->insert(['layer_id' => self::CAJA, 'splitter_id' => 990005, 'ratio' => '1:8',
            'perdida_insercion_db' => 10.5, 'estimado' => ! $splitterMedido, 'created_at' => $t, 'updated_at' => $t]);
    }

    private function calcular(): array
    {
        return app(DeclaradoCajaService::class)->desglose($this->pasos(), self::CAJA);
    }

    public function test_suma_medicion_menos_fusion_y_derivacion(): void
    {
        $this->sembrar();
        $r = $this->calcular();
        $this->assertSame(-23.5, $r['total_dbm']);
        $this->assertSame(['medicion', 'fusion', 'derivacion', 'conector'], array_column($r['renglones'], 'clave'));
        $this->assertSame(1, $r['sin_dato']); // conectores
    }

    public function test_splitter_estimado_no_suma(): void
    {
        $this->sembrar(true, false);
        $r = $this->calcular();
        $this->assertSame(-13.0, $r['total_dbm']);
        $this->assertSame(2, $r['sin_dato']);
    }

    public function test_sin_medicion_no_hay_total(): void
    {
        $this->sembrar(false);
        $r = $this->calcular();
        $this->assertNull($r['total_dbm']);
        $this->assertNull($r['renglones'][0]['valor']);
    }
}
