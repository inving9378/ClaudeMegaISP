<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedCoverageArea;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2529 (Z1) — zonas de cobertura comercial sobre la cobertura declarada: copia de regiones
 * COBERTURA en borrador (idempotente, sin tocar la región), borradores solo para quien administra,
 * edición de estado/color/publicada y unir zonas. Datos genéricos. Correr SOLO por nombre de archivo.
 */
class ZonasCoberturaTest extends TestCase
{
    use DatabaseTransactions;

    private const MANAGE = 'mapared.cobertura_declarada.manage';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['mapa_red_view', self::MANAGE] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        DB::table('mapared_coverage_areas')->update(['deleted_at' => now()]);
    }

    private function usuario(bool $admin): User
    {
        $login = $admin ? 'prueba_zonas_admin' : 'prueba_zonas_ver';
        $u = User::forceCreate(['name' => 'Prueba zonas', 'login_user' => $login, 'email' => "{$login}@sistema.local", 'estado' => 'activo']);
        $u->givePermissionTo($admin ? ['mapa_red_view', self::MANAGE] : ['mapa_red_view']);

        return $u;
    }

    private function region(string $nombre, string $descripcion = ''): int
    {
        $now = now()->toDateTimeString();
        $coords = json_encode([['lat' => 20.0, 'lng' => -100.0], ['lat' => 20.0, 'lng' => -99.99], ['lat' => 20.01, 'lng' => -99.99]]);

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'polygon', 'route' => '', 'dialog' => 'region', 'icon' => '', 'label' => 'name', 'classification' => 'project',
            'color' => '#43A047', 'coords' => $coords, 'data' => json_encode(['name' => $nombre, 'description' => $descripcion]),
            'text' => $nombre, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function zona(array $extra = []): MapaRedCoverageArea
    {
        return MapaRedCoverageArea::create(array_merge([
            'nombre' => 'Zona A', 'tipo_tecnologia' => 'ftth', 'activo' => true,
            'polygon' => [[20.0, -100.0], [20.0, -99.99], [20.01, -99.99]],
        ], $extra));
    }

    public function test_copia_en_borrador_idempotente_sin_tocar_la_region(): void
    {
        $a = $this->region('COBERTURA Zona A');
        $b = $this->region('Municipio B', 'cobertura de prueba');
        $otra = $this->region('Troncal C');
        $antes = DB::table('mapared_layers')->whereIn('id', [$a, $b, $otra])->orderBy('id')->get()->toArray();

        $this->artisan('mapared:zonas-cobertura-copiar', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, MapaRedCoverageArea::whereIn('origen_region_id', [$a, $b])->count(), 'dry-run no escribe');

        $this->artisan('mapared:zonas-cobertura-copiar')->assertSuccessful();
        $zonas = MapaRedCoverageArea::whereIn('origen_region_id', [$a, $b, $otra])->get();
        $this->assertCount(2, $zonas);
        foreach ($zonas as $z) {
            $this->assertFalse($z->publicada);
            $this->assertSame('con_servicio', $z->estado);
            $this->assertSame('#43A047', $z->color);
            $this->assertCount(3, $z->polygon);
        }

        $this->artisan('mapared:zonas-cobertura-copiar')->assertSuccessful();
        $this->assertSame(2, MapaRedCoverageArea::whereIn('origen_region_id', [$a, $b])->count(), 'no duplica');
        $this->assertEquals($antes, DB::table('mapared_layers')->whereIn('id', [$a, $b, $otra])->orderBy('id')->get()->toArray(), 'la región no cambia');
    }

    public function test_borradores_solo_para_quien_administra(): void
    {
        $pub = $this->zona(['nombre' => 'Zona publicada', 'publicada' => true]);
        $bor = $this->zona(['nombre' => 'Zona borrador', 'publicada' => false]);

        $r = $this->actingAs($this->usuario(false))->getJson('/mapa-red/api/cobertura-declarada')->assertOk();
        $ids = collect($r->json('features'))->pluck('properties.id')->all();
        $this->assertContains($pub->id, $ids);
        $this->assertNotContains($bor->id, $ids);
        $this->assertFalse($r->json('puede_administrar'));
        $this->putJson("/mapa-red/api/cobertura-declarada/{$bor->id}", ['publicada' => true])->assertForbidden();

        $r = $this->actingAs($this->usuario(true))->getJson('/mapa-red/api/cobertura-declarada')->assertOk();
        $ids = collect($r->json('features'))->pluck('properties.id')->all();
        $this->assertContains($bor->id, $ids);
        $this->assertTrue($r->json('puede_administrar'));
    }

    public function test_editar_estado_color_y_publicar(): void
    {
        $z = $this->zona();
        $this->actingAs($this->usuario(true));

        $this->putJson("/mapa-red/api/cobertura-declarada/{$z->id}", ['nombre' => 'Zona norte', 'estado' => 'en_construccion', 'color' => '#1E88E5', 'publicada' => true])->assertOk();
        $z->refresh();
        $this->assertSame(['Zona norte', 'en_construccion', '#1E88E5', true], [$z->nombre, $z->estado, $z->color, $z->publicada]);

        $this->putJson("/mapa-red/api/cobertura-declarada/{$z->id}", ['estado' => 'cerrada'])->assertStatus(422);
        $this->putJson("/mapa-red/api/cobertura-declarada/{$z->id}", ['color' => 'azul'])->assertStatus(422);
    }

    public function test_unir_guarda_el_contorno_en_la_primera_y_borra_en_suave_las_demas(): void
    {
        $a = $this->zona(['nombre' => 'Zona A', 'origen_region_id' => 999001]);
        $b = $this->zona(['nombre' => 'Zona B', 'origen_region_id' => 999002]);
        $this->actingAs($this->usuario(true));

        $partes = [
            [[20.0, -100.0], [20.0, -99.99], [20.01, -99.99]],
            [[21.0, -100.0], [21.0, -99.99], [21.01, -99.99]],
        ];
        $this->postJson('/mapa-red/api/cobertura-declarada/unir', ['ids' => [$a->id, $b->id], 'nombre' => 'Zona unida', 'polygon' => $partes])->assertOk();

        $a->refresh();
        $this->assertSame('Zona unida', $a->nombre);
        $this->assertSame('MultiPolygon', $a->toGeoJsonFeature()['geometry']['type']);
        $this->assertSoftDeleted('mapared_coverage_areas', ['id' => $b->id]);
        $this->assertSame(999002, MapaRedCoverageArea::withTrashed()->find($b->id)->origen_region_id, 'conserva su origen');

        $this->postJson('/mapa-red/api/cobertura-declarada/unir', ['ids' => [$a->id], 'polygon' => $partes])->assertStatus(422);
    }
}
