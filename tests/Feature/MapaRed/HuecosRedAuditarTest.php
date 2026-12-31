<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Console\HuecosRedAuditarCommand;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #3195 — listado de solo lectura de cajas sin enlazar y buffers incompletos. Datos sintéticos. */
class HuecosRedAuditarTest extends TestCase
{
    use DatabaseTransactions;

    public function test_detecta_caja_sin_entradas_y_entrada_sin_hilos(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $now = now();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-3195', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $mk = fn () => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $p,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $a = $mk();
        $b = $mk();
        $en = DB::table('mapared_caja_entradas')->insertGetId(['layer_id' => $b, 'lado' => 'izq', 'posicion' => 1, 'ruta_id' => 999999, 'created_at' => $now, 'updated_at' => $now]);

        $motivos = collect((new HuecosRedAuditarCommand)->huecos())->map(fn ($f) => $f[0].':'.$f[2])->all();

        $this->assertContains("$a:caja_sin_entradas", $motivos);
        $this->assertContains("$b:entrada_sin_hilos", $motivos);
        $this->assertSame(0, DB::table('mapared_caja_hilos')->where('entrada_id', $en)->count());
    }
}
