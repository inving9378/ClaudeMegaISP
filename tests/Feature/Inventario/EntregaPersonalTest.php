<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** #2606 — Entregas: el «Técnico» solo puede ser personal activo. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class EntregaPersonalTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventario.entregas_habilitado' => true, 'inventario.candado_por_nivel' => false]);
        $this->withoutMiddleware(CheckRoutePermission::class);
    }

    private function u(string $n, ?string $rol = null, string $estado = 'activo'): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x', 'estado' => $estado])->save();
        if ($rol) {
            $u->assignRole(Role::findOrCreate($rol, 'web'));
        }

        return $u;
    }

    /** Operador con permiso de crear, un almacén y un artículo con existencia. */
    private function escenario(): array
    {
        $op = $this->u('Operador', 'ROL_PERSONAL_PRUEBA');
        $op->givePermissionTo(Permission::findOrCreate('inventory_movement_add_inventory_movement', 'web'));
        $this->actingAs($op);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo entrega', 'created_by' => $op->id, 'created_at' => now(), 'updated_at' => now()]));
        $item = InventoryItem::create(['name' => 'Art prueba personal', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        $store = InventoryStore::create(['name' => 'Alm prueba personal', 'description' => 'x']);
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $store->id, 'modelable_type' => InventoryStore::class, 'current_stock' => 10]);

        return [$store, $item];
    }

    private function entregar(InventoryStore $s, InventoryItem $i, int $tecnico)
    {
        return $this->postJson('/inventory/entregas', ['tipo' => 'ENT', 'almacen_id' => $s->id, 'tecnico_id' => $tecnico,
            'lineas' => [['inventory_item_id' => $i->id, 'cantidad' => 1]]]);
    }

    public function test_personal_activo_pasa(): void
    {
        [$s, $i] = $this->escenario();
        $tec = $this->u('Tecnico', 'ROL_PERSONAL_PRUEBA');
        $this->entregar($s, $i, $tec->id)->assertOk()->assertJsonPath('entrega.estado', 'pendiente');
    }

    public function test_cuenta_de_cliente_se_rechaza(): void
    {
        [$s, $i] = $this->escenario();
        $cli = $this->u('Cliente', 'client');
        $sinRol = $this->u('Prospecto');
        $this->entregar($s, $i, $cli->id)->assertStatus(422)->assertJsonValidationErrors('tecnico_id');
        $this->entregar($s, $i, $sinRol->id)->assertStatus(422)->assertJsonValidationErrors('tecnico_id');
        $this->assertSame(0, DB::table('inventario_entregas')->whereIn('tecnico_user_id', [$cli->id, $sinRol->id])->count());
    }

    public function test_personal_dado_de_baja_se_rechaza(): void
    {
        [$s, $i] = $this->escenario();
        $baja = $this->u('Baja', 'ROL_PERSONAL_PRUEBA', 'inactivo');
        $this->entregar($s, $i, $baja->id)->assertStatus(422)->assertJsonValidationErrors('tecnico_id');
    }

    public function test_selector_solo_trae_personal_y_ficha_de_talento(): void
    {
        $this->escenario();
        $tec = $this->u('Tecnico', 'ROL_PERSONAL_PRUEBA');
        $cli = $this->u('Cliente', 'client');
        $baja = $this->u('Baja', 'ROL_PERSONAL_PRUEBA', 'inactivo');
        $ids = collect($this->getJson('/inventory/entregas/opciones')->assertOk()->json('tecnicos'))->pluck('id');
        $this->assertTrue($ids->contains($tec->id));
        $this->assertFalse($ids->contains($cli->id));
        $this->assertFalse($ids->contains($baja->id));

        if (\Illuminate\Support\Facades\Schema::hasTable('talento_colaboradores')) {
            $colab = $this->u('Colaborador', 'client');
            DB::table('talento_colaboradores')->insert(['user_id' => $colab->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $ids = collect($this->getJson('/inventory/entregas/opciones')->json('tecnicos'))->pluck('id');
            $this->assertTrue($ids->contains($colab->id));
        }
    }
}
