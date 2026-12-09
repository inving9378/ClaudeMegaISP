<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\ReporteSemanalAlmacenService as Svc;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReporteSemanalAlmacenTest extends TestCase
{
    private function u(string $n): User
    {
        $l = $n . '_' . Str::lower(Str::random(6));
        $u = new User();
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function mov(User $por, $de, $a, InventoryItem $it, float $q): void
    {
        $this->actingAs($por);
        InventoryMovement::create(['inventory_item_id' => $it->id, 'quantity' => $q, 'status' => 'accepted',
            'movementable_from_type' => get_class($de), 'movementable_from_id' => $de->id,
            'movementable_to_type' => get_class($a), 'movementable_to_id' => $a->id]);
    }

    public function test_solo_movimientos_de_operadores_del_almacen_y_por_responsable(): void
    {
        $r1 = $this->u('resp1'); $r2 = $this->u('resp2');
        $op1 = $this->u('op1'); $op2 = $this->u('op2'); $tec = $this->u('tec');
        $s1 = InventoryStore::create(['name' => 'A1', 'description' => 'a', 'user_id' => $r1->id]);
        $s2 = InventoryStore::create(['name' => 'A2', 'description' => 'b', 'user_id' => $r2->id]);
        InventoryStoreMember::create(['inventory_store_id' => $s1->id, 'user_id' => $r1->id, 'level' => 'responsable']);
        InventoryStoreMember::create(['inventory_store_id' => $s2->id, 'user_id' => $r2->id, 'level' => 'responsable']);
        InventoryStoreMember::create(['inventory_store_id' => $s1->id, 'user_id' => $op1->id, 'level' => 'operador']);
        InventoryStoreMember::create(['inventory_store_id' => $s2->id, 'user_id' => $op2->id, 'level' => 'operador']);
        $this->actingAs($r1);
        $tipo = (int) (\DB::table('inventory_item_types')->value('id') ?: \DB::table('inventory_item_types')->insertGetId(['name' => 'tipo rs', 'created_by' => $r1->id, 'created_at' => now(), 'updated_at' => now()]));
        $it = InventoryItem::create(['name' => 'Articulo rs', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);

        $this->mov($op1, $s1, $tec, $it, 5);   // entrega en A1 por operador de A1
        $this->mov($op1, $tec, $s1, $it, 2);   // devolución
        $this->mov($op2, $s2, $tec, $it, 7);   // entrega en A2 por operador de A2
        $this->mov($op2, $s1, $tec, $it, 9);   // op2 NO es operador de A1: no cuenta
        $this->mov($r1, $s1, $tec, $it, 4);    // el responsable no es operador: no cuenta

        $svc = new Svc();
        [$d, $h] = [now()->subDay()->toDateString(), now()->addDay()->toDateString()];
        $rep1 = $svc->reporteAlmacen($s1, $d, $h);
        $this->assertCount(2, $rep1['filas']);
        $this->assertSame(5.0, $rep1['totales'][0]['entregado']);
        $this->assertSame(2.0, $rep1['totales'][0]['devuelto']);
        $this->assertCount(1, $svc->reporteAlmacen($s2, $d, $h)['filas']);

        $por = $svc->porResponsable($d, $h);
        $this->assertCount(1, $por[$r1->id]['reportes']);
        $this->assertSame('A1', $por[$r1->id]['reportes'][0]['almacen']);
        $this->assertSame('A2', $por[$r2->id]['reportes'][0]['almacen']);
        $this->assertCount(1, $svc->almacenesDe($r1));
    }

    public function test_ajustes_apagado_por_defecto_y_toca(): void
    {
        $svc = new Svc();
        \DB::table('settings')->where('key', Svc::CLAVE)->delete();
        $this->assertFalse($svc->ajustes()['activo']);
        $svc->guardarAjustes(['activo' => true, 'dia' => 1, 'hora' => '08:00']);
        $this->assertTrue($svc->toca(\Carbon\Carbon::parse('2026-12-07 08:00'))); // lunes
        $this->assertFalse($svc->toca(\Carbon\Carbon::parse('2026-12-08 08:00')));
        $svc->guardarAjustes(['activo' => false]);
        $this->assertFalse($svc->toca(\Carbon\Carbon::parse('2026-12-07 08:00')));
        \DB::table('settings')->where('key', Svc::CLAVE)->delete();
    }
}
