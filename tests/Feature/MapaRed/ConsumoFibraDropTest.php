<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\ConsumoFibraDropService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * #2430 (drop B1 de #2425) — metros de fibra del drop descontados de inventario, leyendo la longitud de
 * `mapared_drops` (#2428). Datos genéricos; el movimiento de inventario se simula (no toca existencias).
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsumoFibraDropTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function articulo(string $unidad): int
    {
        // Usuario propio de la prueba (se deshace con la transacción): no depende de lo que haya sembrado en megaisp_test.
        $creador = User::factory()->create()->id;
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético', 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('inventory_items')->insertGetId([
            'name' => 'Fibra drop sintética', 'inventory_item_type_id' => $tipo, 'created_by' => $creador, 'unidad' => $unidad,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function drop(bool $conPuntoFinal = true): MapaRedDrop
    {
        return MapaRedDrop::create(array_filter([
            'enlace_servicio_id' => 900101, 'lat_origen' => 19.4, 'lng_origen' => -99.1,
            'lat_fin' => $conPuntoFinal ? 19.401 : null, 'lng_fin' => $conPuntoFinal ? -99.1 : null,
        ], fn ($v) => $v !== null));
    }

    public function test_columnas_aditivas(): void
    {
        $this->assertTrue(Schema::hasColumn('inventory_items', 'unidad'));
        $this->assertTrue(Schema::hasColumn('mapared_drops', 'fibra_descontada_m'));
        $this->assertFalse(Schema::hasColumn('mapared_enlaces_servicio', 'longitud_m'), 'la longitud vive solo en mapared_drops');
    }

    public function test_sin_longitud_no_descuenta(): void
    {
        $r = app(ConsumoFibraDropService::class)->descontar($this->drop(false), $this->articulo('metro'), User::class, 1);

        $this->assertSame(['ok' => false, 'motivo' => 'sin_longitud', 'metros' => 0], $r);
    }

    public function test_articulo_por_pieza_no_descuenta(): void
    {
        $r = app(ConsumoFibraDropService::class)->descontar($this->drop(), $this->articulo('pieza'), User::class, 1);

        $this->assertSame('articulo_no_es_metro', $r['motivo']);
        $this->assertFalse($r['ok']);
    }

    public function test_descuenta_los_metros_redondeados_hacia_arriba_y_solo_una_vez(): void
    {
        $this->mock(InventoryService::class, function (MockInterface $m) {
            $m->shouldReceive('addMovementInventoryItemByType')->once()->withArgs(fn ($item, $cantidad) => $cantidad === 112);
            $m->shouldReceive('updateInventoryStock')->once()->withArgs(fn ($item, $cantidad) => $cantidad === 112);
        });
        $drop = $this->drop();   // ≈ 111.19 m → 112
        $articulo = $this->articulo('metro');
        $servicio = app(ConsumoFibraDropService::class);

        $this->assertSame(['ok' => true, 'motivo' => null, 'metros' => 112], $servicio->descontar($drop, $articulo, User::class, 1));
        $this->assertSame(112, (int) $drop->fresh()->fibra_descontada_m);
        $this->assertSame(['ok' => true, 'motivo' => 'ya_descontado', 'metros' => 112], $servicio->descontar($drop->fresh(), $articulo, User::class, 1));
    }
}
