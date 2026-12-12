<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/** Item #2771 — el conteo de ramas cortadas sale del mismo conjunto que se dibuja. Correr por nombre de archivo. */
class RutaEncendidaConteoCortesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_conteo_de_cortes_coincide_con_cajas_marcadas_y_separa_las_sin_geometria(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $m = 'Unión sin corte registrado';
        $avisos = [$m => [
            'a' => ['hilo_id' => 1, 'caja_id' => 10],
            'b' => ['hilo_id' => 2, 'caja_id' => 11],
            'c' => ['hilo_id' => 3, 'caja_id' => 99], // caja que no se dibuja
            'd' => ['hilo_id' => 4, 'caja_id' => null],
        ]];
        $r = ['motivo' => null, 'avisos' => [], 'cajas' => [['id' => 10], ['id' => 11], ['id' => 12]]];
        $f = new ReflectionMethod(RutaEncendidaService::class, 'avisar');
        $f->setAccessible(true);
        $args = [&$r, $avisos];
        $f->invokeArgs(null, $args);

        $marcadas = count(array_filter($r['cajas'], fn ($c) => isset($c['corte_motivo'])));
        $this->assertSame(2, $marcadas);
        $this->assertSame(4, $r['cortes']['total']);
        $this->assertSame($marcadas, $r['cortes']['dibujados']);
        $this->assertSame(2, $r['cortes']['sin_geometria']);
        $this->assertSame($r['cortes']['total'], array_sum(array_column($r['avisos'], 'ramas')));
    }
}
