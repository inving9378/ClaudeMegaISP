<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstance;
use App\Services\Core\ApiIntegrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Firma HMAC-SHA256 del webhook de Meta (WhatsAppMetaWebhookController): válida, inválida y ausente.
 * El secreto de la app se inyecta con un servicio de integraciones falso (sin tocar api_integrations).
 * Datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class FirmaWebhookMetaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const SECRETO = 'secreto-inventado-de-prueba';

    private $instanciaOriginal;

    protected function setUp(): void
    {
        parent::setUp();

        $ref = new \ReflectionProperty(ApiIntegrationService::class, 'instance');
        $ref->setAccessible(true);
        $this->instanciaOriginal = $ref->getValue();
        $ref->setValue(null, new class extends ApiIntegrationService {
            public function getIntegration(string $provider, int $companyId = 1): ?\App\Models\Core\ApiIntegration
            {
                $i = new \App\Models\Core\ApiIntegration();
                $i->setRawAttributes(['value' => 'token-inventado']);
                $i->setAttribute('config', [
                    'app_secret' => FirmaWebhookMetaTest::SECRETO_PUBLICO,
                    'verify_token' => 'verificacion-inventada',
                ]);

                return $i;
            }
        });
    }

    protected function tearDown(): void
    {
        $ref = new \ReflectionProperty(ApiIntegrationService::class, 'instance');
        $ref->setAccessible(true);
        $ref->setValue(null, $this->instanciaOriginal);
        parent::tearDown();
    }

    public const SECRETO_PUBLICO = self::SECRETO;

    private function instancia(bool $activa = true): WhatsAppInstance
    {
        $slug = 'sint-' . Str::lower(Str::random(8));

        return WhatsAppInstance::forceCreate([
            'name' => 'Línea sintética', 'slug' => $slug, 'provider' => 'meta', 'instance_id' => $slug,
            'api_url' => 'http://127.0.0.1:9', 'api_key' => 'x', 'webhook_secret' => 'x',
            'active' => $activa, 'default_instance' => false, 'status' => 'open',
        ]);
    }

    private function cuerpo(): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);
    }

    private function enviar(string $slug, string $cuerpo, array $headers = [])
    {
        return $this->call('POST', "/whatsapp/webhook/meta/$slug", [], [], [], $this->transformHeadersToServerVars(
            array_merge(['Content-Type' => 'application/json'], $headers)
        ), $cuerpo);
    }

    public function test_firma_valida_responde_200(): void
    {
        $i = $this->instancia();
        $cuerpo = $this->cuerpo();
        $firma = 'sha256=' . hash_hmac('sha256', $cuerpo, self::SECRETO);

        $this->enviar($i->slug, $cuerpo, ['X-Hub-Signature-256' => $firma])
            ->assertStatus(200)->assertJson(['status' => 'ok']);
    }

    public function test_firma_invalida_responde_401(): void
    {
        $i = $this->instancia();
        $cuerpo = $this->cuerpo();
        $firma = 'sha256=' . hash_hmac('sha256', $cuerpo, 'otro-secreto');

        $this->enviar($i->slug, $cuerpo, ['X-Hub-Signature-256' => $firma])->assertStatus(401);
    }

    public function test_firma_de_otro_cuerpo_responde_401(): void
    {
        $i = $this->instancia();
        $firma = 'sha256=' . hash_hmac('sha256', '{"otro":1}', self::SECRETO);

        $this->enviar($i->slug, $this->cuerpo(), ['X-Hub-Signature-256' => $firma])->assertStatus(401);
    }

    public function test_firma_ausente_responde_401(): void
    {
        $i = $this->instancia();

        $this->enviar($i->slug, $this->cuerpo())->assertStatus(401);
    }

    public function test_firma_sin_prefijo_sha256_responde_401(): void
    {
        $i = $this->instancia();
        $cuerpo = $this->cuerpo();

        $this->enviar($i->slug, $cuerpo, ['X-Hub-Signature-256' => hash_hmac('sha256', $cuerpo, self::SECRETO)])
            ->assertStatus(401);
    }

    public function test_instancia_inexistente_responde_404(): void
    {
        $this->enviar('no-existe-' . Str::random(6), $this->cuerpo())->assertStatus(404);
    }

    public function test_instancia_inactiva_responde_404(): void
    {
        $i = $this->instancia(false);
        $cuerpo = $this->cuerpo();
        $firma = 'sha256=' . hash_hmac('sha256', $cuerpo, self::SECRETO);

        $this->enviar($i->slug, $cuerpo, ['X-Hub-Signature-256' => $firma])->assertStatus(404);
    }

    public function test_handshake_con_token_correcto_devuelve_el_challenge(): void
    {
        $i = $this->instancia();

        $this->get("/whatsapp/webhook/meta/{$i->slug}?hub_mode=subscribe&hub_verify_token=verificacion-inventada&hub_challenge=12345")
            ->assertStatus(200)->assertSee('12345');
    }

    public function test_handshake_con_token_incorrecto_responde_403(): void
    {
        $i = $this->instancia();

        $this->get("/whatsapp/webhook/meta/{$i->slug}?hub_mode=subscribe&hub_verify_token=malo&hub_challenge=12345")
            ->assertStatus(403);
    }
}
