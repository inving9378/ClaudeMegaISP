<?php

namespace Tests\Feature\Olts;

use App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt;
use App\Modules\Addons\GestionRed\Olt\ServicioOlt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #3484 — ONUs desconfiguradas leídas solo de la copia local, con conector simulado (sin red).
 * Datos sintéticos en transacción; correr SOLO por nombre de archivo (megaisp_test).
 */
class DesconfiguradasLocalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lista_las_desconfiguradas_de_la_copia_local_sin_tocar_el_conector(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $conector = \Mockery::mock(ConectorOlt::class);
        $conector->shouldReceive('nombre')->andReturn('prueba');
        $conector->shouldNotReceive('sincronizar');

        $uno = DB::table('olts')->insertGetId(['name' => 'OLT UNO']);
        $dos = DB::table('olts')->insertGetId(['name' => 'OLT DOS']);
        DB::table('olt_unconfigured_onus')->delete();
        foreach ([['PRUEBA-A', $uno], ['PRUEBA-B', $uno], ['OTRA-C', $dos]] as [$sn, $olt]) {
            DB::table('olt_unconfigured_onus')->insert([
                'sn' => $sn, 'olt_id' => $olt, 'board' => '1', 'port' => '2', 'onu_type_name' => 'TIPO X',
                'last_synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $servicio = new ServicioOlt($conector);

        $todas = $servicio->desconfiguradas();
        $this->assertSame(3, $todas['total']);
        $this->assertNotNull($todas['sincronizado_en']);

        $deUna = $servicio->desconfiguradas($uno);
        $this->assertSame(2, $deUna['total']);
        $this->assertSame('OLT UNO', $deUna['filas'][0]['olt_str']);

        $this->assertSame(1, $servicio->desconfiguradas(null, 'OTRA')['total']);
    }
}
