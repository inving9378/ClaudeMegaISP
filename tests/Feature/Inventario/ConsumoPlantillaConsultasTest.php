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
 * #2932 (serie #2924, patrón de #2528): el listado de la plantilla de consumo (`/inventory/consumo_plantilla/{tipo}`)
 * y sus opciones (`/opciones`) no deben hacer más consultas cuando crecen los renglones (1 vs 30).
 * Datos sintéticos propios; correr SOLO por nombre de archivo y contra megaisp_test.
 */
class ConsumoPlantillaConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach (['inventory_movement_view_inventory_movement', 'inventory_item_edit_inventory_item'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    /** Crea $n artículos y los agrega a la plantilla del tipo; devuelve los ids de artículo. */
    private function sembrar(int $tipoId, int $n, int $creador): array
    {
        $tipoArt = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético ' . Str::random(4), 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $item = DB::table('inventory_items')->insertGetId(['name' => 'Art sintético 2932 ' . Str::random(5), 'inventory_item_type_id' => $tipoArt, 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventario_consumo_plantillas')->insert([
                'talento_type_id' => $tipoId, 'inventory_item_id' => $item, 'cantidad' => 1 + $i,
                'unidad' => $i % 2 ? 'metro' : 'pieza', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[] = $item;
        }

        return $ids;
    }

    private function consultas(User $u, string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->actingAs($u)->getJson($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r->json(), $n];
    }

    public function test_listado_de_la_plantilla_no_crece_en_consultas_con_los_renglones(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        config(['inventario.consumo_automatico.activo' => true]);
        $u = $this->usuario();
        $chico = TalentoWorkOrderType::create(['name' => 'PRUEBA-2932 chico', 'category' => 'campo', 'points' => 1, 'is_billable' => false, 'requires_validation' => false, 'active' => true]);
        $grande = TalentoWorkOrderType::create(['name' => 'PRUEBA-2932 grande', 'category' => 'campo', 'points' => 1, 'is_billable' => false, 'requires_validation' => false, 'active' => true]);
        $this->sembrar($chico->id, 1, $u->id);
        $this->sembrar($grande->id, 30, $u->id);

        $this->consultas($u, "/inventory/consumo_plantilla/{$chico->id}"); // calienta caché de permisos y rutas
        [$uno, $qUno] = $this->consultas($u, "/inventory/consumo_plantilla/{$chico->id}");
        [$treinta, $qTreinta] = $this->consultas($u, "/inventory/consumo_plantilla/{$grande->id}");

        $this->assertCount(1, $uno['filas']);
        $this->assertCount(30, $treinta['filas']);
        $this->assertSame($qUno, $qTreinta, "El listado hizo $qUno consultas con 1 renglón y $qTreinta con 30");
    }

    public function test_opciones_no_crecen_en_consultas_con_los_articulos(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        config(['inventario.consumo_automatico.activo' => true]);
        $u = $this->usuario();
        $tipo = TalentoWorkOrderType::create(['name' => 'PRUEBA-2932 opciones', 'category' => 'campo', 'points' => 1, 'is_billable' => false, 'requires_validation' => false, 'active' => true]);

        $this->sembrar($tipo->id, 1, $u->id);
        $this->consultas($u, '/inventory/consumo_plantilla/opciones'); // calienta
        [$pocas, $qPocas] = $this->consultas($u, '/inventory/consumo_plantilla/opciones');
        $this->sembrar($tipo->id, 29, $u->id);
        [$muchas, $qMuchas] = $this->consultas($u, '/inventory/consumo_plantilla/opciones');

        $this->assertGreaterThanOrEqual(30, count($muchas['articulos']) - count($pocas['articulos']) + 1);
        $this->assertSame($qPocas, $qMuchas, "Las opciones hicieron $qPocas consultas con pocos artículos y $qMuchas con 30 más");
    }
}
