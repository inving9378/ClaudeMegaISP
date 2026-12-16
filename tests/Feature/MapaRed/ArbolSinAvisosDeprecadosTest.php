<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Tests\TestCase;

/**
 * #2883: armar el árbol no debe disparar avisos «json_decode(): Passing null» por cada nodo
 * (14 mil avisos por carga en frío frenaban /mapa-red/api/projects*).
 */
class ArbolSinAvisosDeprecadosTest extends TestCase
{
    public function test_get_node_data_con_campos_nulos_no_avisa_ni_cambia_el_resultado(): void
    {
        $avisos = 0;
        set_error_handler(function () use (&$avisos) { $avisos++; return true; }, E_DEPRECATED);
        try {
            $nodo = (object) ['id' => 1, 'parent_id' => null, 'is_layer' => true, 'classification' => 'marker',
                'name' => 'N', 'text' => null, 'icon' => null, 'icon_color' => null, 'weight' => null,
                'distance' => null, 'dialog' => null, 'coords' => null, 'data' => null, 'type' => null,
                'color' => null, 'layers' => null];
            $r = app(MapaRedProyectRepository::class)->getNodeData($nodo, 'marker');
        } finally {
            restore_error_handler();
        }
        $this->assertSame(0, $avisos);
        $this->assertNull($r['coords']);
        $this->assertNull($r['data']);
        $this->assertNull($r['layers']);
    }
}
