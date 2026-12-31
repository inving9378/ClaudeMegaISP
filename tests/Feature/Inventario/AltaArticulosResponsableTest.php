<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use Tests\TestCase;

/** #3372 — el alta de artículos es del responsable de al menos un almacén. */
class AltaArticulosResponsableTest extends TestCase
{
    private function usuario(string $n): User
    {
        $u = new User();
        $l = $n . '_' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    public function test_quien_puede_dar_de_alta_articulos(): void
    {
        config(['inventario.candado_por_nivel' => true, 'inventario.candado_sin_nivel_conserva_acceso' => true]);
        $dueno = $this->usuario('dueno');
        $s = InventoryStore::create(['name' => 'alta', 'description' => 'alta', 'user_id' => $dueno->id]);
        $u = [];
        foreach (['visor', 'operador', 'responsable'] as $n) {
            $u[$n] = $this->usuario($n);
            InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $u[$n]->id, 'level' => $n]);
        }
        $sinNivel = $this->usuario('sin_nivel');

        $this->assertTrue(InventoryStore::puedeDarDeAltaArticulos($dueno));
        $this->assertTrue(InventoryStore::puedeDarDeAltaArticulos($u['responsable']));
        $this->assertFalse(InventoryStore::puedeDarDeAltaArticulos($u['operador']));
        $this->assertFalse(InventoryStore::puedeDarDeAltaArticulos($u['visor']));
        $this->assertTrue(InventoryStore::puedeDarDeAltaArticulos($sinNivel), 'salvaguarda V1.126');

        config(['inventario.candado_sin_nivel_conserva_acceso' => false]);
        $this->assertFalse(InventoryStore::puedeDarDeAltaArticulos($sinNivel), 'candado estricto');

        config(['inventario.candado_por_nivel' => false]);
        $this->assertTrue(InventoryStore::puedeDarDeAltaArticulos($u['visor']), 'sin candado, como antes');
    }

    public function test_el_servidor_rechaza_el_alta_a_un_operador(): void
    {
        config(['inventario.candado_por_nivel' => true, 'inventario.ficha_articulo_completa' => true]);
        $dueno = $this->usuario('dueno_srv');
        $s = InventoryStore::create(['name' => 'alta_srv', 'description' => 'alta', 'user_id' => $dueno->id]);
        $op = $this->usuario('op_srv');
        InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $op->id, 'level' => 'operador']);
        // Con el permiso de la pantalla, para que el 403 sea del nivel y no del permiso.
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_item_add_inventory_item', 'guard_name' => 'web']);
        $op->givePermissionTo('inventory_item_add_inventory_item');
        \App\Models\Module::firstOrCreate(['name' => 'InventoryItem'], ['description' => 'InventoryItem']);

        $this->actingAs($op);
        $mensaje = 'Solo el responsable de un almacén puede dar de alta artículos.';
        $this->postJson('/inventory/articulo/guardar', [])->assertStatus(403)->assertJsonPath('message', $mensaje);
    }
}
