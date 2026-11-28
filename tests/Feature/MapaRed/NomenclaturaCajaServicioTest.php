<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1929 (nomenclatura automática 2/6). Correr por nombre de archivo, solo sobre BD de pruebas. */
class NomenclaturaCajaServicioTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(array $data = ['distrito' => 7, 'zona' => 31], int $puertos = 4, string $clasif = 'project'): MapaRedLayer
    {
        return MapaRedLayer::create(['classification' => $clasif, 'type' => 'marker', 'route' => 'serviceboxs', 'dialog' => 'service_box',
            'text' => 'caja prueba', 'icon' => 'mdi-package', 'label' => 'name', 'coords' => ['lat' => 1, 'lng' => 1], 'data' => $data, 'inputs' => $puertos]);
    }

    public function test_dos_cajas_bajo_mismo_distrito_zona_reciben_consecutivos_distintos(): void
    {
        $a = $this->caja();
        $b = $this->caja();
        $this->assertSame(1, $a->fresh()->data['caja']);
        $this->assertSame(2, $b->fresh()->data['caja']);
        $this->assertSame(['D7Z31C1:1', 'D7Z31C1:2', 'D7Z31C1:3', 'D7Z31C1:4'],
            Nomenclature::where('mapared_layer_id', $a->id)->orderBy('id')->pluck('name')->all());
        $this->assertSame(8, Nomenclature::whereIn('mapared_layer_id', [$a->id, $b->id])->distinct()->count('name'));
    }

    public function test_salta_consecutivos_ya_existentes_en_el_catalogo(): void
    {
        Nomenclature::create(['name' => 'D7Z31C1:1']);
        $this->assertSame(2, $this->caja()->fresh()->data['caja']);
    }

    public function test_sin_distrito_y_zona_no_inventa_nomenclatura(): void
    {
        $c = $this->caja(['distrito' => 7]);
        $this->assertSame(0, Nomenclature::where('mapared_layer_id', $c->id)->count());
    }

    public function test_reservada_en_proyectos_y_asignable_en_red(): void
    {
        $c = $this->caja();
        $n = Nomenclature::where('mapared_layer_id', $c->id)->first();
        $this->assertTrue($n->estaReservada());
        $this->assertFalse(Nomenclature::asignables()->where('id', $n->id)->exists());
        DB::table('mapared_layers')->where('id', $c->id)->update(['classification' => 'network']);
        $this->assertFalse($n->fresh()->estaReservada());
        $this->assertTrue(Nomenclature::asignables()->where('id', $n->id)->exists());
    }

    public function test_no_se_reutiliza_tras_borrar_la_caja(): void
    {
        $a = $this->caja();
        $a->delete();
        $b = $this->caja();
        $this->assertSame(2, $b->fresh()->data['caja']);
        $this->assertSame(4, Nomenclature::where('mapared_layer_id', $a->id)->count());
        $this->assertTrue(Nomenclature::where('mapared_layer_id', $a->id)->first()->estaReservada());
    }

    public function test_dos_altas_seguidas_con_contador_compartido_no_repiten(): void
    {
        $nums = [];
        for ($i = 0; $i < 5; $i++) {
            $nums[] = $this->caja(['distrito' => 7, 'zona' => 31], 1)->fresh()->data['caja'];
        }
        $this->assertSame($nums, array_values(array_unique($nums)));
    }

    public function test_junction_box_no_genera(): void
    {
        $c = MapaRedLayer::create(['classification' => 'project', 'type' => 'marker', 'route' => 'x', 'dialog' => 'junction_box', 'text' => 'e',
            'icon' => 'i', 'label' => 'name', 'coords' => ['lat' => 1, 'lng' => 1], 'data' => ['distrito' => 7, 'zona' => 31]]);
        $this->assertSame(0, Nomenclature::where('mapared_layer_id', $c->id)->count());
    }
}
