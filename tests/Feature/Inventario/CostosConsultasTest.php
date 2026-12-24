<?php

namespace Tests\Feature\Inventario;

use App\Modules\Addons\Inventario\Services\CostoMaterialInstalacionService;
use App\Modules\Addons\Inventario\Services\CostoUnitarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #2934 (seguimiento de #2931, patrón de #2528): el costo de material de una orden (ruta inventory/costos/instalacion/{tarea})
 * no debe hacer consultas por renglón. Se mide con 1 y con 30 renglones y el número de consultas debe ser el mismo.
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test); es lenta (~12 min, #2911).
 */
class CostosConsultasTest extends TestCase
{
    use DatabaseTransactions, SiembraModulosInventario;

    private function sembrarOrden(int $tarea, int $renglones): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0'); // la orden y los artículos son inventados; solo se mide el cálculo
        $ahora = now();
        $costos = new CostoUnitarioService();
        $filas = [];
        for ($i = 1; $i <= $renglones; $i++) {
            $articulo = $tarea * 100 + $i;
            $filas[] = [
                'tarea_id' => $tarea, 'label' => "Material $i", 'cantidad' => 2, 'unidad' => 'pieza',
                'inventory_item_id' => $articulo, 'cantidad_usada' => 3, 'consumo_sugerido' => 2, 'sort_order' => $i,
                'checked_at' => '2026-03-10 10:00:00', 'created_at' => $ahora, 'updated_at' => $ahora,
            ];
            $costos->registrar($articulo, 10, 'pieza', '2026-01-01', null, null);
        }
        DB::table('talento_work_order_checklist_items')->insert($filas);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function medir(int $tarea): array
    {
        $servicio = new CostoMaterialInstalacionService(new CostoUnitarioService());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $servicio->deOrden($tarea);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $consultas];
    }

    public function test_costo_de_instalacion_no_hace_consultas_por_renglon(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->sembrarOrden(987201, 1);
        $this->sembrarOrden(987202, 30);

        [$una, $qUna] = $this->medir(987201);
        [$treinta, $qTreinta] = $this->medir(987202);

        $this->assertCount(1, $una['lineas']);
        $this->assertCount(30, $treinta['lineas']);
        // Mismo resultado por renglón: 2 de plantilla × 10 y 1 de excedente × 10.
        $this->assertSame(20.0, $una['costo_plantilla']);
        $this->assertSame(600.0, $treinta['costo_plantilla']);
        $this->assertSame(300.0, $treinta['costo_excedente']);
        $this->assertSame(0, $treinta['sin_costo']);

        $this->assertSame($qUna, $qTreinta, "Con 30 renglones hizo $qTreinta consultas y con 1 hizo $qUna: no deben crecer con los renglones");
    }
}
