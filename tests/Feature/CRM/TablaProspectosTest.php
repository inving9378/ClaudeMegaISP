<?php

namespace Tests\Feature\CRM;

use App\Models\Module;
use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/**
 * #3715: la tabla de prospectos (POST /crm/table): filtro por dueño, búsqueda, orden, paginación y total.
 * Datos inventados creados aquí; DatabaseTransactions: nada queda escrito.
 * Ejecutar: php artisan test tests/Feature/CRM/TablaProspectosTest.php
 */
class TablaProspectosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $marca;

    private User $duenoA;

    private User $duenoB;

    /** @var int[] crm_id de los 3 prospectos de A, en orden de creación */
    private array $deA = [];

    private int $deB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->assertNotNull(Module::where('name', 'Crm')->first(), 'La BD de pruebas necesita el catálogo del módulo Crm');
        $this->withoutMiddleware(CheckRoutePermission::class);
        config(['crm.owner_scope' => false]);

        $this->marca = 'Tabla' . uniqid();
        $this->duenoA = $this->persona();
        $this->duenoB = $this->persona();
        $this->deA[] = $this->prospecto($this->duenoA, 'Cesar');
        $this->deA[] = $this->prospecto($this->duenoA, 'Alma');
        $this->deA[] = $this->prospecto($this->duenoA, 'Beto');
        $this->deB = $this->prospecto($this->duenoB, 'Dora');
        $this->actingAs($this->duenoA);
    }

    private function persona(): User
    {
        return User::forceCreate([
            'name' => 'Prueba tabla CRM',
            'login_user' => 'prueba_tabla_' . uniqid(),
            'estado' => 'activo',
        ])->fresh();
    }

    private function prospecto(User $dueno, string $nombre, string $creado = '2025-01-10 10:00:00'): int
    {
        $crm = DB::table('crms')->insertGetId(['created_at' => $creado, 'updated_at' => $creado]);
        DB::table('crm_main_information')->insert(['crm_id' => $crm, 'name' => $this->marca . $nombre]);
        DB::table('crm_lead_information')->insert(['crm_id' => $crm, 'crm_status' => 'Nuevo', 'owner_id' => $dueno->id]);

        return $crm;
    }

    private function tabla(array $extra = [], array $columnas = ['id', 'name', 'owner_id'], ?string $busqueda = null, array $filtros = [])
    {
        return $this->postJson('/crm/table', array_merge([
            'data' => ['columns' => $columnas, 'search' => $busqueda ?? $this->marca, 'filters' => $filtros],
            'limits' => 100,
            'start' => 0,
            'order' => 'id',
            'dir' => false,
        ], $extra))->assertOk();
    }

    private function ids($respuesta): array
    {
        return collect($respuesta->json('data'))
            ->map(fn ($fila) => preg_match('#/crm/editar/(\d+)#', implode('', $fila), $m) ? (int) $m[1] : null)
            ->filter()->values()->all();
    }

    public function test_busqueda_por_nombre_trae_solo_los_que_coinciden(): void
    {
        $r = $this->tabla([], ['id', 'name'], $this->marca . 'Alma');
        $this->assertSame([$this->deA[1]], $this->ids($r));
        $this->assertSame(1, $r->json('recordsTotal'));
    }

    public function test_sin_filtro_trae_todos_y_el_total_es_correcto(): void
    {
        $r = $this->tabla();
        $this->assertEqualsCanonicalizing([...$this->deA, $this->deB], $this->ids($r));
        $this->assertSame(4, $r->json('recordsTotal'));
        $this->assertSame(4, $r->json('recordsFiltered'));
    }

    public function test_filtro_por_dueno(): void
    {
        $r = $this->tabla([], ['id', 'name', 'owner_id'], null, ['owner_id' => [$this->duenoB->id]]);
        $this->assertSame([$this->deB], $this->ids($r));
        $this->assertSame(1, $r->json('recordsFiltered'));

        $r = $this->tabla([], ['id', 'name', 'owner_id'], null, ['owner_id' => [$this->duenoA->id]]);
        $this->assertEqualsCanonicalizing($this->deA, $this->ids($r));
        $this->assertSame(3, $r->json('recordsTotal'));
    }

    public function test_filtro_por_segmento_no_esta_soportado_en_la_tabla(): void
    {
        // Hoy el helper solo entiende el filtro owner_id: con cualquier otro filtro (p. ej. segmento_id)
        // busca $filters['owner_id'][0], no existe y la tabla responde error 500.
        // Se documenta tal cual; si se implementa el filtro por segmento esta prueba debe actualizarse.
        $this->postJson('/crm/table', [
            'data' => ['columns' => ['id', 'name'], 'search' => $this->marca, 'filters' => ['segmento_id' => [1]]],
            'limits' => 100, 'start' => 0, 'order' => 'id', 'dir' => false,
        ])->assertStatus(500);
    }

    public function test_columna_segmento_muestra_el_nombre_del_segmento(): void
    {
        if (! Schema::hasTable('crm_segmentos') || ! Schema::hasColumn('crm_main_information', 'segmento_id')) {
            $this->markTestSkipped('La BD de pruebas no tiene segmentos');
        }
        $seg = DB::table('crm_segmentos')->insertGetId(['codigo' => 'T' . substr(uniqid(), -8), 'nombre' => 'Seg' . $this->marca]);
        DB::table('crm_main_information')->where('crm_id', $this->deB)->update(['segmento_id' => $seg]);
        $columnas = Module::where('name', 'Crm')->first()->columnsDatatable->pluck('name')->toArray();
        if (! in_array('segmento', $columnas, true)) {
            $this->markTestSkipped('La columna segmento no está en el catálogo de la tabla');
        }
        $r = $this->tabla([], ['id', 'name', 'segmento'], $this->marca . 'Dora');
        $this->assertStringContainsString('Seg' . $this->marca, implode('', $r->json('data.0')));
    }

    public function test_orden_ascendente_y_descendente(): void
    {
        $asc = $this->ids($this->tabla(['order' => 'id', 'dir' => false]));
        $desc = $this->ids($this->tabla(['order' => 'id', 'dir' => true]));
        $this->assertSame($asc, collect($asc)->sort()->values()->all());
        $this->assertSame(array_reverse($asc), $desc);

        $porNombre = $this->ids($this->tabla(['order' => 'name', 'dir' => false]));
        $this->assertSame([$this->deA[1], $this->deA[2], $this->deA[0], $this->deB], $porNombre); // Alma, Beto, Cesar, Dora
        $porNombreDesc = $this->ids($this->tabla(['order' => 'name', 'dir' => true]));
        $this->assertSame(array_reverse($porNombre), $porNombreDesc);
    }

    public function test_paginacion_limits_y_start_con_total_intacto(): void
    {
        $base = ['order' => 'name', 'dir' => false];
        $p1 = $this->tabla($base + ['limits' => 2, 'start' => 0]);
        $p2 = $this->tabla($base + ['limits' => 2, 'start' => 2]);
        $this->assertSame([$this->deA[1], $this->deA[2]], $this->ids($p1));
        $this->assertSame([$this->deA[0], $this->deB], $this->ids($p2));
        $this->assertSame(4, $p1->json('recordsTotal'));
        $this->assertSame(4, $p2->json('recordsFiltered'));

        $this->assertSame([], $this->ids($this->tabla($base + ['limits' => 2, 'start' => 4])));
    }

    public function test_sin_columnas_responde_tabla_vacia(): void
    {
        $r = $this->postJson('/crm/table', ['data' => ['columns' => []]])->assertOk();
        $this->assertSame(0, $r->json('recordsTotal'));
        $this->assertSame([], $r->json('data'));
    }

    public function test_corte_de_fecha_created_at_desde_2024_06_01(): void
    {
        // Documenta el corte fijo del helper (CrmDatatableHelper::fetch_datatable_data): lo anterior no se lista.
        // Cambiarlo es decisión de Irving; si cambia, esta prueba debe actualizarse a propósito.
        $viejo = $this->prospecto($this->duenoA, 'Viejo', '2024-05-31 23:00:00');
        $limite = $this->prospecto($this->duenoA, 'Limite', '2024-06-01 00:00:00');
        $ids = $this->ids($this->tabla());
        $this->assertNotContains($viejo, $ids);
        $this->assertContains($limite, $ids);
        $this->assertSame(5, $this->tabla()->json('recordsTotal'));
    }
}
