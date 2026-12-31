<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\Lead;
use App\Models\Marketing\LeadSource;
use App\Models\Marketing\Setting;
use App\Modules\Addons\Marketing\Jobs\ProcessMetaLeadJob;
use App\Modules\Addons\Marketing\Jobs\ScoreLeadJob;
use App\Modules\Addons\Marketing\Services\MetaGraphApiService;
use Illuminate\Support\Facades\Queue;

class MetaAdsWebhookTest extends MarketingTestCase
{
    private const URL = '/webhooks/marketing/meta-ads';
    private const SECRET = 'secreto-de-prueba-inventado';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::updateOrCreate(
            ['key' => 'meta_app_secret', 'company_id' => 1],
            ['value' => self::SECRET, 'group' => 'channels', 'encrypted' => false]
        );
    }

    private function enviar(array $payload, ?string $firma = null)
    {
        $cuerpo = json_encode($payload);
        $firma ??= 'sha256=' . hash_hmac('sha256', $cuerpo, self::SECRET);

        return $this->call('POST', self::URL, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $firma,
        ], $cuerpo);
    }

    private function payload(string $leadgenId = 'LG-PRUEBA-1'): array
    {
        return ['object' => 'page', 'entry' => [['changes' => [[
            'field' => 'leadgen',
            'value' => ['leadgen_id' => $leadgenId, 'form_id' => 'F1', 'page_id' => 'P1', 'created_time' => 1700000000],
        ]]]]];
    }

    public function test_firma_invalida_se_rechaza_sin_crear_lead(): void
    {
        Queue::fake();

        $this->enviar($this->payload(), 'sha256=firma-falsa')->assertStatus(401);

        Queue::assertNothingPushed();
    }

    public function test_payload_sin_entradas_responde_200_sin_error(): void
    {
        Queue::fake();

        $this->enviar(['object' => 'page', 'entry' => []])->assertOk()->assertJson(['status' => 'ok']);

        Queue::assertNothingPushed();
    }

    public function test_firma_valida_encola_el_lead(): void
    {
        Queue::fake();

        $this->enviar($this->payload())->assertOk();

        Queue::assertPushed(ProcessMetaLeadJob::class, fn ($j) => $j->leadgenId === 'LG-PRUEBA-1');
    }

    public function test_mismo_leadgen_id_dos_veces_crea_un_solo_lead(): void
    {
        Queue::fake([ScoreLeadJob::class]);
        LeadSource::firstOrCreate(['code' => 'meta_ads', 'company_id' => 1], ['name' => 'Meta Ads']);

        $graph = $this->createMock(MetaGraphApiService::class);
        $graph->method('fetchLeadDetails')->willReturn([
            'id' => 'LG-DUP-' . uniqid(),
            'field_data' => [['name' => 'full_name', 'values' => ['Persona Inventada']]],
        ]);
        $id = $graph->fetchLeadDetails('x')['id'];

        for ($i = 0; $i < 2; $i++) {
            (new ProcessMetaLeadJob($id, 'F1', 'P1', null, null, 1700000000))->handle($graph);
        }

        $this->assertSame(1, Lead::where('raw_payload->id', $id)->count());
    }
}
