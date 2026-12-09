<?php

namespace Tests\Feature\Inventario;

use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #2615 — La migración de columnas de Movimientos no borra ni inserta filas del catálogo ni preferencias de
 * usuarios; solo renombra y reordena, y down() regresa label y order. Datos inventados. Correr SOLO por nombre
 * de archivo (megaisp_test).
 */
class ColumnasListaMovimientosTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRACION = 'app/Modules/Addons/Inventario/migrations/2026_12_07_190000_ordenar_columnas_lista_movimientos.php';

    /** Catálogo como el de dev: from/to/created_by/status duplicadas. */
    private const CATALOGO = [
        ['id', 'ID', 1], ['inventory_item_id', 'Artículo', 2], ['type', 'Movimiento', 3], ['quantity', 'Cantidad', 4],
        ['description', 'Descripcion', 5], ['created_at', 'Creado', 6], ['updated_at', 'Actualizado', 7],
        ['action', 'Acciones', 999], ['from', 'Desde', 10], ['to', 'Hacia', 11], ['created_by', 'Realizado por', 12],
        ['status', 'Estado', 13], ['from', 'Desde', 10], ['to', 'Hacia', 11], ['created_by', 'Realizado por', 12],
        ['status', 'Estado', 13],
    ];

    private int $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $mod = DB::table('modules')->where('name', 'InventoryMovement')->value('id');
        if (! $mod) {
            $mod = DB::table('modules')->insertGetId(['name' => 'InventoryMovement', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->mod = (int) $mod;
        DB::table('column_datatable_modules')->where('module_id', $this->mod)->delete();
        $ids = [];
        foreach (self::CATALOGO as [$name, $label, $order]) {
            $ids[] = DB::table('column_datatable_modules')->insertGetId(['module_id' => $this->mod, 'name' => $name,
                'label' => $label, 'active' => '1', 'order' => $order, 'created_at' => now(), 'updated_at' => now()]);
        }
        // Preferencias de un usuario sobre una duplicada y sobre una que sale de la lista: deben sobrevivir.
        $u = new User();
        $l = 'prefs_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => 'Prefs', 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ([$ids[12], $ids[6]] as $cid) {
            DB::table('user_column_datatable_modules')->insert(['user_id' => $u->id, 'column_datatable_module_id' => $cid,
                'active' => '1', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function migracion()
    {
        return require base_path(self::MIGRACION);
    }

    private function catalogo(): array
    {
        return DB::table('column_datatable_modules')->where('module_id', $this->mod)->orderBy('id')
            ->get(['id', 'name', 'label', 'order', 'active'])->map(fn ($r) => (array) $r)->all();
    }

    private function conteos(): array
    {
        return [DB::table('column_datatable_modules')->count(), DB::table('user_column_datatable_modules')->count()];
    }

    public function test_up_down_up_no_borra_y_regresa_label_y_orden(): void
    {
        $antes = $this->catalogo();
        $conteos = $this->conteos();

        $this->migracion()->up();
        $this->assertSame($conteos, $this->conteos());
        $despues = collect($this->catalogo());
        $this->assertSame(['Origen'], $despues->where('name', 'from')->pluck('label')->unique()->values()->all());
        $this->assertSame(['Documento'], $despues->where('name', 'description')->pluck('label')->unique()->values()->all());
        $this->assertSame(['Fecha'], $despues->where('name', 'created_at')->pluck('label')->unique()->values()->all());

        $this->migracion()->down();
        $this->assertSame($conteos, $this->conteos());
        $this->assertEquals($antes, $this->catalogo());

        $this->migracion()->up();
        $this->assertSame($conteos, $this->conteos());
        $this->assertEquals($despues->all(), $this->catalogo());
    }

    public function test_la_lista_trae_una_columna_por_nombre_sin_actualizado_ni_estado(): void
    {
        $this->migracion()->up();
        $modulo = Module::find($this->mod);

        foreach ([$modulo->getColumnsDatatable(), $modulo->getColumnsDatatable(true)] as $cols) {
            $nombres = $cols->pluck('name')->all();
            $this->assertSame(['id', 'inventory_item_id', 'type', 'quantity', 'from', 'to', 'description',
                'created_at', 'created_by', 'action'], $nombres);
        }
    }
}
