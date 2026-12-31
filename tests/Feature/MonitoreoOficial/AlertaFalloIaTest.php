<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Jobs\AnalyzeCaseDocumentJob;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCaseDocument;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringSource;
use App\Modules\Addons\MonitoreoOficial\Services\CaseChangeNotificationService;
use App\Modules\Addons\MonitoreoOficial\Services\DocumentAnalysisService;
use App\Notifications\StandardNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** Alerta de campana cuando el análisis con IA falla. IA simulada; datos inventados. */
class AlertaFalloIaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function escenario(): array
    {
        $u = new User();
        $u->forceFill([
            'name' => 'Subidor', 'login_user' => 'sub' . Str::random(6),
            'email' => 'sub' . Str::random(6) . '@ejemplo.invalid', 'password' => bcrypt('x'),
        ])->save();
        $fuente = MonitoringSource::create([
            'authority' => 'AUTORIDAD-PRUEBA', 'name' => 'Fuente ' . Str::random(5),
            'source_type' => 'manual_pdf', 'status' => 'disponible',
        ]);
        $caso = MonitoringCase::create([
            'source_id' => $fuente->id, 'name' => 'Expediente ' . Str::random(5),
            'authority' => 'AUTORIDAD-PRUEBA', 'case_number' => 'EXP-' . Str::random(6),
        ]);
        $doc = MonitoringCaseDocument::create([
            'case_id' => $caso->id, 'original_filename' => 'oficio.pdf', 'stored_path' => 'x/oficio.pdf',
            'file_hash' => Str::random(40), 'file_size' => 10, 'mime_type' => 'application/pdf',
            'uploaded_by' => $u->id,
        ]);
        return [$doc, $u];
    }

    private function simular(array $resultado): void
    {
        $this->app->instance(DocumentAnalysisService::class, new class($resultado) extends DocumentAnalysisService {
            public function __construct(private array $r) {}
            public function analizar($documento, $anterior): array { return $this->r; }
        });
    }

    public function test_si_la_ia_falla_avisa_por_campana_a_quien_subio(): void
    {
        Notification::fake();
        [$doc, $u] = $this->escenario();
        $this->simular(['ok' => false, 'resumen' => null, 'que_cambio' => null, 'cambio_relevante' => false, 'error' => 'IA caída']);

        (new AnalyzeCaseDocumentJob($doc->id))->handle(app(DocumentAnalysisService::class), app(CaseChangeNotificationService::class));

        $this->assertSame('IA caída', $doc->fresh()->ai_error);
        Notification::assertSentToTimes($u, StandardNotification::class, 1);
    }

    public function test_si_la_ia_funciona_sin_cambio_no_avisa(): void
    {
        Notification::fake();
        [$doc, $u] = $this->escenario();
        $this->simular(['ok' => true, 'resumen' => 'ok', 'que_cambio' => '', 'cambio_relevante' => false, 'error' => null]);

        (new AnalyzeCaseDocumentJob($doc->id))->handle(app(DocumentAnalysisService::class), app(CaseChangeNotificationService::class));

        Notification::assertNothingSent();
    }
}
