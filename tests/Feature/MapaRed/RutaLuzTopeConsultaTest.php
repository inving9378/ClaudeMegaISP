<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3209 — la consulta recursiva de la ruta de luz lleva tope de tiempo: sin él ocupa un proceso web hasta terminar. */
class RutaLuzTopeConsultaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    public function test_la_consulta_recursiva_lleva_tope_y_corre(): void
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'olt', 'type' => 'olt']);
        $pon = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'out', 'device_id' => $dev]);

        DB::enableQueryLog();
        app(RutaLuzService::class)->desdePuertoPon($pon);
        $cte = collect(DB::getQueryLog())->first(fn ($q) => str_starts_with($q['query'], 'WITH RECURSIVE comp'));

        // solo queda en la bitácora si MySQL la aceptó y la ejecutó
        $this->assertNotNull($cte);
        $this->assertStringContainsString('SELECT /*+ MAX_EXECUTION_TIME(8000) */ t, id FROM comp', $cte['query']);
    }
}
