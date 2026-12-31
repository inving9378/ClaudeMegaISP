<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Mail\StandardMail;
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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Avisos de cambio (Fase 6): CaseChangeNotificationService + la compuerta del job
 * que decide si se avisa. Campana, correo y WhatsApp simulados; datos inventados.
 * Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class AvisosCambioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private MonitoringSource $fuente;

    protected function setUp(): void
    {
        parent::setUp();
        // Proveedor de WhatsApp apuntando a un host inventado; todo se simula con Http::fake.
        \App\Models\Marketing\Setting::updateOrCreate(
            ['company_id' => 1, 'key' => 'evolution_api_url'],
            ['value' => 'http://evolution.invalid', 'encrypted' => false, 'group' => 'prueba']
        );
        \App\Models\Marketing\Setting::updateOrCreate(
            ['company_id' => 1, 'key' => 'evolution_instance_name'],
            ['value' => 'instancia-prueba', 'encrypted' => false, 'group' => 'prueba']
        );
        $this->fuente = MonitoringSource::create([
            'authority' => 'AUTORIDAD-PRUEBA', 'name' => 'Fuente sintética ' . Str::random(5),
            'source_type' => 'manual_pdf', 'status' => 'disponible',
        ]);
    }

    private function usuario(string $tag): User
    {
        $u = new User();
        $u->forceFill([
            'name' => "Usuario {$tag}", 'login_user' => $tag . Str::random(6),
            'email' => $tag . Str::random(6) . '@ejemplo.invalid', 'password' => bcrypt('x'),
        ])->save();
        return $u;
    }

    /** @return array{0:MonitoringCaseDocument,1:User,2:User} documento, quien subió, quien creó */
    private function escenario(array $caso = []): array
    {
        $creador = $this->usuario('creador');
        $subidor = $this->usuario('subidor');
        $expediente = MonitoringCase::create(array_merge([
            'source_id' => $this->fuente->id, 'name' => 'Expediente sintético ' . Str::random(5),
            'authority' => 'AUTORIDAD-PRUEBA', 'case_number' => 'EXP-' . Str::random(6),
            'created_by' => $creador->id,
        ], $caso));
        $doc = MonitoringCaseDocument::create([
            'case_id' => $expediente->id, 'original_filename' => 'a.pdf', 'stored_path' => 'x/a.pdf',
            'file_hash' => Str::random(40), 'file_size' => 10, 'mime_type' => 'application/pdf',
            'uploaded_by' => $subidor->id, 'ai_change_summary' => 'Cambió el estatus legal.',
        ]);
        return [$doc->fresh(), $subidor, $creador];
    }

    public function test_campana_a_quien_subio_y_a_quien_creo_sin_configurar_nada(): void
    {
        Notification::fake();
        Mail::fake();
        Http::fake();
        [$doc, $subidor, $creador] = $this->escenario();

        app(CaseChangeNotificationService::class)->notificar($doc);

        Notification::assertSentTo($subidor, StandardNotification::class);
        Notification::assertSentTo($creador, StandardNotification::class);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Http::assertNothingSent();
    }

    public function test_si_subio_y_creo_la_misma_persona_recibe_una_sola_campana(): void
    {
        Notification::fake();
        [$doc, $subidor] = $this->escenario();
        $doc->case->update(['created_by' => $subidor->id]);

        app(CaseChangeNotificationService::class)->notificar($doc->fresh());

        Notification::assertSentToTimes($subidor, StandardNotification::class, 1);
    }

    public function test_correo_solo_con_notify_email(): void
    {
        Notification::fake();
        Mail::fake();
        Http::fake();
        [$doc] = $this->escenario(['notify_email' => 'avisos@ejemplo.invalid']);

        app(CaseChangeNotificationService::class)->notificar($doc);

        Mail::assertSent(StandardMail::class, fn ($m) => $m->hasTo('avisos@ejemplo.invalid'));
        Http::assertNothingSent();
    }

    public function test_whatsapp_solo_con_notify_whatsapp(): void
    {
        Notification::fake();
        Mail::fake();
        Http::fake(['*' => Http::response(['key' => ['id' => 'x']], 200)]);
        [$doc] = $this->escenario(['notify_whatsapp' => '5550000000']);

        app(CaseChangeNotificationService::class)->notificar($doc);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendText') && str_contains((string) ($r->data()['text'] ?? ''), 'Expediente sintético'));
        Mail::assertNothingSent();
    }

    public function test_un_canal_que_falla_no_impide_los_otros(): void
    {
        Notification::fake();
        Http::fake(['*' => Http::response(['error' => 'rechazado'], 400)]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp caído'));
        [$doc, $subidor, $creador] = $this->escenario([
            'notify_email' => 'avisos@ejemplo.invalid', 'notify_whatsapp' => '5550000000',
        ]);

        app(CaseChangeNotificationService::class)->notificar($doc);

        Notification::assertSentTo($subidor, StandardNotification::class);
        Notification::assertSentTo($creador, StandardNotification::class);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendText')); // WhatsApp se intentó pese a que el correo y su propio envío fallaron
    }

    private function correrJob(MonitoringCaseDocument $doc, array $resultado): void
    {
        $analisis = \Mockery::mock(DocumentAnalysisService::class);
        $analisis->shouldReceive('analizar')->andReturn(array_merge(
            ['ok' => true, 'resumen' => 'r', 'cambio_relevante' => false, 'que_cambio' => '', 'error' => null], $resultado
        ));
        (new AnalyzeCaseDocumentJob($doc->id))->handle($analisis, app(CaseChangeNotificationService::class));
    }

    public function test_solo_avisa_si_la_ia_marco_cambio_relevante(): void
    {
        Notification::fake();
        [$doc, $subidor] = $this->escenario();

        $this->correrJob($doc, ['cambio_relevante' => false]);
        Notification::assertNothingSent();

        // Un fallo de IA no avisa de "cambio" (sí avisa del fallo: ver AlertaFalloIaTest).
        $this->correrJob($doc, ['ok' => false, 'cambio_relevante' => true, 'error' => 'falló la IA']);
        Notification::assertSentToTimes($subidor, StandardNotification::class, 1);

        $this->correrJob($doc, ['cambio_relevante' => true, 'que_cambio' => 'Nuevo estatus']);
        Notification::assertSentTo($subidor, StandardNotification::class);
    }
}
