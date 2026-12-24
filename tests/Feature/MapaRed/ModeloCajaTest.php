<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedModeloCaja;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** #3228 — columna aditiva del modelo de caja: up, down y vuelta a subir. */
class ModeloCajaTest extends TestCase
{
    public function test_migracion_sube_y_baja(): void
    {
        $migracion = require base_path('app/Modules/Addons/MapaRed/migrations/2026_12_17_130000_add_modelo_caja_id_to_mapared_layers.php');
        $migracion->up();
        $this->assertTrue(Schema::hasColumn('mapared_layers', 'modelo_caja_id'));
        $migracion->down();
        $this->assertFalse(Schema::hasColumn('mapared_layers', 'modelo_caja_id'));
        $migracion->up();
        $this->assertTrue(Schema::hasColumn('mapared_layers', 'modelo_caja_id'));
    }

    public function test_migracion_del_catalogo_sube_y_baja(): void
    {
        $migracion = require base_path('app/Modules/Addons/MapaRed/migrations/2026_12_17_160000_create_mapared_modelos_caja_table.php');
        $migracion->down();
        $this->assertFalse(Schema::hasTable('mapared_modelos_caja'));
        $migracion->up();
        $this->assertSame(8, MapaRedModeloCaja::count());

        // Recrear el catálogo lo deja sin las columnas que le agregan migraciones posteriores; se vuelven
        // a subir para que las pruebas siguientes no encuentren la tabla a medias (#3275: «entradas»).
        foreach (self::POSTERIORES_DEL_CATALOGO as $archivo) {
            (require base_path($archivo))->up();
        }
        $this->assertTrue(Schema::hasColumn('mapared_modelos_caja', 'entradas'));
    }

    /** Migraciones que agregan columnas a mapared_modelos_caja (su up() revisa antes de agregar). */
    private const POSTERIORES_DEL_CATALOGO = [
        'app/Modules/Addons/MapaRed/migrations/2026_12_21_160000_add_entradas_to_mapared_modelos_caja.php',
    ];
}
