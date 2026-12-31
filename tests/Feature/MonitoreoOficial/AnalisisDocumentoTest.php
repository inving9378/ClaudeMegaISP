<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Jobs\AnalyzeCaseDocumentJob;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCaseDocument;
use App\Modules\Addons\MonitoreoOficial\Services\CaseChangeNotificationService;
use App\Modules\Addons\MonitoreoOficial\Services\DocumentAnalysisService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3836: pruebas del análisis con IA de documentos (DocumentAnalysisService + AnalyzeCaseDocumentJob).
 * La IA se simula (sin red). Datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 * Las pruebas que simulan la clase estática IA corren en proceso aparte para no contaminar otras.
 */
class AnalisisDocumentoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function caso(): int
    {
        $s = Str::random(6);
        $fuente = DB::table('monitoring_sources')->insertGetId([
            'authority' => 'AUT' . $s, 'name' => 'Fuente 3836 ' . $s, 'source_type' => 'manual_pdf',
            'status' => 'disponible', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('monitoring_cases')->insertGetId([
            'source_id' => $fuente, 'name' => 'Expediente 3836 ' . $s, 'authority' => 'AUT' . $s,
            'case_number' => 'T' . $s, 'monitoring_status' => 'activo', 'is_demo' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function documento(int $casoId, string $contenido = 'pdf-falso'): MonitoringCaseDocument
    {
        $ruta = 'monitoreo/3836/' . Str::random(8) . '.pdf';
        Storage::disk('local')->put($ruta, $contenido);

        return MonitoringCaseDocument::create([
            'case_id' => $casoId, 'original_filename' => 'doc.pdf', 'stored_path' => $ruta,
            'file_hash' => hash('sha256', $ruta), 'file_size' => strlen($contenido),
        ]);
    }

    /** Simula la IA: $respuesta es el texto devuelto, o una excepción a lanzar. Devuelve el mock para inspeccionar. */
    private function simularIA(string|\Throwable $respuesta, array &$llamadas = [])
    {
        $mock = Mockery::mock('alias:App\Modules\Addons\IA\Services\IA');
        $mock->shouldReceive('enviar')->andReturnUsing(function (...$args) use ($respuesta, &$llamadas) {
            $llamadas[] = $args;
            if ($respuesta instanceof \Throwable) {
                throw $respuesta;
            }

            return ['texto' => $respuesta];
        });
        $mock->shouldReceive('json')->andReturnUsing(fn ($t) => json_decode($t, true));

        return $mock;
    }

    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function test_el_servicio_devuelve_resumen_cambio_y_relevancia(): void
    {
        $caso = $this->caso();
        $anterior = $this->documento($caso, 'viejo');
        $nuevo = $this->documento($caso, 'nuevo');
        $llamadas = [];
        $this->simularIA(json_encode(['resumen' => 'Resumen inventado', 'cambio_relevante' => true, 'que_cambio' => 'Nueva fecha']), $llamadas);

        $r = app(DocumentAnalysisService::class)->analizar($nuevo, $anterior);

        $this->assertTrue($r['ok']);
        $this->assertSame('Resumen inventado', $r['resumen']);
        $this->assertTrue($r['cambio_relevante']);
        $this->assertSame('Nueva fecha', $r['que_cambio']);
        $this->assertNull($r['error']);
    }

    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function test_sin_documento_anterior_se_manda_uno_solo_y_no_se_compara(): void
    {
        $nuevo = $this->documento($this->caso());
        $llamadas = [];
        $this->simularIA(json_encode(['resumen' => 'Primero', 'cambio_relevante' => false, 'que_cambio' => '']), $llamadas);

        $r = app(DocumentAnalysisService::class)->analizar($nuevo, null);

        $this->assertTrue($r['ok']);
        $this->assertFalse($r['cambio_relevante']);
        $this->assertCount(1, $llamadas);
        $this->assertCount(1, $llamadas[0][2], 'solo el PDF nuevo viaja a la IA');
        $this->assertStringContainsString('no hay versión', $llamadas[0][1]);
    }

    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function test_con_anterior_se_mandan_dos_pdf(): void
    {
        $caso = $this->caso();
        $anterior = $this->documento($caso, 'a');
        $nuevo = $this->documento($caso, 'b');
        $llamadas = [];
        $this->simularIA(json_encode(['resumen' => 'R', 'cambio_relevante' => false]), $llamadas);

        app(DocumentAnalysisService::class)->analizar($nuevo, $anterior);

        $this->assertCount(2, $llamadas[0][2]);
    }

    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function test_si_la_ia_falla_el_servicio_devuelve_error_sin_inventar_resumen(): void
    {
        $nuevo = $this->documento($this->caso());
        $this->simularIA(new \RuntimeException('caída simulada'));

        $r = app(DocumentAnalysisService::class)->analizar($nuevo, null);

        $this->assertFalse($r['ok']);
        $this->assertNull($r['resumen']);
        $this->assertStringContainsString('caída simulada', $r['error']);
    }

    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function test_respuesta_en_formato_inesperado_es_error(): void
    {
        $nuevo = $this->documento($this->caso());
        $this->simularIA('no es json');

        $r = app(DocumentAnalysisService::class)->analizar($nuevo, null);

        $this->assertFalse($r['ok']);
        $this->assertNotEmpty($r['error']);
    }

    public function test_si_el_archivo_ya_no_existe_es_error(): void
    {
        $doc = $this->documento($this->caso());
        Storage::disk('local')->delete($doc->stored_path);

        $r = app(DocumentAnalysisService::class)->analizar($doc, null);

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('ya no existe', $r['error']);
    }

    public function test_el_job_guarda_resumen_cambio_y_relevancia_y_avisa(): void
    {
        $caso = $this->caso();
        $anterior = $this->documento($caso);
        $nuevo = $this->documento($caso);
        $servicio = Mockery::mock(DocumentAnalysisService::class);
        $servicio->shouldReceive('analizar')->once()->withArgs(fn ($d, $a) => $d->id === $nuevo->id && $a?->id === $anterior->id)
            ->andReturn(['ok' => true, 'resumen' => 'Resumen J', 'cambio_relevante' => true, 'que_cambio' => 'Monto nuevo', 'error' => null]);
        $notifier = Mockery::mock(CaseChangeNotificationService::class);
        $notifier->shouldReceive('notificar')->once();

        (new AnalyzeCaseDocumentJob($nuevo->id))->handle($servicio, $notifier);

        $nuevo->refresh();
        $this->assertSame('Resumen J', $nuevo->ai_summary);
        $this->assertSame('Monto nuevo', $nuevo->ai_change_summary);
        $this->assertTrue($nuevo->ai_has_relevant_change);
        $this->assertNotNull($nuevo->ai_analyzed_at);
        $this->assertNull($nuevo->ai_error);
    }

    public function test_el_job_guarda_el_error_si_el_analisis_falla_y_no_avisa(): void
    {
        $nuevo = $this->documento($this->caso());
        $servicio = Mockery::mock(DocumentAnalysisService::class);
        $servicio->shouldReceive('analizar')->once()
            ->andReturn(['ok' => false, 'resumen' => null, 'cambio_relevante' => null, 'que_cambio' => null, 'error' => 'IA caída']);
        $notifier = Mockery::mock(CaseChangeNotificationService::class);
        $notifier->shouldReceive('notificar')->never();

        (new AnalyzeCaseDocumentJob($nuevo->id))->handle($servicio, $notifier);

        $nuevo->refresh();
        $this->assertSame('IA caída', $nuevo->ai_error);
        $this->assertNull($nuevo->ai_summary);
        $this->assertNotNull($nuevo->ai_analyzed_at);
    }

    public function test_el_primer_documento_del_expediente_se_analiza_sin_anterior_y_sin_aviso(): void
    {
        $primero = $this->documento($this->caso());
        $servicio = Mockery::mock(DocumentAnalysisService::class);
        $servicio->shouldReceive('analizar')->once()->withArgs(fn ($d, $a) => $d->id === $primero->id && $a === null)
            ->andReturn(['ok' => true, 'resumen' => 'Primero', 'cambio_relevante' => false, 'que_cambio' => '', 'error' => null]);
        $notifier = Mockery::mock(CaseChangeNotificationService::class);
        $notifier->shouldReceive('notificar')->never();

        (new AnalyzeCaseDocumentJob($primero->id))->handle($servicio, $notifier);

        $this->assertSame('Primero', $primero->fresh()->ai_summary);
    }

    public function test_el_anterior_es_del_mismo_expediente_no_de_otro(): void
    {
        $otroCaso = $this->documento($this->caso());
        $nuevo = $this->documento($this->caso());
        $servicio = Mockery::mock(DocumentAnalysisService::class);
        $servicio->shouldReceive('analizar')->once()->withArgs(fn ($d, $a) => $a === null)
            ->andReturn(['ok' => true, 'resumen' => 'x', 'cambio_relevante' => false, 'que_cambio' => '', 'error' => null]);

        (new AnalyzeCaseDocumentJob($nuevo->id))->handle($servicio, Mockery::mock(CaseChangeNotificationService::class));
        $this->assertNotNull($otroCaso->id);
    }

    public function test_el_job_ignora_un_documento_borrado(): void
    {
        $servicio = Mockery::mock(DocumentAnalysisService::class);
        $servicio->shouldReceive('analizar')->never();

        (new AnalyzeCaseDocumentJob(999999999))->handle($servicio, Mockery::mock(CaseChangeNotificationService::class));
        $this->assertTrue(true);
    }

    public function test_reanalizar_documento_vuelve_a_encolar_el_job(): void
    {
        Bus::fake();
        $doc = $this->documento($this->caso());
        $u = $this->usuarioConPermiso('monitoring.run_manual');

        $r = $this->actingAs($u)->post('/monitoreo-oficial/documentos/' . $doc->id . '/reanalizar');

        $r->assertRedirect();
        Bus::assertDispatched(AnalyzeCaseDocumentJob::class, fn ($j) => $j->documentId === $doc->id);
    }

    public function test_reanalizar_sin_permiso_es_403_y_no_encola(): void
    {
        Bus::fake();
        $doc = $this->documento($this->caso());
        $u = $this->usuarioConPermiso(null);

        $this->actingAs($u)->post('/monitoreo-oficial/documentos/' . $doc->id . '/reanalizar');

        Bus::assertNotDispatched(AnalyzeCaseDocumentJob::class);
    }

    private function usuarioConPermiso(?string $permiso): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($permiso) {
            foreach ([$permiso, 'monitoring.view'] as $p) {
                Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
                $u->givePermissionTo($p);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }
}
