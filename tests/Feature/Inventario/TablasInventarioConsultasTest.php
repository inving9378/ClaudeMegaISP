<?php

namespace Tests\Feature\Inventario;

use App\Http\HelpersModule\module\inventory\inventoryitemstock\InventoryItemStockDatatableHelper;
use App\Http\HelpersModule\module\inventory\inventorymovement\InventoryMovementDatatableHelper;
use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\MovimientoPresentacion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #2528: las tablas de Artículos (existencias) y Movimientos cargaban el artículo, el tipo, el dueño, la zona, las
 * reservas y las fotos fila por fila (1,855 y 405 consultas por página). Aquí se comprueba que muestran lo mismo y
 * que el número de consultas ya no crece con las filas.
 */
class TablasInventarioConsultasTest extends TestCase
{
    // Mismo patrón que CatalogoArticulosTest: base de catálogo (megaisp_test) con transacción, porque los helpers
    // leen las columnas de la tabla en `modules`.
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private string $sufijo;

    private function usuario(): User
    {
        $u = new User();
        $l = 'tab_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    /** Crea $n artículos: la mitad en un almacén (con zona, reserva y dos fotos) y la mitad a nombre de un usuario. */
    private function sembrar(int $n, User $duenio): array
    {
        $alm = InventoryStore::create(['name' => 'Alm ' . $this->sufijo, 'description' => 'x']);
        $zona = DB::table('store_zones')->insertGetId(['name' => 'Zona ' . $this->sufijo, 'description' => 'x', 'store_id' => $alm->id, 'created_at' => now(), 'updated_at' => now()]);
        $tipo = InventoryItemType::firstOrCreate(['name' => 'Tipo prueba 2528'], ['type' => 'material', 'description' => 'x']);
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $item = InventoryItem::create(['name' => "Art {$this->sufijo} $i", 'inventory_item_type_id' => $tipo->id, 'middle_limit' => 2, 'high_limit' => 10]);
            $enAlmacen = $i % 2 === 0;
            $stock = InventoryItemStock::create([
                'inventory_item_id' => $item->id,
                'modelable_type' => $enAlmacen ? InventoryStore::class : User::class,
                'modelable_id' => $enAlmacen ? $alm->id : $duenio->id,
                'current_stock' => 5,
            ]);
            $movId = DB::table('inventory_movements')->insertGetId([
                'inventory_item_id' => $item->id, 'created_by' => $duenio->id, 'type' => 'Entrada', 'quantity' => 5,
                'description' => "Mov {$this->sufijo}", 'status' => 'accepted',
                'movementable_from_type' => User::class, 'movementable_from_id' => $duenio->id,
                'movementable_to_type' => InventoryStore::class, 'movementable_to_id' => $alm->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($enAlmacen) {
                DB::table('inventory_item_store_zones')->insert(['inventory_item_id' => $item->id, 'store_zone_id' => $zona, 'inventory_store_id' => $alm->id, 'quantity' => '5', 'created_at' => now(), 'updated_at' => now()]);
                foreach ([2, 3] as $q) {
                    DB::table('inventory_reservations')->insert(['inventory_item_id' => $item->id, 'movement_id' => $movId, 'modelable_type' => InventoryStore::class, 'modelable_id' => $alm->id, 'quantity' => $q, 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
                }
                foreach ([['b.jpg', 2], ['a.jpg', 1]] as [$url, $orden]) {
                    DB::table('inventory_item_media')->insert(['inventory_item_stock_id' => $stock->id, 'inventory_item_id' => $item->id, 'url' => "fotos/{$this->sufijo}/$url", 'name' => $url, 'type' => 'image', 'size' => 1, 'order' => $orden, 'created_by' => $duenio->id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $ids[] = $stock->id;
        }

        return [$alm, $ids];
    }

    private function correr(string $helperClass, string $modulo, $filas): array
    {
        $cols = \App\Models\Module::where('name', $modulo)->first()->columnsDatatable->pluck('name')->unique()->values();
        $req = Request::create('/x', 'POST', ['data' => ['columns' => $cols->map(fn ($c) => ['data' => $c])->all()], 'draw' => 1, 'modal' => ['modal' => 'm']]);
        $helper = app($helperClass);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $helper->transform(collect(['array' => $filas, 'totalData' => count($filas), 'totalFiltered' => count($filas), 'request' => $req]));
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r['data'], $consultas];
    }

    public function test_tabla_de_articulos_muestra_lo_mismo_sin_consultas_por_fila(): void
    {
        $this->sufijo = Str::lower(Str::random(5));
        $this->sembrarModulosInventario();
        $this->actingAs($this->usuario());
        $duenio = $this->usuario();
        [$alm, $ids] = $this->sembrar(12, $duenio);
        $this->actingAs($admin = $this->usuario());
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_store_view_inventory_store', 'guard_name' => 'web']));
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_item_edit_inventory_item', 'guard_name' => 'web']));

        $cargar = fn ($cuantos) => InventoryItemStock::whereIn('id', array_slice($ids, 0, $cuantos))->orderBy('id')->get();
        $this->correr(InventoryItemStockDatatableHelper::class, 'InventoryItemStock', $cargar(1)); // calienta la caché de permisos
        [, $qPocas] = $this->correr(InventoryItemStockDatatableHelper::class, 'InventoryItemStock', $cargar(4));
        [$todas, $qTodas] = $this->correr(InventoryItemStockDatatableHelper::class, 'InventoryItemStock', $cargar(12));

        $this->assertCount(12, $todas);
        $this->assertLessThanOrEqual(40, $qTodas, "La tabla de Artículos hizo $qTodas consultas");
        $this->assertSame($qPocas, $qTodas, 'El número de consultas no debe crecer con las filas');

        // Lo que antes se calculaba fila por fila sale igual que con la carga de una fila sola.
        foreach (InventoryItemStock::whereIn('id', $ids)->orderBy('id')->get() as $k => $suelta) {
            $fila = $todas[$k];
            $this->assertSame($suelta->id, $fila['id']);
            $this->assertSame($suelta->inventory_item->name, $fila['inventory_item_name']);
            $this->assertSame('Tipo prueba 2528', $fila['type']);
            $this->assertEquals($suelta->reserved_stock, $fila['reserved_stock']);
            if ($suelta->modelable_type === InventoryStore::class) {
                $this->assertSame('Alm ' . $this->sufijo, $fila['location']);
                $this->assertEquals(5, $fila['reserved_stock']);
                $this->assertStringContainsString('Zona ' . $this->sufijo, $fila['zone']);
                $this->assertStringContainsString("fotos/{$this->sufijo}/a.jpg", $fila['media'], 'La foto es la de menor orden');
            } else {
                $this->assertSame($duenio->name, $fila['location']);
                $this->assertEquals(0, $fila['reserved_stock']);
                $this->assertSame('', $fila['zone']);
                $this->assertStringContainsString('icono_add_rojo', $fila['media']);
            }
            $this->assertStringContainsString('title="Editar"', $fila['action']);
        }
    }

    public function test_tabla_de_movimientos_muestra_lo_mismo_sin_consultas_por_fila(): void
    {
        $this->sufijo = Str::lower(Str::random(5));
        $this->sembrarModulosInventario();
        $this->actingAs($this->usuario());
        $duenio = $this->usuario();
        $this->sembrar(10, $duenio);
        $this->actingAs($this->usuario());

        $cargar = fn ($cuantos) => InventoryMovement::where('description', "Mov {$this->sufijo}")->orderBy('id')->limit($cuantos)->get();
        $this->correr(InventoryMovementDatatableHelper::class, 'InventoryMovement', $cargar(1)); // calienta cachés
        [, $qPocas] = $this->correr(InventoryMovementDatatableHelper::class, 'InventoryMovement', $cargar(3));
        [$todas, $qTodas] = $this->correr(InventoryMovementDatatableHelper::class, 'InventoryMovement', $cargar(10));

        $this->assertCount(10, $todas);
        $this->assertLessThanOrEqual(30, $qTodas, "La tabla de Movimientos hizo $qTodas consultas");
        $this->assertSame($qPocas, $qTodas, 'El número de consultas no debe crecer con las filas');

        foreach ($cargar(10) as $k => $suelto) {
            $fila = $todas[$k];
            // #2615: Origen y Destino en dos líneas (tipo arriba, nombre abajo); el nombre es el mismo que fila por fila.
            $parte = fn (string $tipo, string $nombre) => MovimientoPresentacion::htmlParte(['tipo' => $tipo, 'nombre' => $nombre]);
            $this->assertSame($parte('Usuario', $suelto->desde), $fila['from']);
            $this->assertSame($parte('Almacén', $suelto->hacia), $fila['to']);
            $this->assertSame($parte('Usuario', $duenio->name), $fila['from']);
            $this->assertSame($parte('Almacén', 'Alm ' . $this->sufijo), $fila['to']);
            $this->assertSame($duenio->name, $fila['created_by']);
            $this->assertSame($suelto->inventory_item->name, $fila['inventory_item_id']);
        }
    }
}
