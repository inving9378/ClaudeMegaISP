<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\ElementosDeZonaService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3100 — elementos dentro de las zonas elegidas (datos genéricos). */
class ElementosDeZonaTest extends TestCase
{
    public function test_punto_dentro_linea_que_cruza_y_lo_de_fuera()
    {
        $p = fn (float $lat, float $lng) => ['lat' => $lat, 'lng' => $lng];
        $alta = fn (string $dialog, array $coords) => DB::table('mapared_layers')->insertGetId([
            'project_id' => null, 'classification' => 'network', 'type' => 'marker',
            'dialog' => $dialog, 'route' => '', 'text' => '', 'icon' => '', 'label' => 'name', 'data' => '{}', 'coords' => json_encode($coords), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $zona = $alta('region', [[$p(10, 10), $p(10, 11), $p(11, 11), $p(11, 10)]]);
        $dentro = $alta('service_box', $p(10.5, 10.5));
        $alta('service_box', $p(20, 20));
        $cruza = $alta('route', [$p(10.5, 9), $p(10.5, 12)]);
        $alta('route', [$p(12, 9), $p(12, 12)]);
        $alta('note', $p(10.5, 10.5));

        $servicio = app(ElementosDeZonaService::class);

        $this->assertSame([$dentro, $cruza], array_column($servicio->elementos([$zona]), 'id'));
        $this->assertSame([], $servicio->elementos([$dentro]), 'un id que no es región no cuenta como zona');

        // #3202 — sin puertos ni cable: sin dato
        [$caja, $ruta] = $servicio->elementos([$zona]);
        $this->assertSame([null, null, null, null], [$caja['hilos'], $caja['puertos_libres'], $ruta['hilos'], $ruta['puertos_libres']]);

        foreach (['libre', 'libre', 'ocupado'] as $i => $estado) {
            DB::table('mapared_puertos')->insert(['puertable_type' => MapaRedLayer::class, 'puertable_id' => $dentro,
                'rol' => 'nap_salida', 'numero' => (string) ($i + 1), 'estado' => $estado]);
        }
        DB::table('mapared_cables')->insert(['nombre' => 'C', 'numero_hilos' => 48, 'ruta_layer_id' => $cruza]);

        [$caja, $ruta] = $servicio->elementos([$zona]);
        $this->assertSame([2, 48], [$caja['puertos_libres'], $ruta['hilos']]);

        // con salidas de splitter, mandan las salidas
        DB::table('mapared_caja_salidas')->insert(['layer_id' => $dentro, 'splitter_id' => 1, 'salida' => 1, 'estado' => 'ocupado']);
        $this->assertSame(0, $servicio->elementos([$zona])[0]['puertos_libres']);
    }
}
