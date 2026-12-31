<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4161: rutas update/destroy de Modelos personalizados. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test).
 */
class ModeloCustomCrudTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! DB::table('modules')->where('name', 'InventoryItemCustomModel')->exists()) {
            DB::table('modules')->insert(['name' => 'InventoryItemCustomModel', 'is_main' => 1, 'group' => 'Administration', 'created_at' => now(), 'updated_at' => now()]);
        }
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function modelo(string $nombre): int
    {
        $creador = $this->admin()->id;
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo ' . Str::random(5), 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('inventory_item_custom_models')->insertGetId(['name' => $nombre, 'inventory_item_type_id' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_update_cambia_el_nombre(): void
    {
        $id = $this->modelo('Modelo sintético A');
        $this->actingAs($this->admin())->postJson("/inventory/inventory_item_custom_model/update/$id", ['name' => 'Modelo renombrado'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame('Modelo renombrado', DB::table('inventory_item_custom_models')->where('id', $id)->value('name'));
    }

    public function test_destroy_borra_logicamente_si_nadie_lo_usa(): void
    {
        $id = $this->modelo('Modelo sintético B');
        $this->actingAs($this->admin())->postJson("/inventory/inventory_item_custom_model/destroy/$id")
            ->assertOk()->assertJson(['success' => true]);
        $this->assertNotNull(DB::table('inventory_item_custom_models')->where('id', $id)->value('deleted_at'));
    }

    public function test_destroy_se_rechaza_si_un_articulo_lo_usa(): void
    {
        $id = $this->modelo('Modelo sintético C');
        $tipo = DB::table('inventory_item_custom_models')->where('id', $id)->value('inventory_item_type_id');
        $creador = $this->admin()->id;
        DB::table('inventory_items')->insert(['name' => 'Artículo sintético', 'inventory_item_type_id' => $tipo, 'inventory_item_custom_model_id' => $id, 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin())->postJson("/inventory/inventory_item_custom_model/destroy/$id")
            ->assertStatus(422)->assertJson(['success' => false]);
        $this->assertNull(DB::table('inventory_item_custom_models')->where('id', $id)->value('deleted_at'));
    }
}
