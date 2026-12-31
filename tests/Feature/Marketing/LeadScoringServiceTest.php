<?php

namespace Tests\Feature\Marketing;

use App\Models\Core\ApiIntegration;
use App\Models\Core\ApiIntegrationProvider;
use App\Models\Marketing\Lead;
use App\Models\Marketing\Setting;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAHijaSeccion;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IANoConfigurada;
use App\Modules\Addons\Marketing\Jobs\ScoreLeadJob;
use App\Modules\Addons\Marketing\Models\Lead as LeadConversacion;
use App\Modules\Addons\Marketing\Services\LeadQualifierService;
use App\Modules\Addons\Marketing\Services\LeadScoringService;
use Illuminate\Support\Facades\Http;

/**
 * Puntaje y calificación de leads. La IA se simula con Http::fake (formato de Claude): nunca hay
 * llamada real. Datos inventados creados por la propia prueba (se deshacen con la transacción).
 */
class LeadScoringServiceTest extends MarketingTestCase
{
    private function asignarIa(string $seccion): void
    {
        $catalogo = ApiIntegrationProvider::updateOrCreate(['slug' => 'prueba-claude-scoring'], [
            'name' => 'Claude de prueba', 'type' => 'ia', 'driver' => 'claude', 'soporta_imagenes' => false, 'soporta_pdf' => false, 'active' => true,
        ]);
        $integracion = new ApiIntegration([
            'company_id' => 1, 'provider' => $catalogo->slug, 'type' => 'ia', 'slug' => 'prueba-claude-scoring-' . uniqid(),
            'name' => 'Claude de prueba', 'active' => true, 'config' => ['endpoint' => 'https://ia.example.test/v1/messages'],
        ]);
        $integracion->value = 'clave-de-prueba';
        $integracion->save();
        $hija = IAHija::updateOrCreate(['slug' => 'marketing_scoring_prueba'], [
            'nombre' => 'Scoring de prueba', 'canal' => 'whatsapp', 'nivel' => 'publico', 'usar_conocimiento' => false,
            'activa' => true, 'de_fabrica' => false, 'api_integration_id' => $integracion->id, 'modelo' => 'claude-haiku-5-5', 'capacidades' => null,
        ]);
        IAHijaSeccion::updateOrCreate(['clave' => $seccion], ['ia_hija_id' => $hija->id]);
        IA::olvidarHayHijas();
    }

    private function respuestaIa(string $texto): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['ia.example.test/*' => Http::response([
            'model' => 'claude-haiku-5-5', 'role' => 'assistant', 'type' => 'message', 'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => $texto]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);
    }

    private function lead(): Lead
    {
        return Lead::create([
            'company_id' => 1, 'full_name' => 'Persona Inventada Uno', 'phone' => '5550000001',
            'status' => 'new', 'captured_at' => now(),
        ]);
    }

    public function test_el_puntaje_queda_dentro_de_0_a_100(): void
    {
        $this->asignarIa('marketing.lead_scoring');
        $this->respuestaIa('{"score":250,"reason":"muy interesado","tags":["alta_intencion"]}');
        $r = app(LeadScoringService::class)->scoreLead($this->lead());
        $this->assertSame(100, $r->score);
        $this->assertSame(['alta_intencion'], $r->tags);

        $this->respuestaIa('{"score":-30,"reason":"nada","tags":[]}');
        $this->assertSame(0, app(LeadScoringService::class)->scoreLead($this->lead())->score);

        $this->respuestaIa("```json\n{\"score\":72,\"reason\":\"ok\",\"tags\":[\"urgente\"]}\n```");
        $this->assertSame(72, app(LeadScoringService::class)->scoreLead($this->lead())->score);
    }

    public function test_respuesta_invalida_cae_a_puntaje_por_defecto_sin_lanzar(): void
    {
        $this->asignarIa('marketing.lead_scoring');
        $this->respuestaIa('no soy json');
        $r = app(LeadScoringService::class)->scoreLead($this->lead());
        $this->assertSame(0, $r->score);
        $this->assertSame('scoring_failed', $r->reason);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['ia.example.test/*' => Http::response(['error' => 'caído'], 500)]);
        $r = app(LeadScoringService::class)->scoreLead($this->lead());
        $this->assertSame('scoring_failed', $r->reason);
    }

    public function test_sin_ia_asignada_devuelve_null(): void
    {
        $this->assertNull(app(LeadScoringService::class)->scoreLead($this->lead()));
    }

    public function test_el_job_guarda_score_motivo_y_tags(): void
    {
        $this->asignarIa('marketing.lead_scoring');
        $this->respuestaIa('{"score":64,"reason":"datos completos","tags":["datos_completos"]}');
        $lead = $this->lead();
        Setting::updateOrCreate(['key' => 'lead_scoring_enabled', 'company_id' => 1], ['group' => 'ai', 'value' => 'true', 'encrypted' => false]);

        (new ScoreLeadJob($lead->id))->handle(app(LeadScoringService::class));

        $lead->refresh();
        $this->assertSame(64, (int) $lead->score);
        $this->assertSame('datos completos', $lead->score_reason);
        $this->assertSame(['datos_completos'], $lead->tags);
    }

    public function test_el_job_no_toca_el_lead_si_el_scoring_esta_apagado_o_sin_ia(): void
    {
        $lead = $this->lead();
        Setting::updateOrCreate(['key' => 'lead_scoring_enabled', 'company_id' => 1], ['group' => 'ai', 'value' => 'false', 'encrypted' => false]);
        (new ScoreLeadJob($lead->id))->handle(app(LeadScoringService::class));
        $this->assertSame(0, (int) $lead->fresh()->score);

        Setting::where('key', 'lead_scoring_enabled')->where('company_id', 1)->update(['value' => 'true']);
        (new ScoreLeadJob($lead->id))->handle(app(LeadScoringService::class)); // sin IA asignada
        $this->assertSame(0, (int) $lead->fresh()->score);
    }

    public function test_calificador_actualiza_el_lead_con_la_respuesta_de_la_ia(): void
    {
        $this->asignarIa('marketing.lead_calificacion');
        $this->respuestaIa('{"score":85,"status":"qualified","notes":"quiere contratar","next_action":"agendar"}');
        // Sin guardar: la tabla marketing_leads ya no trae las columnas del modelo viejo (contact_identifier, etc.).
        $lead = new LeadConversacion([
            'channel' => 'whatsapp', 'contact_name' => 'Persona Inventada Dos',
            'conversation' => [['role' => 'usuario', 'content' => 'Quiero internet hoy']], 'status' => 'new',
        ]);

        $data = app(LeadQualifierService::class)->qualify($lead);

        $this->assertSame(85, $data['score']);
        $this->assertSame('qualified', $data['status']);
    }

    public function test_calificador_con_respuesta_invalida_usa_el_respaldo_y_sin_ia_lanza(): void
    {
        $lead = new LeadConversacion(['channel' => 'whatsapp', 'status' => 'new']);
        try {
            app(LeadQualifierService::class)->qualify($lead);
            $this->fail('Debió lanzar IANoConfigurada');
        } catch (IANoConfigurada) {
            $this->assertTrue(true);
        }

        $this->asignarIa('marketing.lead_calificacion');
        $this->respuestaIa('basura');
        $data = app(LeadQualifierService::class)->qualify($lead);
        $this->assertSame(0, $data['score']);
        $this->assertSame('new', $data['status']);
    }
}
