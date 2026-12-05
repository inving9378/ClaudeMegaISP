<?php

namespace Tests\Feature\Talento;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * 5-dic-2026: la migración que lleva a producción «Habilitar caja» y «Montaje de fibra óptica» (dados de alta a mano en
 * dev el 10-nov). Crea tipo, plantilla y fotos obligatorias resolviendo todo por nombre, no repite nada y no toca un
 * tipo que ya existe. Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class TiposPlantaExternaAProdTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const TIPOS = ['Habilitar caja', 'Montaje de fibra óptica'];

    private object $migracion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->migracion = require base_path('app/Modules/Addons/Talento/migrations/2026_12_05_090000_crea_tipos_habilitar_caja_y_montaje_de_fibra.php');
    }

    /** Deja la base como la de producción: sin los dos tipos (todo se deshace al terminar). */
    private function sinLosTipos(): void
    {
        $ids = DB::table('talento_work_order_types')->whereIn('name', self::TIPOS)->pluck('id');
        DB::table('talento_ot_type_evidence_requirements')->whereIn('ot_type_id', $ids)->delete();
        DB::table('talento_work_order_templates')->whereIn('type_id', $ids)->delete();
        DB::table('talento_work_order_types')->whereIn('id', $ids)->delete();
    }

    private function articulo(string $nombre): int
    {
        $usuario = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Inventario', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_inv_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético ' . Str::random(6), 'created_by' => $usuario]);

        return DB::table('inventory_items')->insertGetId(['name' => $nombre, 'created_by' => $usuario, 'inventory_item_type_id' => $tipo]);
    }

    public function test_crea_los_dos_tipos_como_en_dev_resolviendo_todo_por_nombre_y_no_repite(): void
    {
        $this->sinLosTipos();
        $area = DB::table('talento_areas')->where('nombre', 'Planta externa')->value('id')
            ?? DB::table('talento_areas')->insertGetId(['nombre' => 'Planta externa', 'created_at' => now(), 'updated_at' => now()]);
        // El título viene con espacios de más, como en la base real.
        $usuario = DB::table('users')->value('id') ?? 1;
        DB::table('projects')->insert(['title' => 'Habilitación de caja Zona:       Caja', 'project_lead' => $usuario, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['Foto antes', 'Foto después'] as $foto) {
            if (! DB::table('talento_evidence_types')->where('name', $foto)->exists()) {
                DB::table('talento_evidence_types')->insert(['name' => $foto, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (! DB::table('inventory_items')->where('name', 'CINCHO NEGRO CHICO 15CM')->exists()) {
            $this->articulo('CINCHO NEGRO CHICO 15CM');
        }
        // Repetido: no se sabe cuál es, así que el renglón queda sin artículo.
        $this->articulo('ABRAZADERA DE TENSION PLASTICO/CABLE F.O ALAMBRE FINO');
        $this->articulo('ABRAZADERA DE TENSION PLASTICO/CABLE F.O ALAMBRE FINO');

        $this->migracion->up();

        $caja = DB::table('talento_work_order_types')->where('name', 'Habilitar caja')->first();
        $this->assertNotNull($caja);
        $this->assertSame(['campo', 'planta_externa', (int) $area, 'Implementación de cierres de empalme y NAPs', '#43A047'],
            [$caja->category, $caja->area, (int) $caja->talento_area_id, $caja->familia, $caja->color]);
        $this->assertTrue((bool) $caja->active);
        $this->assertTrue((bool) $caja->requires_validation);
        $this->assertFalse((bool) $caja->is_billable);
        $titulo = DB::table('projects')->where('id', $caja->project_id)->value('title');
        $this->assertSame('habilitación de caja zona: caja', mb_strtolower(preg_replace('/\s+/u', ' ', (string) $titulo)));

        $plantilla = DB::table('talento_work_order_templates')->where('type_id', $caja->id)->first();
        $this->assertSame('Habilitar caja', $plantilla->name);
        $this->assertCount(13, json_decode($plantilla->fields, true));
        $splitter = collect(json_decode($plantilla->fields, true))->firstWhere('key', 'splitter');
        $this->assertSame(['1x8', '1x16'], $splitter['options']);
        $material = collect(json_decode($plantilla->checklist, true))->keyBy('label');
        $this->assertCount(7, $material);
        $this->assertSame(DB::table('inventory_items')->where('name', 'CINCHO NEGRO CHICO 15CM')->count() === 1
            ? (int) DB::table('inventory_items')->where('name', 'CINCHO NEGRO CHICO 15CM')->value('id') : null,
            $material['Cinchos plásticos chicos']['inventory_item_id']);
        $this->assertNull($material['Toallitas']['inventory_item_id']);

        $fibra = DB::table('talento_work_order_types')->where('name', 'Montaje de fibra óptica')->first();
        $this->assertSame('Implementación de red', $fibra->familia);
        $plantillaFibra = DB::table('talento_work_order_templates')->where('type_id', $fibra->id)->first();
        $this->assertCount(14, json_decode($plantillaFibra->fields, true));
        $materialFibra = collect(json_decode($plantillaFibra->checklist, true))->keyBy('label');
        $this->assertCount(13, $materialFibra);
        $this->assertNull($materialFibra['Tensión']['inventory_item_id'], 'Material repetido: sin artículo');

        foreach ([$caja->id, $fibra->id] as $id) {
            $this->assertSame(['Foto antes', 'Foto después'], DB::table('talento_ot_type_evidence_requirements as r')
                ->join('talento_evidence_types as e', 'e.id', '=', 'r.evidence_type_id')
                ->where('r.ot_type_id', $id)->orderBy('e.name')->pluck('e.name')->all());
        }

        // Otra vez: no repite nada.
        $this->migracion->up();
        $ids = DB::table('talento_work_order_types')->whereIn('name', self::TIPOS)->pluck('id');
        $this->assertCount(2, $ids);
        $this->assertSame(2, DB::table('talento_work_order_templates')->whereIn('type_id', $ids)->count());
        $this->assertSame(4, DB::table('talento_ot_type_evidence_requirements')->whereIn('ot_type_id', $ids)->count());
    }

    public function test_si_el_tipo_ya_existe_no_lo_toca(): void
    {
        $this->sinLosTipos();
        $id = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Habilitar caja', 'category' => 'campo', 'area' => 'planta_externa', 'color' => '#123456',
            'points' => 7, 'active' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migracion->up();

        $tipo = DB::table('talento_work_order_types')->find($id);
        $this->assertSame(['#123456', 7, false], [$tipo->color, (int) $tipo->points, (bool) $tipo->active]);
        $this->assertSame(0, DB::table('talento_work_order_templates')->where('type_id', $id)->count());
        $this->assertSame(1, DB::table('talento_work_order_types')->where('name', 'Habilitar caja')->count());
        $this->assertSame(1, DB::table('talento_work_order_types')->where('name', 'Montaje de fibra óptica')->count(), 'El que falta sí se crea');
    }
}
