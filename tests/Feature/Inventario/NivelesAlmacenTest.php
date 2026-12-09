<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class NivelesAlmacenTest extends TestCase
{
    private function usuario(string $n): User
    {
        $u = new User();
        $l = $n . '_' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)); // único: otras pruebas crean los mismos nombres
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function codigo(callable $f): int
    {
        try {
            $f();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }

        return 200;
    }

    public function test_candado_por_nivel_en_el_servidor(): void
    {
        // Candado estricto: la salvaguarda de la V1.126 apagada (se prueba aparte).
        config(['inventario.candado_por_nivel' => true, 'inventario.candado_sin_nivel_conserva_acceso' => false]);
        $resp = $this->usuario('resp');
        $s = InventoryStore::create(['name' => 'a', 'description' => 'a', 'user_id' => $resp->id]);
        $users = [];
        foreach (['visor', 'operador', 'responsable'] as $n) {
            $users[$n] = $this->usuario($n);
            InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $users[$n]->id, 'level' => $n]);
        }
        $ajeno = $this->usuario('ajeno');
        $t = InventoryStore::class;

        // Entregar/recibir: operador o más.
        $this->assertEquals(403, $this->codigo(fn () => InventoryStore::exigirNivel($users['visor'], $t, $s->id, 'operador')));
        $this->assertEquals(403, $this->codigo(fn () => InventoryStore::exigirNivel($ajeno, $t, $s->id, 'operador')));
        $this->assertEquals(200, $this->codigo(fn () => InventoryStore::exigirNivel($users['operador'], $t, $s->id, 'operador')));
        // Editar, borrar, ajustar: solo responsable.
        $this->assertEquals(403, $this->codigo(fn () => InventoryStore::exigirNivel($users['operador'], $t, $s->id, 'responsable')));
        $this->assertEquals(200, $this->codigo(fn () => InventoryStore::exigirNivel($users['responsable'], $t, $s->id, 'responsable')));
        // Extremos que no son almacén no se tocan.
        $this->assertEquals(200, $this->codigo(fn () => InventoryStore::exigirNivel($ajeno, User::class, $ajeno->id, 'responsable')));
    }

    public function test_operador_no_edita_ni_borra_movimientos_ni_ajusta(): void
    {
        config(['inventario.candado_por_nivel' => true]);
        $resp = $this->usuario('resp');
        $s = InventoryStore::create(['name' => 'a', 'description' => 'a', 'user_id' => $resp->id]);
        $op = $this->usuario('op');
        InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $op->id, 'level' => 'operador']);
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $mov = \App\Models\InventoryMovement::create([
            'inventory_item_id' => 999999, 'quantity' => 1, 'type' => 'entrada', 'description' => 'x', 'status' => 'accepted',
            'movementable_to_id' => $s->id, 'movementable_to_type' => InventoryStore::class,
            'movementable_from_id' => $op->id, 'movementable_from_type' => User::class,
        ]);
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $stock = \App\Models\InventoryItemStock::create([
            'inventory_item_id' => 999999, 'modelable_id' => $s->id, 'modelable_type' => InventoryStore::class, 'current_stock' => 5,
        ]);

        // El operador tiene el permiso de ruta (pasa el middleware): el 403 es del candado por nivel.
        foreach (['inventory_movement_delete_inventory_movement', 'inventory_item_delete_inventory_item', 'inventory_view_inventory'] as $p) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $op->givePermissionTo($p);
        }
        foreach (['InventoryMovement', 'InventoryItemStock'] as $m) {
            \App\Models\Module::firstOrCreate(['name' => $m], ['description' => $m]);
        }
        $this->actingAs($op);
        $this->post('/inventory/inventory_movement/destroy/' . $mov->id)->assertStatus(403);
        $this->post('/inventory/inventory_item_stock/destroy/' . $stock->id)->assertStatus(403);
        $this->post('/inventory/inventory_item_stock/change_stock', ['id_item' => $stock->id, 'type_change_stock' => 'increment', 'quantity_change_stock' => 1])->assertStatus(403);
        $this->assertNotNull(\App\Models\InventoryMovement::find($mov->id));
        $this->assertEquals(5, $stock->fresh()->current_stock);
    }

    public function test_con_la_clave_apagada_todo_funciona_como_antes(): void
    {
        // La fija la prueba: el .env del 80 de dev la trae encendida y las pruebas corren en ese checkout.
        config(['inventario.candado_por_nivel' => false]);
        $resp = $this->usuario('resp_apagado');
        $s = InventoryStore::create(['name' => 'b', 'description' => 'b', 'user_id' => $resp->id]);
        $ajeno = $this->usuario('ajeno_apagado');

        // Sin candado nadie recibe 403 por nivel (solo cuentan los permisos de cada pantalla).
        $this->assertEquals(200, $this->codigo(fn () => InventoryStore::exigirNivel($ajeno, InventoryStore::class, $s->id, 'responsable')));
        // Y la pantalla muestra todos los botones.
        $this->assertSame(['nivel' => 'responsable', 'candado' => false], $s->nivelParaPantalla($ajeno));
        config(['inventario.candado_por_nivel' => true, 'inventario.candado_sin_nivel_conserva_acceso' => false]);
        $this->assertSame(['nivel' => null, 'candado' => true], $s->nivelParaPantalla($ajeno), 'encendido y estricto: el ajeno no tiene nivel');
    }

    public function test_salvaguarda_v1126_sin_nivel_conserva_el_acceso_de_hoy(): void
    {
        // V1.126 (orden de Irving, 9-dic): candado y salvaguarda encendidos, que es como quedan por defecto.
        $this->assertTrue((bool) config('inventario.candado_sin_nivel_conserva_acceso'), 'la salvaguarda viene encendida por defecto');
        config(['inventario.candado_por_nivel' => true, 'inventario.candado_sin_nivel_conserva_acceso' => true]);
        $resp = $this->usuario('resp_salv');
        $s = InventoryStore::create(['name' => 'c', 'description' => 'c', 'user_id' => $resp->id]);
        $sinNivel = $this->usuario('sin_nivel_salv');
        $visor = $this->usuario('visor_salv');
        InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $visor->id, 'level' => 'visor']);
        $t = InventoryStore::class;

        // Sin nivel en este almacén: como antes del candado (solo cuentan los permisos de cada pantalla).
        $this->assertEquals(200, $this->codigo(fn () => InventoryStore::exigirNivel($sinNivel, $t, $s->id, 'responsable')));
        $this->assertSame(['nivel' => 'responsable', 'candado' => false], $s->nivelParaPantalla($sinNivel));
        // Con nivel asignado el candado sí limita, y el responsable de siempre sigue siéndolo.
        $this->assertEquals(403, $this->codigo(fn () => InventoryStore::exigirNivel($visor, $t, $s->id, 'operador')));
        $this->assertSame(['nivel' => 'visor', 'candado' => true], $s->nivelParaPantalla($visor));
        $this->assertEquals(200, $this->codigo(fn () => InventoryStore::exigirNivel($resp, $t, $s->id, 'responsable')));

        // Entregas a colaboradores: sin nivel decide el permiso de movimientos de siempre; con «visor», no opera.
        $svc = app(\App\Modules\Addons\Inventario\Services\EntregaColaboradorService::class);
        $e = (object) ['inventory_store_id' => $s->id];
        $this->assertFalse($svc->puedeOperar($e, $sinNivel), 'sin nivel y sin permiso de movimientos: como antes');
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_movement_add_inventory_movement', 'guard_name' => 'web']);
        $sinNivel->givePermissionTo('inventory_movement_add_inventory_movement');
        $this->assertTrue($svc->puedeOperar($e, $sinNivel->fresh()), 'sin nivel y con el permiso: opera como hoy');
        $this->assertFalse($svc->puedeOperar($e, $visor), 'con nivel visor: el candado manda');

        // Apagada la salvaguarda vuelve el candado estricto.
        config(['inventario.candado_sin_nivel_conserva_acceso' => false]);
        $this->assertEquals(403, $this->codigo(fn () => InventoryStore::exigirNivel($sinNivel, $t, $s->id, 'operador')));
    }
}
