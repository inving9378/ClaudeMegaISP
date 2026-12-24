<?php

namespace Tests\Feature\Inventario;

use App\Http\HelpersModule\module\inventory\inventoryitemtype\InventoryItemTypeDatatableHelper;
use App\Models\InventoryItemType;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #2898: la tabla de Tipos de artículo no debe hacer consultas por fila (mismo patrón que #2528).
 */
class TiposArticuloConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function correr($filas): array
    {
        $cols = Module::where('name', 'InventoryItemType')->first()->columnsDatatable->pluck('name')->unique()->values();
        $req = Request::create('/x', 'POST', ['data' => ['columns' => $cols->map(fn ($c) => ['data' => $c])->all()], 'draw' => 1, 'modal' => ['modal' => 'm']]);
        $helper = app(InventoryItemTypeDatatableHelper::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $helper->transform(collect(['array' => $filas, 'totalData' => count($filas), 'totalFiltered' => count($filas), 'request' => $req]));
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r['data'], $consultas];
    }

    public function test_tabla_de_tipos_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $l = 'tip_' . Str::lower(Str::random(6));
        $u = new User();
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        $this->actingAs($u);

        $sufijo = Str::lower(Str::random(5));
        $cats = array_merge(array_keys(InventoryItemType::CATEGORIAS), [null]);
        $ids = [];
        for ($i = 0; $i < 30; $i++) {
            $ids[] = InventoryItemType::create([
                'name' => "Tipo $sufijo $i", 'description' => 'x',
                'type' => $i % 2 ? 'tool' : 'material', 'categoria' => $cats[$i % count($cats)],
            ])->id;
        }
        $cargar = fn ($n) => InventoryItemType::whereIn('id', array_slice($ids, 0, $n))->orderBy('id')->get();

        $this->correr($cargar(1)); // calienta cachés
        [, $qUna] = $this->correr($cargar(1));
        [$filas, $qTreinta] = $this->correr($cargar(30));

        $this->assertCount(30, $filas);
        $this->assertSame($qUna, $qTreinta, "Las consultas crecen con las filas ($qUna vs $qTreinta)");
        $this->assertSame('Herramienta', $filas[1]['type']);
        $this->assertSame('—', $filas[4]['categoria'], 'Sin clasificar se pinta como guion');
        $this->assertSame('Herramienta', $filas[0]['categoria']);
    }
}
