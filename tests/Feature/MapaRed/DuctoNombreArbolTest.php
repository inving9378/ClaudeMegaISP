<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2663 — la fila del ducto/túnel en el árbol de Proyectos lleva nombre (respaldo text → data.name). Correr SOLO por nombre. */
class DuctoNombreArbolTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function ducto(string $text, array $data, string $label = 'name'): MapaRedLayer
    {
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'polyline', 'route' => 'ductos', 'dialog' => 'ducto_tunel', 'icon' => 'mdi-tunnel',
            'label' => $label, 'classification' => 'project', 'coords' => '[]',
            'data' => json_encode($data), 'text' => $text, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return MapaRedLayer::findOrFail($id);
    }

    public function test_ducto_nuevo_trae_nombre_en_el_nodo(): void
    {
        $capa = $this->ducto('Ducto-Z1-1', ['name' => 'Ducto-Z1-1', 'subtipo' => 'ducto']);
        $nodo = app(MapaRedProyectRepository::class)->getLayerData($capa);

        $this->assertSame('Ducto-Z1-1', $capa->text_node);
        $this->assertSame('Ducto-Z1-1', $nodo['name']);
        $this->assertSame('Ducto-Z1-1', $nodo['text_node']);
    }

    public function test_ducto_existente_sin_la_etiqueta_en_data_cae_a_text(): void
    {
        $capa = $this->ducto('Tunel-Z1-2', ['subtipo' => 'tunel'], 'nombre');
        $nodo = app(MapaRedProyectRepository::class)->getLayerData($capa);

        $this->assertSame('Tunel-Z1-2', $capa->text_node);
        $this->assertSame('Tunel-Z1-2', $nodo['name']);
        $this->assertSame('Tunel-Z1-2', $capa->properties['name']);
    }
    public function test_nodo_del_arbol_por_sql_cae_a_text_y_a_data_name(): void
    {
        $repo = app(MapaRedProyectRepository::class);
        $fila = fn ($name, $text, $data) => (object) [
            'id' => 1, 'parent_id' => null, 'name' => $name, 'text' => $text, 'is_layer' => 1,
            'icon' => null, 'icon_color' => null, 'weight' => null, 'distance' => null, 'dialog' => 'ducto_tunel',
            'coords' => '[]', 'data' => json_encode($data), 'type' => 'polyline', 'color' => null, 'layers' => null,
        ];

        $this->assertSame('Ducto-A', $repo->getNodeData($fila('Ducto-A', 'X', ['name' => 'Ducto-A']))['name']);
        $this->assertSame('Tunel-B', $repo->getNodeData($fila(null, 'Tunel-B', ['subtipo' => 'tunel']))['text_node']);
        $this->assertSame('Ducto-C', $repo->getNodeData($fila(null, null, ['name' => 'Ducto-C']))['name']);
    }
}
