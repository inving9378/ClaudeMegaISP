<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\MiInventarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #2933 (serie de #2924, patrón de #2528): «Mi inventario» (inventory/mi_inventario/datos) no debe consultar por
 * renglón. Se mide MiInventarioService::datos —lo que sirve el endpoint— en sus tres pestañas con 1 y con 30
 * renglones. Datos genéricos propios. Correr SOLO por nombre de archivo contra megaisp_test.
 */
class MiInventarioConsultasTest extends TestCase
{
    use DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $u = new User();
        $l = 'mic_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    /** Siembra $n existencias (herramienta y material), $n préstamos aceptados y $n solicitudes abiertas a nombre de $u. */
    private function sembrar(User $u, int $n): void
    {
        $alm = InventoryStore::create(['name' => 'Alm ' . Str::random(5), 'description' => 'x']);
        $tipoH = InventoryItemType::firstOrCreate(['name' => 'Herramienta mi inventario prueba'], ['type' => 'material', 'description' => 'x']);
        $tipoM = InventoryItemType::firstOrCreate(['name' => 'Material mi inventario prueba'], ['type' => 'material', 'description' => 'x']);
        DB::table('inventory_item_types')->where('id', $tipoH->id)->update(['categoria' => 'herramienta']);
        DB::table('inventory_item_types')->where('id', $tipoM->id)->update(['categoria' => 'material']);

        $entrega = DB::table('inventario_entregas')->insertGetId([
            'folio' => 'MI-' . Str::upper(Str::random(8)), 'tipo' => 'ENT', 'inventory_store_id' => $alm->id,
            'tecnico_user_id' => $u->id, 'estado' => 'aceptada', 'origen' => 'colaborador',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        for ($i = 0; $i < $n; $i++) {
            foreach ([$tipoH, $tipoM] as $tipo) {
                $item = InventoryItem::create(['name' => 'Art mi inv ' . Str::random(6), 'inventory_item_type_id' => $tipo->id]);
                InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_type' => User::class,
                    'modelable_id' => $u->id, 'current_stock' => 3]);
                if ($tipo->id === $tipoH->id) {
                    $linea = DB::table('inventario_entrega_lineas')->insertGetId([
                        'entrega_id' => $entrega, 'inventory_item_id' => $item->id, 'cantidad' => 1, 'forma' => 'prestamo',
                        'regreso_at' => now()->addDays($i + 1), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('inventario_solicitudes_colaborador')->insert([
                        'user_id' => $u->id, 'tipo' => 'cambio_desgaste', 'estado' => 'pendiente',
                        'inventory_item_id' => $item->id, 'entrega_linea_id' => $linea,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            // Una entrega pendiente de confirmar por cada renglón sembrado.
            $p = DB::table('inventario_entregas')->insertGetId([
                'folio' => 'MP-' . Str::upper(Str::random(8)), 'tipo' => 'ENT', 'inventory_store_id' => $alm->id,
                'tecnico_user_id' => $u->id, 'estado' => 'pendiente', 'origen' => 'colaborador',
                'vence_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('inventario_entrega_lineas')->insert([
                'entrega_id' => $p, 'inventory_item_id' => InventoryItem::query()->latest('id')->value('id'), 'cantidad' => 1,
                'forma' => 'definitiva', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function medir(int $userId, string $pestana): array
    {
        $svc = new MiInventarioService();
        $svc->datos($userId, $pestana, 1); // calienta cachés
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $svc->datos($userId, $pestana, 1);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $n];
    }

    /** @dataProvider pestanas */
    public function test_consultas_no_crecen_con_los_renglones(string $pestana): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        config(['inventario.entregas_colaborador.activo' => true]);
        $uno = $this->usuario();
        $muchos = $this->usuario();
        $this->actingAs($muchos);
        $this->sembrar($uno, 1);
        $this->sembrar($muchos, 30);

        [$rUno, $qUno] = $this->medir($uno->id, $pestana);
        [$rMuchos, $qMuchos] = $this->medir($muchos->id, $pestana);

        $this->assertSame($pestana, $rMuchos['pestana']);
        $this->assertGreaterThan(count($rUno['filas']), count($rMuchos['filas']));
        $this->assertCount(1, $rUno['pendientes']);
        $this->assertCount(30, $rMuchos['pendientes']);
        $this->assertSame($qUno, $qMuchos, "1 renglón: $qUno consultas; 30 renglones: $qMuchos ($pestana)");
    }

    public static function pestanas(): array
    {
        return ['herramientas' => ['herramientas'], 'material' => ['material'], 'prestamos' => ['prestamos']];
    }
}
