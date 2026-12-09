<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\User;
use App\Modules\Addons\Inventario\Models\InventoryItemCaracteristica;
use App\Modules\Addons\Inventario\Services\CaracteristicasArticuloService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2540 — Características del artículo (clave y valor) en la ficha, detrás de
 * `inventario.caracteristicas_articulo` (y de la ficha de #2518). Mismo patrón que FichaArticuloTest.
 * Cada prueba fija sus claves con config([...]): el .env del 80 lo leen las pruebas de la mezcla.
 */
class CaracteristicasArticuloTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos = []): User
    {
        // Con CACHE_DRIVER=file la caché de permisos es por checkout: se limpia antes de asignar.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = new User();
        $l = 'ca_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function encender(bool $car = true): void
    {
        config([
            'inventario.ficha_articulo_completa' => true,
            'inventario.caracteristicas_articulo' => $car,
            'inventario.candado_por_nivel' => false,
        ]);
    }

    private function articulo(): InventoryItem
    {
        $t = InventoryItemType::create(['name' => 'Tipo car ' . Str::random(5), 'type' => 'tool', 'description' => 'x']);

        return InventoryItem::create(['name' => 'Artículo car', 'inventory_item_type_id' => $t->id, 'middle_limit' => 1, 'high_limit' => 10, 'unidad' => 'pieza']);
    }

    private function editor(): User
    {
        return $this->usuario(['inventory_item_view_inventory_item', 'inventory_item_edit_inventory_item']);
    }

    public function test_clave_apagada_deja_la_ficha_igual(): void
    {
        $this->encender(false);
        $this->actingAs($this->editor());
        $i = $this->articulo();

        $this->assertFalse(CaracteristicasArticuloService::habilitada());
        $this->getJson("/inventory/articulo/{$i->id}/caracteristicas")->assertNotFound();
        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/agregar", ['clave' => 'Color', 'valor' => 'negro'])->assertNotFound();
        $this->assertSame(0, InventoryItemCaracteristica::where('inventory_item_id', $i->id)->count());
        // La ficha sigue abriendo y avisa que la pestaña queda como en E3.
        $this->get("/inventory/articulo/{$i->id}")->assertOk();

        // Sin la ficha tampoco: la clave sola no enciende nada.
        config(['inventario.ficha_articulo_completa' => false, 'inventario.caracteristicas_articulo' => true]);
        $this->assertFalse(CaracteristicasArticuloService::habilitada());
        $this->getJson("/inventory/articulo/{$i->id}/caracteristicas")->assertNotFound();
    }

    public function test_alta_edicion_y_quitar_solo_el_par(): void
    {
        $this->encender();
        $this->actingAs($this->editor());
        $i = $this->articulo();

        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/agregar", ['clave' => ' Color ', 'valor' => 'negro'])
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.clave', 'Color')->assertJsonPath('0.orden', 1);
        $lista = $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/agregar", ['clave' => 'Largo', 'valor' => ''])
            ->assertOk()->assertJsonCount(2)->json();
        $this->assertNull($lista[1]['valor']);
        $this->assertSame(2, $lista[1]['orden']);

        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/agregar", ['clave' => ''])->assertStatus(422);

        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/{$lista[0]['id']}/guardar", ['clave' => 'Color', 'valor' => 'blanco'])
            ->assertOk()->assertJsonPath('0.valor', 'blanco');

        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/{$lista[0]['id']}/quitar")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.clave', 'Largo');
        $this->assertNotNull(InventoryItem::find($i->id), 'quitar una característica no toca el artículo');

        // Una característica de otro artículo no se edita ni se quita por esta URL.
        $otro = $this->articulo();
        $ajena = InventoryItemCaracteristica::create(['inventory_item_id' => $otro->id, 'clave' => 'Peso', 'orden' => 1]);
        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/{$ajena->id}/guardar", ['clave' => 'X'])->assertNotFound();
        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/{$ajena->id}/quitar")->assertNotFound();
        $this->assertSame('Peso', $ajena->fresh()->clave);
    }

    public function test_reordenar_respeta_el_orden_e_ignora_ajenas(): void
    {
        $this->encender();
        $this->actingAs($this->editor());
        $i = $this->articulo();
        foreach (['A', 'B', 'C'] as $k) {
            $l = $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/agregar", ['clave' => $k])->json();
        }
        $ids = array_column($l, 'id');
        $otro = $this->articulo();
        $ajena = InventoryItemCaracteristica::create(['inventory_item_id' => $otro->id, 'clave' => 'Z', 'orden' => 7]);

        $r = $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/ordenar", ['ids' => [$ids[2], $ajena->id, $ids[0], $ids[1]]])
            ->assertOk()->json();
        $this->assertSame(['C', 'A', 'B'], array_column($r, 'clave'));
        $this->assertSame([1, 2, 3], array_column($r, 'orden'));
        $this->assertSame(7, $ajena->fresh()->orden);
    }

    public function test_solo_lectura_ve_pero_no_cambia(): void
    {
        $this->encender();
        $this->actingAs($this->editor()); // created_by de los registros de prueba
        $i = $this->articulo();
        InventoryItemCaracteristica::create(['inventory_item_id' => $i->id, 'clave' => 'Color', 'valor' => 'negro', 'orden' => 1]);

        $this->actingAs($this->usuario(['inventory_item_view_inventory_item']));
        $this->getJson("/inventory/articulo/{$i->id}/caracteristicas")->assertOk()->assertJsonPath('0.valor', 'negro');
        $this->postJson("/inventory/articulo/{$i->id}/caracteristicas/agregar", ['clave' => 'X'])->assertForbidden();

        $this->actingAs($this->usuario());
        $this->getJson("/inventory/articulo/{$i->id}/caracteristicas")->assertForbidden();
    }
}
