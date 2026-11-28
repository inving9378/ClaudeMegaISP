<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\ImportadorRedService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2240 — la importación KML/KMZ/GeoJSON omite lo que no tiene la forma de su tipo, dice el motivo e importa el resto.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ImportacionFormaCoordenadasTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate([
            'name' => 'Prueba import coords', 'login_user' => 'prueba_import_coords',
            'email' => 'prueba_import_coords@sistema.local', 'estado' => 'activo',
        ]);
        $u->assignRole(Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']));
        $this->actingAs($u);
    }

    private function kml(array $placemarks): UploadedFile
    {
        $xml = '';
        foreach ($placemarks as $nombre => $geometria) {
            $xml .= "<Placemark><name>{$nombre}</name>{$geometria}</Placemark>";
        }

        return UploadedFile::fake()->createWithContent('prueba.kml',
            '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2">'
            ."<Document><name>PRUEBA-IMPORT</name>{$xml}</Document></kml>");
    }

    private function archivoMixto(): UploadedFile
    {
        return $this->kml([
            'PRUEBA-PUNTO' => '<Point><coordinates>-99.1,19.1,0</coordinates></Point>',
            'PRUEBA-LINEA' => "<LineString><coordinates>-99.1,19.1,0\n-99.2,19.2,0</coordinates></LineString>",
            'PRUEBA-CORTA' => '<LineString><coordinates>-99.1,19.1,0</coordinates></LineString>',
            'PRUEBA-FUERA' => '<Point><coordinates>-99.1,119.1,0</coordinates></Point>',
            'PRUEBA-MULTI' => '<MultiGeometry><Point><coordinates>-99.1,19.1,0</coordinates></Point></MultiGeometry>',
        ]);
    }

    private function nombresGuardados(): array
    {
        return DB::table('mapared_layers')->where('data', 'like', '%PRUEBA-%')->orderBy('id')->get()
            ->map(fn ($f) => json_decode($f->data, true)['name'])->all();
    }

    public function test_cargar_kmz_importa_lo_valido_y_devuelve_los_omitidos_con_motivo(): void
    {
        $respuesta = $this->post('/mapa-red/api/kmz', ['file' => $this->archivoMixto()])
            ->assertOk()->assertJsonPath('success', true);

        $this->assertSame(['PRUEBA-PUNTO', 'PRUEBA-LINEA'], $this->nombresGuardados());
        $omitidos = collect($respuesta->json('omitidos'))->pluck('motivo', 'nombre');
        $this->assertSame(['PRUEBA-CORTA', 'PRUEBA-FUERA', 'PRUEBA-MULTI'], $omitidos->keys()->all());
        $this->assertStringContainsString('al menos 2 puntos', $omitidos['PRUEBA-CORTA']);
        $this->assertStringContainsString('ubicación del punto', $omitidos['PRUEBA-FUERA']);
    }

    public function test_cargar_kmz_sin_ningun_elemento_valido_no_falla(): void
    {
        $this->post('/mapa-red/api/kmz', ['file' => $this->kml([
            'PRUEBA-CORTA' => '<LineString><coordinates>-99.1,19.1,0</coordinates></LineString>',
        ])])->assertOk()->assertJsonPath('success', true)->assertJsonCount(1, 'omitidos');

        $this->assertSame([], $this->nombresGuardados());
    }

    public function test_importador_marca_el_motivo_en_la_previsualizacion_y_no_lo_inserta(): void
    {
        $previa = $this->post('/mapa-red/api/import/kml/preview', ['file' => $this->archivoMixto()])->assertOk();
        $items = collect($previa->json('items'))->keyBy('nombre');
        $this->assertFalse($items['PRUEBA-CORTA']['soportado']);
        $this->assertStringContainsString('al menos 2 puntos', $items['PRUEBA-CORTA']['motivo']);
        $this->assertTrue($items['PRUEBA-LINEA']['soportado']);

        // Aunque el cliente lo mande como soportado, la confirmación vuelve a revisar la forma.
        $forzados = $items->values()->map(fn ($i) => ['soportado' => true, 'omitir' => false, 'forzar_duplicado' => true] + $i)
            ->filter(fn ($i) => $i['nombre'] !== 'PRUEBA-MULTI')->values()->all();
        $reporte = $this->postJson('/mapa-red/api/import/kml/commit', ['items' => $forzados])
            ->assertOk()->assertJsonPath('creados', 2);
        $this->assertSame(['forma_invalida', 'forma_invalida'], array_column($reporte->json('omitidos'), 'motivo'));
        $this->assertSame(['PRUEBA-PUNTO', 'PRUEBA-LINEA'], $this->nombresGuardados());
    }

    public function test_geojson_con_linea_de_un_punto_se_omite_con_motivo(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'geo');
        file_put_contents($ruta, json_encode(['type' => 'Feature', 'properties' => ['name' => 'PRUEBA-GEO'],
            'geometry' => ['type' => 'LineString', 'coordinates' => [[-99.1, 19.1]]]]));
        $servicio = app(ImportadorRedService::class);
        $items = $servicio->previsualizarGeoJson($ruta)['items'];
        unlink($ruta);

        $reporte = $servicio->confirmar($items, null);
        $this->assertSame(0, $reporte['creados']);
        $this->assertSame('forma_invalida', $reporte['omitidos'][0]['motivo']);
        $this->assertStringContainsString('al menos 2 puntos', $reporte['omitidos'][0]['detalle']);
    }
}
