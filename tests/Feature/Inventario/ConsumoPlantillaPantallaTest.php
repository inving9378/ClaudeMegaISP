<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2495 — pantalla de la plantilla de consumo por tipo de orden: guardar y leer por las rutas reales, y 404 con la
 * clave apagada. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsumoPlantillaPantallaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function articulo(string $nombre, int $creador): int
    {
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético ' . Str::random(4), 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('inventory_items')->insertGetId(['name' => $nombre, 'inventory_item_type_id' => $tipo, 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_guarda_y_lee_la_plantilla_desde_la_pantalla(): void
    {
        config(['inventario.consumo_automatico.activo' => true]);
        $u = $this->usuario(['inventory_movement_view_inventory_movement', 'inventory_item_edit_inventory_item']);
        $tipo = TalentoWorkOrderType::create(['name' => 'PRUEBA-2495 Instalación', 'category' => 'campo', 'points' => 1, 'is_billable' => false, 'requires_validation' => false, 'active' => true]);
        $fibra = $this->articulo('Fibra sintética 2495', $u->id);
        $conector = $this->articulo('Conector sintético 2495', $u->id);

        $this->actingAs($u)->get('/inventory/consumo_plantilla')->assertOk()->assertSee('Plantillas de consumo');
        $op = $this->actingAs($u)->getJson('/inventory/consumo_plantilla/opciones')->assertOk()->json();
        $this->assertTrue($op['puede_editar']);
        $this->assertContains($tipo->id, array_column($op['tipos'], 'id'));

        $this->actingAs($u)->postJson("/inventory/consumo_plantilla/guardar/{$tipo->id}", ['filas' => [
            ['inventory_item_id' => $fibra, 'cantidad' => 80, 'unidad' => 'metro'],
            ['inventory_item_id' => $conector, 'cantidad' => 2, 'unidad' => 'pieza'],
        ]])->assertOk();

        $filas = $this->actingAs($u)->getJson("/inventory/consumo_plantilla/{$tipo->id}")->assertOk()->json('filas');
        $this->assertEquals([
            ['inventory_item_id' => $fibra, 'cantidad' => 80, 'unidad' => 'metro'],
            ['inventory_item_id' => $conector, 'cantidad' => 2, 'unidad' => 'pieza'],
        ], $filas);
    }

    public function test_con_la_clave_apagada_la_pantalla_da_404(): void
    {
        config(['inventario.consumo_automatico.activo' => false]);
        $u = $this->usuario(['inventory_movement_view_inventory_movement']);

        $this->actingAs($u)->get('/inventory/consumo_plantilla')->assertNotFound();
        $this->actingAs($u)->getJson('/inventory/consumo_plantilla/opciones')->assertNotFound();
    }
}
