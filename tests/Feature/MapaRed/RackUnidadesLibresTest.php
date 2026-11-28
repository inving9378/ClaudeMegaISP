<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedRackUnidadLibre;
use App\Modules\Addons\MapaRed\Support\UnidadesLibresRack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #2181 — tabla de unidades libres de un rack: la migración sube, baja y sube sin tocar los equipos,
 * y la validación no deja traslapes. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test).
 * Sin DatabaseTransactions: el DDL hace commit implícito y rompería la transacción anidada; la de
 * RefreshDatabase (Tests\TestCase) basta para deshacer lo demás.
 */
class RackUnidadesLibresTest extends TestCase
{
    private const TABLA = 'mapared_rack_unidades_libres';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function equipo(string $tipo, ?int $padre = null, array $extra = []): MapaRedDevice
    {
        return MapaRedDevice::create($extra + [
            'name' => 'PRUEBA-' . strtoupper($tipo), 'type' => $tipo, 'parent_id' => $padre,
            'position_x' => 20, 'position_y' => 20, 'data' => [],
        ]);
    }

    /** El DDL hace commit implícito: limpia a mano lo que crea. */
    public function test_migracion_sube_baja_y_sube_sin_tocar_los_equipos(): void
    {
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_27_120000_create_mapared_rack_unidades_libres_table.php');
        $rack = $this->equipo('rack');
        $switch = $this->equipo('switch', $rack->id);
        $antes = (array) DB::table('mapared_devices')->where('id', $switch->id)->first();
        try {
            $this->assertTrue(Schema::hasTable(self::TABLA));
            $m->up(); // repetir no falla (guard hasTable)
            $m->down();
            $this->assertFalse(Schema::hasTable(self::TABLA));
            $m->up();
            $this->assertTrue(Schema::hasColumns(self::TABLA, ['rack_id', 'unidad_inicial', 'cantidad', 'etiqueta']));
            $this->assertSame(0, DB::table(self::TABLA)->count(), 'Sin relleno');
            $this->assertSame($antes, (array) DB::table('mapared_devices')->where('id', $switch->id)->first());
            $this->assertNull($antes['rack_u']);
            $this->assertNull($antes['alto_u']);
        } finally {
            $m->up();
            DB::table('mapared_devices')->whereIn('id', [$switch->id, $rack->id])->delete();
        }
    }

    public function test_no_traslapa_equipos_con_posicion_guardada_ni_otras_unidades_libres(): void
    {
        $rack = $this->equipo('rack', null, ['capacidad_u' => 12]);
        $this->equipo('switch', $rack->id, ['rack_u' => 3, 'alto_u' => 2]); // U 3 y 4

        $this->assertSame([], UnidadesLibresRack::errores($rack, 1, 2));
        $this->assertSame([], UnidadesLibresRack::errores($rack, 5, 8, 'reservada'));
        $this->assertStringContainsString('PRUEBA-SWITCH', UnidadesLibresRack::errores($rack, 2, 2)[0]);
        $this->assertCount(1, UnidadesLibresRack::errores($rack, 4, 1));

        $bloque = MapaRedRackUnidadLibre::create(['rack_id' => $rack->id, 'unidad_inicial' => 6, 'cantidad' => 2, 'etiqueta' => 'ventilación']);

        $this->assertStringContainsString('unidades libres', UnidadesLibresRack::errores($rack, 7, 2)[0]);
        $this->assertSame([], UnidadesLibresRack::errores($rack, 5, 1));
        $this->assertSame([], UnidadesLibresRack::errores($rack, 8, 1));
        // Al redimensionarlo no choca consigo mismo.
        $this->assertSame([], UnidadesLibresRack::errores($rack, 6, 3, null, $bloque->id));

        // Otro rack no se ve afectado.
        $this->assertSame([], UnidadesLibresRack::errores($this->equipo('rack'), 6, 2));
    }

    public function test_respeta_los_equipos_de_un_rack_nunca_acomodado(): void
    {
        $rack = $this->equipo('rack');
        $switch = $this->equipo('switch', $rack->id); // sin posición: se dibuja en la U 1
        $this->equipo('olt', $rack->id);              // se dibuja debajo, U 2 y 3

        $this->assertCount(1, UnidadesLibresRack::errores($rack, 1, 1));
        $this->assertCount(1, UnidadesLibresRack::errores($rack, 3, 1));
        $this->assertSame([], UnidadesLibresRack::errores($rack, 4, 1));
        $this->assertNull($switch->fresh()->rack_u, 'Validar no rellena posiciones');
    }

    public function test_rechaza_rangos_etiqueta_larga_y_equipos_que_no_son_rack(): void
    {
        $rack = $this->equipo('rack', null, ['capacidad_u' => 10]);

        $this->assertNotSame([], UnidadesLibresRack::errores($rack, 0, 1));
        $this->assertNotSame([], UnidadesLibresRack::errores($rack, 1, 0));
        $this->assertNotSame([], UnidadesLibresRack::errores($rack, 10, 2));
        $this->assertSame([], UnidadesLibresRack::errores($rack, 10, 1));
        $this->assertNotSame([], UnidadesLibresRack::errores($rack, 1, 1, str_repeat('á', 41)));
        $this->assertSame([], UnidadesLibresRack::errores($rack, 1, 1, str_repeat('á', 40)));
        $this->assertNotSame([], UnidadesLibresRack::errores($this->equipo('switch'), 1, 1));
    }
}
