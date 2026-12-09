<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccesoAlmacenTest extends TestCase
{
    private function usuario(string $n): User
    {
        $u = new User();
        $l = $n . '_' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)); // único: otras pruebas crean los mismos nombres
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function almacen(string $n, ?User $resp = null): InventoryStore
    {
        $s = InventoryStore::create(['name' => $n, 'description' => $n, 'user_id' => $resp?->id]);
        if ($resp) {
            InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $resp->id, 'level' => 'responsable']);
        }

        return $s;
    }

    public function test_reglas_de_acceso_por_almacen(): void
    {
        // La regla por miembros, la que queda cuando Irving apague la clave (por defecto sigue la de antes).
        config(['inventario.ver_todos_con_permiso_de_pantalla' => false]);
        $r1 = $this->usuario('resp1');
        $r2 = $this->usuario('resp2');
        $uno = $this->almacen('uno', $r1);
        $dos = $this->almacen('dos', $r2);
        $op1 = $this->usuario('op1');
        $op2 = $this->usuario('op2');
        InventoryStoreMember::create(['inventory_store_id' => $uno->id, 'user_id' => $op1->id, 'level' => 'operador']);
        InventoryStoreMember::create(['inventory_store_id' => $uno->id, 'user_id' => $op2->id, 'level' => 'operador']);
        $adm = $this->usuario('adm');
        Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']);
        $adm->assignRole('Administrador');
        $adm->revokePermissionTo('inventory_store_view_all');
        InventoryStoreMember::create(['inventory_store_id' => $dos->id, 'user_id' => $adm->id, 'level' => 'visor']);

        $this->assertTrue($uno->puedeEntrar($op1));
        $this->assertTrue($uno->puedeEntrar($op2));
        $this->assertFalse($dos->puedeEntrar($op1));
        $this->assertTrue($uno->puedeEntrar($r1));
        $this->assertTrue($dos->puedeEntrar($r2));
        $this->assertFalse($uno->puedeEntrar($r2));
        // Administrador visor solo en el dos: ya no entra por defecto al uno.
        $this->assertTrue($dos->puedeEntrar($adm));
        $this->assertFalse($uno->puedeEntrar($adm));
        $this->assertEquals([$dos->id], InventoryStore::accesiblesPara($adm)->pluck('id')->all());
        $this->assertEquals([$uno->id], InventoryStore::accesiblesPara($op1)->pluck('id')->all());

        // Con el permiso general ve todos.
        $adm->givePermissionTo('inventory_store_view_all');
        $this->assertTrue($uno->fresh()->puedeEntrar($adm->fresh()));
    }

    public function test_por_defecto_quien_entra_a_almacenes_los_sigue_viendo_todos(): void
    {
        $uno = $this->almacen('uno', $this->usuario('resp_d1'));
        $dos = $this->almacen('dos', $this->usuario('resp_d2'));
        $mostrador = $this->usuario('mostrador_d');
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_store_view_inventory_store', 'guard_name' => 'web']);
        $mostrador->givePermissionTo('inventory_store_view_inventory_store');

        config(['inventario.ver_todos_con_permiso_de_pantalla' => true]); // la regla de antes, fijada: el .env del 80 no debe decidir la prueba
        $this->assertTrue(InventoryStore::puedeVerTodos($mostrador->fresh()));
        $this->assertTrue($uno->puedeEntrar($mostrador->fresh()) && $dos->puedeEntrar($mostrador->fresh()));

        config(['inventario.ver_todos_con_permiso_de_pantalla' => false]);
        $this->assertFalse(InventoryStore::puedeVerTodos($mostrador->fresh()), 'apagada: solo miembros o el permiso general');
        $this->assertFalse($uno->puedeEntrar($mostrador->fresh()));
    }

    public function test_migracion_corre_y_revierte_sin_perder_responsables(): void
    {
        $r = $this->usuario('resp');
        $s = InventoryStore::create(['name' => 'a', 'description' => 'a', 'user_id' => $r->id]);
        DB::table('inventory_store_members')->truncate();

        $m = include database_path('migrations/2026_12_04_210000_create_inventory_store_members_table.php');
        $m->up();
        $this->assertEquals('responsable', DB::table('inventory_store_members')->where('inventory_store_id', $s->id)->where('user_id', $r->id)->value('level'));

        $m->down();
        $this->assertFalse(Schema::hasTable('inventory_store_members'));
        $this->assertEquals($r->id, DB::table('inventory_stores')->where('id', $s->id)->value('user_id'));
        $m->up();
        $this->assertTrue(Schema::hasTable('inventory_store_members'));
    }

    public function test_administran_personas_con_acceso_el_responsable_y_los_admin(): void
    {
        $resp = $this->usuario('resp_adm');
        $s = InventoryStore::create(['name' => 'adm', 'description' => 'adm', 'user_id' => $resp->id]);
        $dev = $this->usuario('dev_adm');
        Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $dev->assignRole('super-administrator');
        $op = $this->usuario('op_adm');
        InventoryStoreMember::create(['inventory_store_id' => $s->id, 'user_id' => $op->id, 'level' => 'operador']);
        $ajeno = $this->usuario('ajeno_adm');

        $this->assertTrue($s->puedeAdministrarMiembros($resp), 'el responsable administra');
        $this->assertTrue($s->puedeAdministrarMiembros($dev), 'super-administrator administra aunque no sea miembro');
        $this->assertFalse($s->puedeAdministrarMiembros($op), 'el operador no administra');
        $this->assertFalse($s->puedeAdministrarMiembros($ajeno), 'quien solo ve no administra');
    }
}
