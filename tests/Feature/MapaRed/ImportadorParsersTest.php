<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #3777 — importador KML, GeoJSON y CSV: el preview no escribe, el commit crea las capas
 * y los archivos vacíos o mal formados se rechazan. Datos inventados dentro de una transacción.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class ImportadorParsersTest extends TestCase
{
    use DatabaseTransactions;

    private const BASE = '/mapa-red/api/import';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate([
            'name' => 'Prueba import parsers', 'login_user' => 'prueba_import_parsers',
            'email' => 'prueba_import_parsers@sistema.local', 'estado' => 'activo',
        ]);
        $u->assignRole(Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']));
        $this->actingAs($u);
    }

    private function kml(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prueba.kml',
            '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>'
            .'<Placemark><name>PRUEBA3777-KML-A</name><Point><coordinates>-99.31,19.31,0</coordinates></Point></Placemark>'
            .'<Placemark><name>PRUEBA3777-KML-B</name><LineString><coordinates>-99.31,19.31,0 -99.32,19.32,0</coordinates></LineString></Placemark>'
            .'</Document></kml>');
    }

    private function geojson(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prueba.geojson', json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                ['type' => 'Feature', 'properties' => ['name' => 'PRUEBA3777-GEO-A'],
                    'geometry' => ['type' => 'Point', 'coordinates' => [-99.41, 19.41]]],
                ['type' => 'Feature', 'properties' => ['name' => 'PRUEBA3777-GEO-B'],
                    'geometry' => ['type' => 'LineString', 'coordinates' => [[-99.41, 19.41], [-99.42, 19.42]]]],
            ],
        ]));
    }

    private function csv(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prueba.csv',
            "nombre,lat,lng\nPRUEBA3777-CSV-A,19.51,-99.51\nPRUEBA3777-CSV-B,19.52,-99.52\n");
    }

    private function cuantas(): int
    {
        return DB::table('mapared_layers')->where('data', 'like', '%PRUEBA3777-%')->count();
    }

    public static function formatos(): array
    {
        return [
            'kml' => ['kml', 'kml'],
            'geojson' => ['geojson', 'geojson'],
            'csv' => ['csv', 'csv'],
        ];
    }

    /** @dataProvider formatos */
    public function test_preview_no_escribe_y_commit_crea_las_capas(string $ruta, string $metodo): void
    {
        $previa = $this->post(self::BASE."/{$ruta}/preview", ['file' => $this->{$metodo}()])->assertOk();
        $this->assertCount(2, $previa->json('items'));
        $this->assertSame(2, $previa->json('resumen.total'));
        $this->assertSame(0, $this->cuantas(), 'El preview no debe escribir');

        $this->postJson(self::BASE."/{$ruta}/commit", ['items' => $previa->json('items')])
            ->assertOk()->assertJsonPath('creados', 2);
        $this->assertSame(2, $this->cuantas());
    }

    public function test_archivos_vacios_o_mal_formados_se_rechazan_sin_escribir(): void
    {
        $vacio = fn (string $n) => UploadedFile::fake()->createWithContent($n, '');

        $this->post(self::BASE.'/geojson/preview', ['file' => $vacio('v.geojson')])->assertStatus(400)->assertJsonStructure(['error']);
        $this->post(self::BASE.'/geojson/preview', ['file' => UploadedFile::fake()->createWithContent('m.geojson', '{no es json')])
            ->assertStatus(400)->assertJsonStructure(['error']);
        $this->post(self::BASE.'/csv/preview', ['file' => $vacio('v.csv')])->assertStatus(400)->assertJsonStructure(['error']);
        $this->post(self::BASE.'/csv/preview', ['file' => UploadedFile::fake()->createWithContent('s.csv', "a,b\n1,2\n")])
            ->assertStatus(400)->assertJsonStructure(['error']);
        $this->post(self::BASE.'/kml/preview', ['file' => UploadedFile::fake()->createWithContent('x.txt', 'hola')])
            ->assertStatus(400)->assertJsonStructure(['error']);

        // Commit sin items: validación del controlador.
        $this->postJson(self::BASE.'/kml/commit', [])->assertStatus(422);
        $this->assertSame(0, $this->cuantas());
    }

    public function test_csv_con_coordenadas_invalidas_devuelve_422_con_errores(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('malo.csv', "nombre,lat,lng\nPRUEBA3777-CSV-X,abc,-99.5\n");
        $this->post(self::BASE.'/csv/preview', ['file' => $archivo])
            ->assertStatus(422)->assertJsonStructure(['errores']);
        $this->assertSame(0, $this->cuantas());
    }
}
