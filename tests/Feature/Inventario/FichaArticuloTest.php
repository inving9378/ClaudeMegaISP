<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemMedia;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\FichaArticuloService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #2518 — Ficha de artículo en pantalla completa, detrás de `inventario.ficha_articulo_completa`.
 * Base de catálogo (megaisp_test) con transacción, mismo patrón que CatalogoArticulosTest.
 * Cada prueba fija la clave con config([...]): el .env del 80 lo leen las pruebas de la mezcla.
 */
class FichaArticuloTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos = []): User
    {
        $u = new User();
        $l = 'fa_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function editor(): User
    {
        return $this->usuario([
            'inventory_item_view_inventory_item',
            'inventory_item_add_inventory_item',
            'inventory_item_edit_inventory_item',
            // Existencias respeta el alcance de siempre (conAlcance): sin esto solo vería lo suyo.
            'inventory_store_view_inventory_store',
        ]);
    }

    private function articulo(string $clase = 'tool', float $existencia = 3, $min = 5): array
    {
        $alm = InventoryStore::create(['name' => 'Alm ficha ' . Str::random(4), 'description' => 'x']);
        $t = InventoryItemType::create(['name' => 'Tipo ficha ' . Str::random(5), 'type' => $clase, 'description' => 'x']);
        $i = InventoryItem::create(['name' => 'Pinza ficha', 'inventory_item_type_id' => $t->id, 'middle_limit' => $min, 'high_limit' => 100, 'unidad' => 'pieza']);
        InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $alm->id, 'current_stock' => $existencia]);

        return [$i, $alm, $t];
    }

    public function test_clave_apagada_da_404_y_la_lista_sigue_con_el_modal(): void
    {
        config(['inventario.ficha_articulo_completa' => false, 'inventario.candado_por_nivel' => false]);
        $u = $this->editor();
        $this->actingAs($u);
        [$i] = $this->articulo();

        $this->assertFalse(FichaArticuloService::habilitada());
        $this->get('/inventory/articulo/nuevo')->assertNotFound();
        $this->get("/inventory/articulo/{$i->id}")->assertNotFound();
        $this->getJson("/inventory/articulo/{$i->id}/general")->assertNotFound();
        $this->postJson('/inventory/articulo/guardar', ['name' => 'x'])->assertNotFound();

        // La vista vieja de Artículos le pasa ficha=false al listado: «Agregar»/«Editar» siguen abriendo el modal.
        $blade = file_get_contents(resource_path('views/meganet/module/inventory/inventory_item_stock/listar.blade.php'));
        $this->assertStringContainsString("config('inventario.ficha_articulo_completa') ? 'true' : 'false'", $blade);
    }

    public function test_pestanas_cargan_por_separado_y_respetan_type(): void
    {
        config(['inventario.ficha_articulo_completa' => true, 'inventario.candado_por_nivel' => false]);
        $u = $this->editor();
        $this->actingAs($u);
        [$i, $alm, $t] = $this->articulo('tool', 3, 5);
        $persona = $this->usuario();
        (new InventoryItemStock())->forceFill(['inventory_item_id' => $i->id, 'modelable_type' => User::class, 'modelable_id' => $persona->id, 'current_stock' => 1, 'condition' => 'used'])->save(); // condition no es fillable

        $this->get("/inventory/articulo/{$i->id}")->assertOk()->assertSee('ficha-articulo', false);
        $this->get('/inventory/articulo/nuevo')->assertOk();

        $g = $this->getJson("/inventory/articulo/{$i->id}/general")->assertOk()->json();
        $this->assertSame('herramienta', $g['maneja']);
        $this->assertSame('ART-' . $i->id, $g['codigo']);
        $this->assertSame([], $g['fotos']);

        $op = $this->getJson('/inventory/articulo/opciones')->assertOk()->json();
        $this->assertTrue($op['puede_editar']);
        $this->assertSame('herramienta', collect($op['tipos'])->firstWhere('id', $t->id)['maneja']);

        // Solo LEE type: no corrige la categoría del tipo.
        $this->assertSame('tool', $t->fresh()->type);

        $ex = $this->getJson("/inventory/articulo/{$i->id}/existencias")->assertOk()->json();
        $this->assertSame(4.0, (float) $ex['total']);
        $lugares = collect($ex['filas'])->keyBy('clase');
        $this->assertTrue($lugares['almacen']['bajo_minimo']);
        $this->assertSame('Nuevo', $lugares['almacen']['estado']);
        $this->assertSame('Usado', $lugares['persona']['estado']);
        $this->assertStringStartsWith('A cargo de ', $lugares['persona']['lugar']);

        $this->getJson("/inventory/articulo/{$i->id}/ingresos")->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/inventory/articulo/{$i->id}/proveedores")->assertOk()->assertJsonStructure(['precios', 'compras']);
        $this->getJson('/inventory/articulo/999999999/general')->assertNotFound();
    }

    public function test_alta_edicion_e_ingreso_con_el_servicio_de_siempre(): void
    {
        config(['inventario.ficha_articulo_completa' => true, 'inventario.candado_por_nivel' => false]);
        $u = $this->editor();
        $this->actingAs($u);
        [$i, $alm, $t] = $this->articulo('material', 0, 2);

        $this->postJson('/inventory/articulo/guardar', ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name', 'inventory_item_type_id']);

        $id = $this->postJson('/inventory/articulo/guardar', [
            'name' => 'Conector ficha', 'inventory_item_type_id' => $t->id, 'unidad' => 'metro', 'middle_limit' => 4, 'description' => 'SC/APC',
        ])->assertOk()->json('id');
        $nuevo = InventoryItem::find($id);
        $this->assertSame('metro', $nuevo->unidad);
        $this->assertSame(0, InventoryItemStock::where('inventory_item_id', $id)->count());

        $this->postJson("/inventory/articulo/{$id}/guardar", [
            'name' => 'Conector ficha 2', 'inventory_item_type_id' => $t->id, 'middle_limit' => 6, 'serial_number_enable' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['serial_number']);
        $this->postJson("/inventory/articulo/{$id}/guardar", [
            'name' => 'Conector ficha 2', 'inventory_item_type_id' => $t->id, 'middle_limit' => 6,
        ])->assertOk();
        $this->assertSame('Conector ficha 2', $nuevo->fresh()->name);

        $this->postJson('/inventory/articulo/ingreso', [
            'inventory_store_id' => $alm->id, 'fecha' => '2026-12-06', 'nota' => 'Factura 123',
            'renglones' => [['inventory_item_id' => $id, 'quantity' => 7], ['inventory_item_id' => $i->id, 'quantity' => 2]],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(7.0, (float) InventoryItemStock::where('inventory_item_id', $id)->where('modelable_type', InventoryStore::class)->where('modelable_id', $alm->id)->sum('current_stock'));
        $ing = $this->getJson("/inventory/articulo/{$id}/ingresos")->assertOk()->json();
        $this->assertSame(1, $ing['total']);
        $this->assertSame(7.0, (float) $ing['data'][0]['cantidad']);
    }

    public function test_fotos_ordenar_solo_las_del_articulo_y_quitar_no_existe(): void
    {
        config(['inventario.ficha_articulo_completa' => true, 'inventario.candado_por_nivel' => false]);
        Storage::fake();
        $this->actingAs($this->editor());
        [$i] = $this->articulo();
        [$otro] = $this->articulo();
        Storage::put('public/uploads/ficha-2518/a.jpg', 'x');
        $a = InventoryItemMedia::create(['inventory_item_id' => $i->id, 'url' => '/storage/uploads/ficha-2518/a.jpg', 'name' => 'a', 'type' => 'jpg', 'size' => 1, 'order' => 1]);
        $b = InventoryItemMedia::create(['inventory_item_id' => $i->id, 'url' => 'x/b.jpg', 'name' => 'b', 'type' => 'jpg', 'size' => 1, 'order' => 2]);
        $ajena = InventoryItemMedia::create(['inventory_item_id' => $otro->id, 'url' => 'x/c.jpg', 'name' => 'c', 'type' => 'jpg', 'size' => 1, 'order' => 1]);

        $r = $this->postJson("/inventory/articulo/{$i->id}/fotos/ordenar", ['ids' => [$b->id, $a->id, $ajena->id]])->assertOk()->json();
        $this->assertSame([$b->id, $a->id], array_column($r, 'id'));
        $this->assertSame(1, (int) $ajena->fresh()->order);

        // Regla de Irving: en Inventario se conservan todas las fotos. La ficha nueva no tiene «Quitar»
        // (inventory_item_media no tiene borrado suave): la URL no existe y ni el archivo ni la fila se tocan.
        $this->postJson("/inventory/articulo/{$i->id}/fotos/{$a->id}/quitar")->assertNotFound();
        $this->assertNotNull(InventoryItemMedia::find($a->id));
        Storage::assertExists('public/uploads/ficha-2518/a.jpg');
    }

    public function test_sin_permiso_no_entra_y_solo_lectura_no_guarda(): void
    {
        config(['inventario.ficha_articulo_completa' => true, 'inventario.candado_por_nivel' => false]);
        $this->actingAs($this->editor()); // created_by de los registros de prueba
        [$i, , $t] = $this->articulo();

        // Sin inventory_item_view_inventory_item: check_route_permission niega por URL (403 en JSON).
        $this->actingAs($this->usuario());
        $this->getJson("/inventory/articulo/{$i->id}")->assertForbidden();
        $this->getJson("/inventory/articulo/{$i->id}/general")->assertForbidden();
        $this->postJson("/inventory/articulo/{$i->id}/fotos/subir")->assertForbidden();

        $this->actingAs($this->usuario(['inventory_item_view_inventory_item']));
        $this->getJson("/inventory/articulo/{$i->id}/general")->assertOk();
        $this->assertFalse($this->getJson('/inventory/articulo/opciones')->json('puede_editar'));
        $this->postJson("/inventory/articulo/{$i->id}/guardar", ['name' => 'x', 'inventory_item_type_id' => $t->id, 'middle_limit' => 1])->assertForbidden();
        // Subir fotos es de edición: con solo ver, la URL lo niega aunque /fotos (ver) sí abra.
        $this->postJson("/inventory/articulo/{$i->id}/fotos/subir")->assertForbidden();
    }

    public function test_cada_pestana_hace_pocas_consultas(): void
    {
        config(['inventario.ficha_articulo_completa' => true, 'inventario.candado_por_nivel' => false]);
        $this->actingAs($this->editor());
        [$i] = $this->articulo();

        foreach (['general', 'fotos', 'existencias', 'ingresos', 'proveedores'] as $p) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/inventory/articulo/{$i->id}/{$p}")->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();
            fwrite(STDERR, "[#2518] pestaña {$p}: {$n} consultas\n");
            $this->assertLessThan(25, $n, "La pestaña {$p} hizo {$n} consultas.");
        }
    }
}
