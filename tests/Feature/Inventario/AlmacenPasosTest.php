<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\StoreZone;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\AlmacenPasosService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/** #2536 — Nuevo almacén en tres pasos, edición y vista por zonas, detrás de inventario.almacen_pasos_habilitado. Datos genéricos. */
class AlmacenPasosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // La caché de permisos es por checkout (CACHE_DRIVER=file) y puede traer ids de otra base.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(array $permisos = []): User
    {
        $u = new User();
        $l = 'alm_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function permisosAlmacen(): array
    {
        return ['inventory_store_view_inventory_store', 'inventory_store_add_inventory_store', 'inventory_store_edit_inventory_store'];
    }

    public function test_clave_apagada_da_404_y_el_tablero_queda_igual(): void
    {
        config(['inventario.almacen_pasos_habilitado' => false, 'inventario.tablero_habilitado' => true]);
        $u = $this->usuario(array_merge($this->permisosAlmacen(), ['inventory_view_inventory']));
        $this->actingAs($u);
        $a = InventoryStore::create(['name' => 'Almacén apagado', 'description' => 'x', 'user_id' => $u->id]);

        $this->get('/inventory/almacenes/nuevo')->assertNotFound();
        $this->postJson('/inventory/almacenes/nuevo', ['name' => 'X', 'user_id' => $u->id])->assertNotFound();
        $this->get("/inventory/almacenes/{$a->id}/zonas")->assertNotFound();
        $this->getJson("/inventory/almacenes/{$a->id}/zonas/datos")->assertNotFound();
        $this->getJson('/inventory/almacenes/personas')->assertNotFound();

        $html = $this->get('/inventory/tablero')->assertOk()->getContent();
        $this->assertStringContainsString(url('/inventory/inventory_store') . '"', $html);
        $this->assertStringNotContainsString('/inventory/almacenes/nuevo', $html);
    }

    public function test_alta_en_tres_pasos_con_miembros_y_zonas(): void
    {
        config(['inventario.almacen_pasos_habilitado' => true, 'inventario.tablero_habilitado' => true]);
        $u = $this->usuario(array_merge($this->permisosAlmacen(), ['inventory_view_inventory']));
        $resp = $this->usuario();
        $op = $this->usuario();
        $vis = $this->usuario();
        $this->actingAs($u);

        $this->assertStringContainsString('/inventory/almacenes/nuevo', $this->get('/inventory/tablero')->getContent());
        $this->get('/inventory/almacenes/nuevo')->assertOk()->assertSee('Responsable y acceso');

        $r = $this->postJson('/inventory/almacenes/nuevo', [
            'name' => 'Almacén de prueba', 'codigo' => 'AP-01', 'tipo' => 'sucursal', 'telefono' => '5550000000',
            'direccion' => 'Calle genérica 1', 'description' => 'Alta de prueba', 'user_id' => $resp->id,
            'miembros' => [['user_id' => $op->id, 'level' => 'operador'], ['user_id' => $vis->id, 'level' => 'visor'],
                ['user_id' => $resp->id, 'level' => 'visor']], // el responsable queda fijo aunque venga en la tabla
            'zonas' => ['Zona 1', 'Zona 2', 'zona 2', 'Zona 3', ' '],
        ])->assertOk()->assertJson(['success' => true]);

        $a = InventoryStore::findOrFail($r->json('id'));
        $this->assertSame(['AP-01', 'sucursal', '5550000000', 'Calle genérica 1', (int) $resp->id],
            [$a->codigo, $a->tipo, $a->telefono, $a->direccion, (int) $a->user_id]);

        $niveles = InventoryStoreMember::where('inventory_store_id', $a->id)->pluck('level', 'user_id')->all();
        $this->assertSame(['responsable', 'operador', 'visor'], [$niveles[$resp->id], $niveles[$op->id], $niveles[$vis->id]]);
        $this->assertCount(3, $niveles);

        $this->assertSame(['Zona 1', 'Zona 2', 'Zona 3'], StoreZone::where('store_id', $a->id)->orderBy('id')->pluck('name')->all());
    }

    public function test_validacion_exige_nombre_y_responsable(): void
    {
        config(['inventario.almacen_pasos_habilitado' => true]);
        $this->actingAs($this->usuario($this->permisosAlmacen()));

        $this->postJson('/inventory/almacenes/nuevo', ['name' => '', 'miembros' => [['user_id' => 1, 'level' => 'jefe']]])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'user_id', 'miembros.0.level']);
    }

    public function test_editar_conserva_datos_y_zonas_existentes(): void
    {
        config(['inventario.almacen_pasos_habilitado' => true]);
        $admin = $this->usuario($this->permisosAlmacen());
        $svc = app(AlmacenPasosService::class);
        $op = $this->usuario();
        $a = $svc->guardar(['name' => 'Almacén editable', 'codigo' => 'AE', 'user_id' => $admin->id,
            'miembros' => [['user_id' => $op->id, 'level' => 'operador']], 'zonas' => ['Zona 1']]);
        $zonaId = StoreZone::where('store_id', $a->id)->value('id');
        $this->actingAs($admin);

        $d = $this->getJson("/inventory/almacenes/{$a->id}/datos")->assertOk()->json();
        $this->assertSame('AE', $d['codigo']);
        $this->assertSame([['user_id' => (int) $op->id, 'nombre' => $op->name, 'level' => 'operador']], $d['miembros']);

        // Mismo formulario: cambia el nivel del operador, agrega una zona; la zona existente no se manda y se conserva.
        $this->postJson("/inventory/almacenes/{$a->id}/editar", ['name' => 'Almacén editado', 'codigo' => 'AE', 'user_id' => $admin->id,
            'miembros' => [['user_id' => $op->id, 'level' => 'visor']], 'zonas' => ['Zona 2']])->assertOk();

        $a->refresh();
        $this->assertSame('Almacén editado', $a->name);
        $this->assertSame('visor', $a->nivelDe($op));
        $this->assertTrue(StoreZone::whereKey($zonaId)->exists());
        $this->assertSame(['Zona 1', 'Zona 2'], StoreZone::where('store_id', $a->id)->orderBy('id')->pluck('name')->all());
    }

    public function test_editar_solo_lo_hace_un_responsable(): void
    {
        config(['inventario.almacen_pasos_habilitado' => true]);
        $resp = $this->usuario();
        $op = $this->usuario($this->permisosAlmacen());
        $a = app(AlmacenPasosService::class)->guardar(['name' => 'Ajeno', 'user_id' => $resp->id,
            'miembros' => [['user_id' => $op->id, 'level' => 'operador']]]);
        $this->actingAs($op);

        $this->postJson("/inventory/almacenes/{$a->id}/editar", ['name' => 'Cambio', 'user_id' => $op->id])->assertForbidden();
        $this->assertSame('Ajeno', $a->fresh()->name);
    }

    public function test_vista_por_zonas_con_totales_y_paginada_sin_consultas_por_fila(): void
    {
        config(['inventario.almacen_pasos_habilitado' => true]);
        $u = $this->usuario($this->permisosAlmacen());
        $this->actingAs($u);
        $a = app(AlmacenPasosService::class)->guardar(['name' => 'Almacén zonas', 'user_id' => $u->id,
            'zonas' => array_map(fn ($i) => 'Zona ' . str_pad($i, 2, '0', STR_PAD_LEFT), range(1, 12))]);
        $zonas = StoreZone::where('store_id', $a->id)->orderBy('name')->pluck('id', 'name');
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo zonas'], ['type' => 'material', 'description' => 'x']);
        $cable = InventoryItem::create(['name' => 'Artículo A', 'inventory_item_type_id' => $t->id, 'unidad' => 'metro']);
        $conector = InventoryItem::create(['name' => 'Artículo B', 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
        $fila = fn ($item, $zona, $q) => ['inventory_item_id' => $item->id, 'store_zone_id' => $zona, 'inventory_store_id' => $a->id,
            'quantity' => $q, 'created_at' => now(), 'updated_at' => now()];
        DB::table('inventory_item_store_zones')->insert([
            $fila($cable, $zonas['Zona 01'], 100), $fila($cable, $zonas['Zona 01'], 50), $fila($conector, $zonas['Zona 01'], 7),
            $fila($conector, $zonas['Zona 02'], 3), $fila($conector, $zonas['Zona 03'], 0),
        ]);

        // Número fijo de consultas en el servicio: conteo + zonas, totales y artículos (sin una por zona ni por artículo).
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AlmacenPasosService::class)->vistaZonas($a);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        $d = $this->getJson("/inventory/almacenes/{$a->id}/zonas/datos")->assertOk()->json();

        $this->assertSame([1, 2, 12], [$d['pagina'], $d['paginas'], $d['total']]);
        $this->assertCount(10, $d['zonas']);
        $z1 = $d['zonas'][0];
        $this->assertSame(['Zona 01', 2, 157], [$z1['nombre'], $z1['articulos'], (int) $z1['unidades']]);
        $this->assertSame([['Artículo A', 150], ['Artículo B', 7]], array_map(fn ($i) => [$i['nombre'], (int) $i['cantidad']], $z1['items']));
        $this->assertSame([1, 3], [$d['zonas'][1]['articulos'], (int) $d['zonas'][1]['unidades']]);
        $this->assertSame([0, []], [$d['zonas'][2]['articulos'], $d['zonas'][2]['items']]);
        $this->assertLessThanOrEqual(4, $consultas, 'La vista por zonas no debe consultar por fila');

        $d2 = $this->getJson("/inventory/almacenes/{$a->id}/zonas/datos?page=2")->assertOk()->json();
        $this->assertSame(['Zona 11', 'Zona 12'], array_column($d2['zonas'], 'nombre'));

        $this->get("/inventory/almacenes/{$a->id}/zonas")->assertOk()->assertSee('Vista por zonas');
    }
}
