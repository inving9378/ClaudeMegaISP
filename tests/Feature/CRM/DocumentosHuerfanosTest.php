<?php

namespace Tests\Feature\CRM;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use App\Modules\Core\CRM\Support\CrmOrphanDocumentDetector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3720: reporte de documentos CRM huérfanos (detector + index/data/csv).
 * Se salta check_route_permission a propósito: se prueba el reporte, no el permiso.
 * Decisión: el detector resuelve con storage_path() (no con el disco Storage), así que Storage::fake
 * no lo afecta; se crean archivos reales en una carpeta única de storage/app/public y se borran al final.
 * Datos sintéticos en megaisp_test; DatabaseTransactions: nada queda escrito en la BD.
 * Ejecutar: php artisan test tests/Feature/CRM/DocumentosHuerfanosTest.php
 */
class DocumentosHuerfanosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $carpeta;

    private string $marca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->marca = 'Sintetico' . implode('', array_map(fn () => chr(random_int(97, 122)), range(1, 10)));
        $this->carpeta = 'prueba-huerfanos-' . uniqid();
        $this->actingAs(User::forceCreate([
            'name' => 'Prueba huerfanos',
            'login_user' => 'prueba_huerfanos_' . uniqid(),
            'estado' => 'activo',
        ]));
    }

    protected function tearDown(): void
    {
        if (isset($this->carpeta)) {
            $dir = storage_path('app/public/' . $this->carpeta);
            foreach (glob($dir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
        parent::tearDown();
    }

    private function crearDocumento(string $titulo, ?string $archivo, bool $existeEnDisco): int
    {
        $crmId = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        $docId = DB::table('document_crms')->insertGetId([
            'crm_id' => $crmId, 'title' => $this->marca . ' ' . $titulo, 'description' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($archivo !== null) {
            $rel = $this->carpeta . '/' . $archivo;
            if ($existeEnDisco) {
                @mkdir(storage_path('app/public/' . $this->carpeta), 0775, true);
                file_put_contents(storage_path('app/public/' . $rel), 'contenido sintetico');
            }
            DB::table('files')->insert([
                'name' => $archivo, 'type' => 'text/plain', 'path' => '/storage/' . $rel, 'size' => 19,
                'fileable_id' => $docId, 'fileable_type' => 'App\\Models\\DocumentCrm',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $docId;
    }

    private function idsPropios(iterable $filas): array
    {
        $ids = [];
        foreach ($filas as $f) {
            $f = (object) $f;
            if (str_starts_with((string) $f->title, $this->marca)) {
                $ids[] = (int) $f->id;
            }
        }
        sort($ids);

        return $ids;
    }

    public function test_detector_lista_sin_archivo_y_omite_el_que_si_existe(): void
    {
        $sinFila = $this->crearDocumento('sin-fila', null, false);
        $sinDisco = $this->crearDocumento('sin-disco', 'falta.txt', false);
        $sano = $this->crearDocumento('sano', 'esta.txt', true);

        $ids = $this->idsPropios(CrmOrphanDocumentDetector::detect(100000));

        $this->assertContains($sinFila, $ids);
        $this->assertContains($sinDisco, $ids);
        $this->assertNotContains($sano, $ids);
    }

    public function test_data_devuelve_los_huerfanos_y_filtra_por_texto(): void
    {
        $huerfano = $this->crearDocumento('perdido', 'falta.txt', false);
        $sano = $this->crearDocumento('sano', 'esta.txt', true);

        $resp = $this->getJson('/crm/documentos-huerfanos/data?q=' . urlencode($this->marca . ' perdido'));
        $resp->assertOk();
        $ids = $this->idsPropios($resp->json('data'));

        $this->assertSame([$huerfano], $ids);
        $this->assertNotContains($sano, $ids);
    }

    public function test_index_responde(): void
    {
        $this->get('/crm/documentos-huerfanos')->assertOk();
    }

    public function test_csv_trae_encabezado_una_fila_por_huerfano_y_sin_ruta_absoluta(): void
    {
        $a = $this->crearDocumento('csv-a', 'falta-a.txt', false);
        $b = $this->crearDocumento('csv-b', null, false);
        $this->crearDocumento('csv-sano', 'esta.txt', true);

        $resp = $this->get('/crm/documentos-huerfanos/csv?q=' . urlencode($this->marca));
        $resp->assertOk();
        $this->assertStringContainsString('text/csv', $resp->headers->get('Content-Type'));
        $csv = $resp->streamedContent();

        $lineas = array_values(array_filter(array_map('trim', explode("\n", $csv))));
        $this->assertSame('id,crm_id,title,motivo,created_at', $lineas[0]);
        $this->assertCount(2, array_slice($lineas, 1), 'una fila por huérfano propio');
        $this->assertStringContainsString((string) $a, $csv);
        $this->assertStringContainsString((string) $b, $csv);
        $this->assertStringNotContainsString(storage_path(), $csv);
        $this->assertStringNotContainsString(base_path(), $csv);
    }
}
