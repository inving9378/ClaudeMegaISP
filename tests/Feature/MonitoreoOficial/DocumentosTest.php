<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Jobs\AnalyzeCaseDocumentJob;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCaseDocument;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringSource;
use App\Modules\Addons\MonitoreoOficial\Services\CaseDocumentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Subida, descarga y eliminación de documentos de un expediente (#3833).
 * Disco 'local' falso y cola falsa; datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class DocumentosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private MonitoringCase $expediente;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();

        $fuente = MonitoringSource::create([
            'authority' => 'AUTORIDAD-PRUEBA', 'name' => 'Fuente sintética ' . Str::random(5),
            'source_type' => 'manual_pdf', 'status' => 'disponible',
        ]);
        $this->expediente = MonitoringCase::create([
            'source_id' => $fuente->id, 'name' => 'Expediente sintético ' . Str::random(5),
            'authority' => 'AUTORIDAD-PRUEBA', 'case_number' => 'EXP-' . Str::random(6),
        ]);
    }

    private function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function pdf(string $nombre = 'oficio.pdf', string $cuerpo = 'uno'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\n% {$cuerpo}\n%%EOF\n");
    }

    private function rutaSubir(): string
    {
        return "/monitoreo-oficial/expedientes/{$this->expediente->id}/documentos";
    }

    public function test_pdf_nuevo_se_guarda_encola_analisis_y_mueve_last_change_at(): void
    {
        $u = $this->usuario(['monitoring.manage_cases']);
        $this->assertNull($this->expediente->last_change_at);

        $this->actingAs($u)->post($this->rutaSubir(), ['documento' => $this->pdf(), 'notes' => 'nota'])
            ->assertRedirect();

        $doc = MonitoringCaseDocument::where('case_id', $this->expediente->id)->firstOrFail();
        Storage::disk('local')->assertExists($doc->stored_path);
        $this->assertSame('oficio.pdf', $doc->original_filename);
        $this->assertSame($u->id, (int) $doc->uploaded_by);
        $this->assertNotNull($this->expediente->fresh()->last_change_at);
        Queue::assertPushed(AnalyzeCaseDocumentJob::class, 1);
    }

    public function test_mismo_pdf_queda_en_historial_sin_encolar_ni_mover_last_change_at(): void
    {
        $service = app(CaseDocumentService::class);
        $service->subir($this->expediente, $this->pdf('a.pdf'), null);
        $this->expediente->update(['last_change_at' => '2020-01-01 00:00:00']);

        $r = $service->subir($this->expediente->fresh(), $this->pdf('b.pdf'), null);

        $this->assertTrue($r['es_identico_al_anterior']);
        $this->assertSame(2, MonitoringCaseDocument::where('case_id', $this->expediente->id)->count());
        $this->assertSame('2020-01-01', $this->expediente->fresh()->last_change_at->format('Y-m-d'));
        Queue::assertPushed(AnalyzeCaseDocumentJob::class, 1);
    }

    public function test_pdf_distinto_si_cuenta_como_cambio(): void
    {
        $service = app(CaseDocumentService::class);
        $service->subir($this->expediente, $this->pdf('a.pdf', 'uno'), null);
        $r = $service->subir($this->expediente->fresh(), $this->pdf('b.pdf', 'dos'), null);

        $this->assertFalse($r['es_identico_al_anterior']);
        Queue::assertPushed(AnalyzeCaseDocumentJob::class, 2);
    }

    public function test_no_pdf_y_mayor_a_15_mb_se_rechazan(): void
    {
        $u = $this->usuario(['monitoring.manage_cases']);

        $this->actingAs($u)->post($this->rutaSubir(), ['documento' => UploadedFile::fake()->createWithContent('x.txt', 'hola')])
            ->assertSessionHasErrors('documento');
        $this->actingAs($u)->post($this->rutaSubir(), ['documento' => UploadedFile::fake()->create('grande.pdf', 15361, 'application/pdf')])
            ->assertSessionHasErrors('documento');

        $this->assertSame(0, MonitoringCaseDocument::where('case_id', $this->expediente->id)->count());
        Queue::assertNothingPushed();
    }

    public function test_subir_exige_permiso_de_gestion(): void
    {
        $u = $this->usuario(['monitoring.view']);
        $this->actingAs($u)->post($this->rutaSubir(), ['documento' => $this->pdf()])->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_descargar_devuelve_el_archivo_y_404_si_falta_en_disco(): void
    {
        $doc = app(CaseDocumentService::class)->subir($this->expediente, $this->pdf(), null)['document'];
        $u = $this->usuario(['monitoring.view']);

        $this->actingAs($u)->get("/monitoreo-oficial/documentos/{$doc->id}/descargar")
            ->assertOk()->assertDownload('oficio.pdf');

        Storage::disk('local')->delete($doc->stored_path);
        $this->actingAs($u)->get("/monitoreo-oficial/documentos/{$doc->id}/descargar")->assertNotFound();
    }

    public function test_eliminar_borra_registro_y_archivo_y_exige_permiso(): void
    {
        $doc = app(CaseDocumentService::class)->subir($this->expediente, $this->pdf(), null)['document'];

        $this->actingAs($this->usuario(['monitoring.view']))
            ->delete("/monitoreo-oficial/documentos/{$doc->id}")->assertForbidden();
        Storage::disk('local')->assertExists($doc->stored_path);

        $this->actingAs($this->usuario(['monitoring.manage_cases']))
            ->delete("/monitoreo-oficial/documentos/{$doc->id}")->assertRedirect();
        Storage::disk('local')->assertMissing($doc->stored_path);
        $this->assertNull(MonitoringCaseDocument::find($doc->id));
    }
}
