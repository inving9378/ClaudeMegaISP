<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2089 — aplicar R3 y revertir exactamente lo insertado. Correr por nombre de archivo. */
class CompletarCortesR3Test extends TestCase
{
    use DatabaseTransactions;

    private string $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->ids = sys_get_temp_dir().'/r3-ids-'.uniqid().'.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->ids);
        parent::tearDown();
    }

    private function caja(): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'junction_box', 'text' => 'caja', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 1.5, 'lng' => 5]);
    }

    /** @return array{0:int,1:array<int,int>} hilo y fila de ruta por entrada */
    private function hilo(int $caja, array $entradas): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 10]]), 'distance' => 1000]);
        $rutas = [];
        foreach ($entradas as $e) {
            $rutas[$e] = DB::table('mapared_layers_routes')->insertGetId(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
        }

        return [DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]), $rutas];
    }

    private function une(int $a, int $ea, int $b, int $eb, int $caja): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => F::class, 'from_id' => $a, 'to_type' => F::class, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    public function test_aplica_solo_r3_y_revierte_exactamente_lo_insertado(): void
    {
        $caja = $this->caja();
        [$paso] = $this->hilo($caja, [1, 2]);            // R2: no se toca
        [$suelto, $rutas] = $this->hilo($caja, [3, 4]);  // R3
        [$punta] = $this->hilo($caja, [5]);
        $this->une($paso, 1, $paso, 2, $caja);
        $this->une($suelto, 4, $punta, 5, $caja);
        $previo = DB::table('mapared_fibers_cut')->insertGetId(['fiber_id' => $punta, 'layer_id' => $caja, 'state' => 'open', 'current_input' => 5]);
        $antes = DB::table('mapared_fibers_cut')->orderBy('id')->get()->toJson();

        $this->artisan('mapared:completar-cortes-r3')->assertExitCode(0);
        $this->artisan('mapared:completar-cortes-r3', ['--aplicar' => true])->assertExitCode(1);
        $this->assertSame($antes, DB::table('mapared_fibers_cut')->orderBy('id')->get()->toJson());

        $this->artisan('mapared:completar-cortes-r3', ['--aplicar' => true, '--ids' => $this->ids])->assertExitCode(0);
        $cortes = DB::table('mapared_fibers_cut')->where('fiber_id', $suelto)->orderBy('current_input')->get();
        $this->assertSame([['open', 3, $rutas[3]], ['close', 4, $rutas[4]]],
            $cortes->map(fn ($c) => [$c->state, (int) $c->current_input, (int) $c->route_id])->all());
        $this->assertSame([$caja, 1.5, 5.0], [(int) $cortes[0]->layer_id, (float) $cortes[0]->lat, (float) $cortes[0]->lng]);
        $this->assertSame(0, DB::table('mapared_fibers_cut')->where('fiber_id', $paso)->count());
        $json = json_decode(file_get_contents($this->ids), true);
        $this->assertEqualsCanonicalizing(DB::table('mapared_fibers_cut')->where('id', '>', $previo)->pluck('id')->all(), array_column($json['filas'], 'id'));

        // El archivo de ids no se pisa.
        $this->artisan('mapared:completar-cortes-r3', ['--aplicar' => true, '--ids' => $this->ids])->assertExitCode(1);

        $this->artisan('mapared:completar-cortes-r3', ['--revertir' => $this->ids])->assertExitCode(0);
        $this->assertSame($antes, DB::table('mapared_fibers_cut')->orderBy('id')->get()->toJson());
    }

    /** #2618 — candado #2461: en un entorno protegido, sin la confirmación, ni aplica ni revierte. */
    public function test_entorno_protegido_sin_confirmacion_no_escribe(): void
    {
        $dir = sys_get_temp_dir().'/r3-candado-'.uniqid();
        mkdir($dir, 0775, true);
        config(['mapared.aplicar_produccion.permitir' => false, 'mapared.aplicar_produccion.respaldo_dir' => $dir,
            'mapared.aplicar_produccion.respaldo_minutos' => 60, 'mapared.aplicar_produccion.bitacora' => $dir.'/bitacora.log']);
        $caja = $this->caja();
        [$suelto] = $this->hilo($caja, [3, 4]);
        [$punta] = $this->hilo($caja, [5]);
        $this->une($suelto, 4, $punta, 5, $caja);
        $antes = DB::table('mapared_fibers_cut')->orderBy('id')->get()->toJson();
        file_put_contents($this->ids.'.rev', json_encode(['item' => 2089, 'regla' => 'R3', 'base' => DB::connection()->getDatabaseName(),
            'creado' => now()->toDateTimeString(), 'filas' => [['id' => 1, 'fiber_id' => 1, 'layer_id' => 1, 'current_input' => 1]]]));

        Artisan::call('list'); // arranca el kernel de consola antes de cambiar el entorno
        $this->app['env'] = 'production';
        try {
            $this->assertNotSame(0, Artisan::call('mapared:completar-cortes-r3', ['--aplicar' => true, '--ids' => $this->ids]));
            $this->assertFileDoesNotExist($this->ids);
            $this->assertNotSame(0, Artisan::call('mapared:completar-cortes-r3', ['--revertir' => $this->ids.'.rev']));
            $this->assertSame($antes, DB::table('mapared_fibers_cut')->orderBy('id')->get()->toJson());
            $this->assertStringContainsString('negado', (string) file_get_contents($dir.'/bitacora.log'));
        } finally {
            $this->app['env'] = 'testing';
            @unlink($this->ids.'.rev');
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }
    }
}
