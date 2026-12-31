<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\EtiquetaCajaService;
use App\Modules\Addons\MapaRed\Support\EtiquetaCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Item #4044 — EtiquetaCajaService, EtiquetaCaja y el comando que los consume
 * (mapared:etiquetas-cajas-anomalias; no hay controlador HTTP). Correr por nombre de archivo, solo sobre BD de pruebas.
 */
class EtiquetaCajaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function capa(?string $nombre, array $data = [], $project = null): object
    {
        return (object) ['nombre_gen' => $nombre, 'data' => json_encode($data), 'project_id' => $project];
    }

    private function svc(): EtiquetaCajaService
    {
        return app(EtiquetaCajaService::class);
    }

    public function test_formato_completo_y_con_huecos(): void
    {
        $this->assertSame('D03-Z02-C015', EtiquetaCaja::formato(3, 2, 15));
        $this->assertSame('SIN-DISTRITO-SIN-ZONA-SIN-CAJA', EtiquetaCaja::formato(null, null, null));
        $this->assertSame('D01-SIN-ZONA-C002', EtiquetaCaja::formato(1, null, 2));
    }

    public function test_etiqueta_desde_el_nombre(): void
    {
        $this->assertSame('D03-Z02-C015', $this->svc()->etiqueta($this->capa('D3Z2C15')));
    }

    public function test_zona_y_caja_de_los_datos_si_el_nombre_no_los_trae(): void
    {
        $p = $this->svc()->partes($this->capa('caja inventada', ['zona' => '4', 'caja' => 7, 'distrito' => 2]));
        $this->assertSame([2, 4, 7], [$p['distrito'], $p['zona'], $p['caja']]);
    }

    public function test_variante_w_es_agresiva(): void
    {
        $p = $this->svc()->partes($this->capa('D1W2C3'));
        $this->assertTrue($p['agresiva']);
        $this->assertSame([1, 2, 3], [$p['distrito'], $p['zona'], $p['caja']]);
    }

    public function test_distrito_contradictorio_gana_el_de_los_datos(): void
    {
        $p = $this->svc()->partes($this->capa('D1Z2C3', ['distrito' => 5]));
        $this->assertSame(5, $p['distrito']);
        $this->assertTrue($p['distrito_contradictorio']);
    }

    public function test_distrito_de_la_carpeta_del_proyecto(): void
    {
        $padre = DB::table('mapared_proyects')->insertGetId(['name' => 'DISTRITO 9', 'parent_id' => null]);
        $hijo = DB::table('mapared_proyects')->insertGetId(['name' => 'subcarpeta inventada', 'parent_id' => $padre]);
        $p = $this->svc()->partes($this->capa('Z2C3', [], $hijo));
        $this->assertSame([9, 2, 3], [$p['distrito'], $p['zona'], $p['caja']]);
    }

    public function test_sin_datos_todo_nulo_y_numeros_invalidos_se_ignoran(): void
    {
        $p = $this->svc()->partes($this->capa('sin clave', ['zona' => 0, 'caja' => 'x']));
        $this->assertSame([null, null, null], [$p['distrito'], $p['zona'], $p['caja']]);
        $this->assertSame('SIN-DISTRITO-SIN-ZONA-SIN-CAJA', $this->svc()->etiqueta($this->capa(null)));
    }

    public function test_comando_cuenta_anomalias_de_cajas_inventadas(): void
    {
        $base = ['type' => 'marker', 'dialog' => 'service_box', 'text' => 'caja prueba', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'lat' => 1, 'lng' => 1];
        $a = DB::table('mapared_layers')->insertGetId($base + ['data' => json_encode(['name' => 'D88Z1C1'])]);
        $b = DB::table('mapared_layers')->insertGetId($base + ['data' => json_encode(['name' => 'D88Z1C1'])]);
        $c = DB::table('mapared_layers')->insertGetId($base + ['data' => json_encode(['name' => 'sin clave'])]);

        $this->assertSame(0, Artisan::call('mapared:etiquetas-cajas-anomalias', ['--ids' => 0]));
        $salida = Artisan::output();
        $this->assertStringContainsString('etiqueta_repetida', $salida);
        $this->assertStringContainsString("$a, $b", $salida);
        $this->assertStringContainsString((string) $c, $salida);
    }
}
