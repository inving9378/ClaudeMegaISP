<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #4074 — importación CSV/GeoJSON de sectores inalámbricos (preview y commit). Datos inventados
 * dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test), nunca el directorio.
 */
class SectoresImportacionApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $usuario = User::forceCreate([
            'name' => 'Prueba import sectores',
            'login_user' => "prueba_impsec_{$n}",
            'email' => "prueba_impsec_{$n}@sistema.local",
            'estado' => 'activo',
        ]);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }

    private function archivo(string $nombre, string $contenido): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private function csv(): UploadedFile
    {
        return $this->archivo('sectores.csv', implode("\n", [
            'nombre,lat,lng,azimut,apertura,alcance,altura',
            'PRUEBA-A,19.4,-99.1,90,60,1500,25',
            'PRUEBA-B,19.5,-99.2,400,60,1500,',
        ]));
    }

    private function geojson(): UploadedFile
    {
        return $this->archivo('sectores.geojson', json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                ['type' => 'Feature', 'properties' => ['name' => 'PRUEBA-G', 'azimut' => 180, 'apertura' => 90, 'alcance' => 2000],
                    'geometry' => ['type' => 'Point', 'coordinates' => [-99.3, 19.6]]],
                ['type' => 'Feature', 'properties' => ['name' => 'PRUEBA-LINEA'],
                    'geometry' => ['type' => 'LineString', 'coordinates' => [[-99.3, 19.6], [-99.31, 19.61]]]],
            ],
        ]));
    }

    public function test_preview_csv_clasifica_validos_y_con_error_sin_escribir(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $r = $this->post('/mapa-red/api/sectores/import/csv/preview', ['file' => $this->csv()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('resumen.total', 2)
            ->assertJsonPath('resumen.validos', 1)
            ->assertJsonPath('resumen.con_error', 1)
            ->assertJsonPath('items.0.azimut_grados', 90)
            ->assertJsonPath('items.0.alcance_metros', 1500);

        $this->assertNotEmpty($r->json('items.1.errores'));
        $this->assertDatabaseMissing('mapared_sectores_inalambricos', ['nombre' => 'PRUEBA-A']);
    }

    public function test_preview_geojson_marca_no_soportados(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->post('/mapa-red/api/sectores/import/geojson/preview', ['file' => $this->geojson()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('resumen.total', 2)
            ->assertJsonPath('resumen.validos', 1)
            ->assertJsonPath('resumen.no_soportados', 1)
            ->assertJsonPath('items.0.nombre', 'PRUEBA-G')
            ->assertJsonPath('items.0.alcance_metros', 2000);
    }

    public function test_commit_crea_validos_y_omite_invalidos_y_marcados(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_sectores_manage']));

        $items = $this->post('/mapa-red/api/sectores/import/csv/preview', ['file' => $this->csv()], ['Accept' => 'application/json'])
            ->json('items');
        $items[] = array_merge($items[0], ['nombre' => 'PRUEBA-OMITIDO', 'omitir' => true]);

        $this->postJson('/mapa-red/api/sectores/import/commit', ['items' => $items])
            ->assertOk()
            ->assertJsonPath('creados', 1)
            ->assertJsonCount(2, 'omitidos')
            ->assertJsonPath('omitidos.0.motivo', 'datos_invalidos')
            ->assertJsonPath('omitidos.1.motivo', 'omitido_por_usuario');

        $this->assertDatabaseHas('mapared_sectores_inalambricos', ['nombre' => 'PRUEBA-A', 'alcance_metros' => 1500]);
        $this->assertDatabaseMissing('mapared_sectores_inalambricos', ['nombre' => 'PRUEBA-OMITIDO']);
    }

    public function test_commit_sin_permiso_de_escritura_da_403(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->postJson('/mapa-red/api/sectores/import/commit', ['items' => []])->assertStatus(403);
    }
}
