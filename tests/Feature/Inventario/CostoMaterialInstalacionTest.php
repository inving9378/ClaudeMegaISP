<?php

namespace Tests\Feature\Inventario;

use App\Modules\Addons\Inventario\Services\CostoMaterialInstalacionService;
use App\Modules\Addons\Inventario\Services\CostoUnitarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2494 — costo de material por instalación. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class CostoMaterialInstalacionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_separa_plantilla_y_excedente_y_marca_sin_costo(): void
    {
        $tarea = 987001;
        DB::statement('SET FOREIGN_KEY_CHECKS=0'); // la orden es inventada; solo se prueba el cálculo
        $ahora = now();
        $base = ['tarea_id' => $tarea, 'created_at' => $ahora, 'updated_at' => $ahora, 'checked_at' => '2026-03-10 10:00:00'];
        DB::table('talento_work_order_checklist_items')->insert([
            $base + ['label' => 'Conector', 'cantidad' => 2, 'unidad' => 'pieza', 'inventory_item_id' => 987101, 'cantidad_usada' => 3, 'consumo_sugerido' => 2, 'sort_order' => 1],
            $base + ['label' => 'Sin precio', 'cantidad' => 1, 'unidad' => 'pieza', 'inventory_item_id' => 987102, 'cantidad_usada' => 1, 'consumo_sugerido' => 1, 'sort_order' => 2],
        ]);
        $c = new CostoUnitarioService();
        $c->registrar(987101, 10, 'pieza', '2026-01-01', null, null);
        $c->registrar(987101, 99, 'pieza', '2026-06-01', null, null); // posterior a la fecha: no cuenta

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $r = (new CostoMaterialInstalacionService($c))->deOrden($tarea);
        $this->assertSame(20.0, $r['costo_plantilla']);
        $this->assertSame(10.0, $r['costo_excedente']);
        $this->assertSame(30.0, $r['costo_total']);
        $this->assertSame(1, $r['sin_costo']);
        $this->assertNull($r['lineas'][1]['costo_unitario']);
    }
}
