<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\GeneratedContent;
use App\Models\Marketing\Publication;
use App\Models\Marketing\PublicationChannel;
use App\Modules\Addons\Marketing\Jobs\FetchMetricsJob;
use App\Modules\Addons\Marketing\Jobs\PublishPostJob;
use App\Modules\Addons\Marketing\Services\Publishing\ChannelManager;
use App\Modules\Addons\Marketing\Services\Publishing\Drivers\AbstractPublishDriver;
use App\Modules\Addons\Marketing\Services\Publishing\PostPublisherService;
use App\Modules\Addons\Marketing\Services\Publishing\SmartRouter;
use Illuminate\Support\Facades\Bus;

/**
 * SmartRouter y PostPublisherService con drivers simulados: sin red ni Meta real.
 * El ChannelManager falso se registra en el contenedor dentro de la prueba.
 */
class PublicacionServiciosTest extends MarketingTestCase
{
    private const EMPRESA = 987001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->singleton(ChannelManager::class, fn () => new ManagerFalsoPublicacion());
        $this->app->forgetInstance(SmartRouter::class);
        $this->app->forgetInstance(PostPublisherService::class);
        ManagerFalsoPublicacion::$publicarOk = true;
        Bus::fake([PublishPostJob::class, FetchMetricsJob::class]);
    }

    private function canal(string $tipo, array $ratios, bool $listo = true, string $platform = 'instagram'): PublicationChannel
    {
        return PublicationChannel::create([
            'company_id' => self::EMPRESA, 'platform' => $platform, 'channel_type' => $tipo,
            'name' => "Canal {$tipo}", 'slug' => "canal-{$tipo}-" . uniqid(),
            'supported_aspect_ratios' => $ratios, 'active' => true, 'credentials_ready' => $listo,
        ]);
    }

    private function contenido(string $ratio): GeneratedContent
    {
        return GeneratedContent::create([
            'company_id' => self::EMPRESA, 'type' => 'video', 'status' => 'ready', 'generation_engine' => 'prueba',
            'input_variables' => ['_aspect_ratio' => $ratio],
        ]);
    }

    /** Canal heredado (marketing_channels): la tabla de publicaciones aún exige su FK channel_id. */
    private function canalLegado(): int
    {
        return \App\Models\Marketing\Channel::create([
            'company_id' => self::EMPRESA, 'code' => 'pr' . uniqid(), 'name' => 'Legado de prueba',
        ])->id;
    }

    private function publicacion(PublicationChannel $canal): Publication
    {
        return Publication::create([
            'company_id' => self::EMPRESA, 'channel_id' => $this->canalLegado(), 'pub_channel_id' => $canal->id,
            'scheduled_at' => now(), 'status' => 'queued', 'retry_count' => 0,
        ]);
    }

    public function test_enruta_por_relacion_de_aspecto_y_marca_incompatibles(): void
    {
        $reels = $this->canal('reels', ['9:16']);
        $feed = $this->canal('feed_square', ['1:1']);

        $ruta = collect((new SmartRouter(app(ChannelManager::class)))->routeContent($this->contenido('9:16'), self::EMPRESA));

        $this->assertCount(2, $ruta);
        $r = $ruta->firstWhere('channel_id', $reels->id);
        $this->assertTrue($r['aspect_ratio_match']);
        $this->assertTrue($r['can_publish_now']);
        $f = $ruta->firstWhere('channel_id', $feed->id);
        $this->assertFalse($f['aspect_ratio_match']);
        $this->assertFalse($f['can_publish_now']);
        $this->assertStringContainsString('no soportado', $f['reason']);
    }

    public function test_canal_sin_driver_se_informa_sin_romper_el_ruteo(): void
    {
        $sin = $this->canal('sin_driver', ['9:16']);

        $ruta = collect(app(SmartRouter::class)->routeContent($this->contenido('9:16'), self::EMPRESA));

        $r = $ruta->firstWhere('channel_id', $sin->id);
        $this->assertFalse($r['can_publish_now']);
        $this->assertFalse($r['credentials_ready']);
    }

    public function test_publicacion_exitosa_registra_estado_y_metricas_en_cola(): void
    {
        $pub = $this->publicacion($this->canal('reels', ['9:16']));

        $res = app(PostPublisherService::class)->publishNow($pub);

        $this->assertTrue($res['success']);
        $pub->refresh();
        $this->assertSame('published', $pub->status);
        $this->assertSame('fake-post-1', $pub->external_post_id);
        $this->assertNotNull($pub->published_at);
        Bus::assertDispatched(FetchMetricsJob::class, 2);
    }

    public function test_fallo_del_driver_deja_error_y_es_reintentable(): void
    {
        ManagerFalsoPublicacion::$publicarOk = false;
        $pub = $this->publicacion($this->canal('reels', ['9:16']));
        $svc = app(PostPublisherService::class);

        $res = $svc->publishNow($pub);

        $this->assertFalse($res['success']);
        $pub->refresh();
        $this->assertSame('failed', $pub->status);
        $this->assertSame('Meta simulado caído', $pub->failure_reason);
        $this->assertSame(1, $pub->retry_count);
        $this->assertNotNull($pub->next_retry_at);
        Bus::assertNotDispatched(FetchMetricsJob::class);

        $svc->retry($pub);
        $pub->refresh();
        $this->assertSame('queued', $pub->status);
        $this->assertNull($pub->failure_reason);
        Bus::assertDispatched(PublishPostJob::class);
    }

    public function test_sin_canal_o_canal_inexistente_devuelve_error(): void
    {
        $svc = app(PostPublisherService::class);

        $sinCanal = Publication::create(['company_id' => self::EMPRESA, 'channel_id' => $this->canalLegado(), 'scheduled_at' => now(), 'status' => 'queued', 'retry_count' => 0]);
        $this->assertFalse($svc->publishNow($sinCanal)['success']);

        $fantasma = Publication::create([
            'company_id' => self::EMPRESA, 'channel_id' => $this->canalLegado(), 'pub_channel_id' => 999999999, 'scheduled_at' => now(), 'status' => 'queued', 'retry_count' => 0,
        ]);
        $this->assertSame('Canal no encontrado', $svc->publishNow($fantasma)['error']);
    }
}

/** ChannelManager que entrega drivers falsos (sin red). */
class ManagerFalsoPublicacion extends ChannelManager
{
    public static bool $publicarOk = true;

    public function getDriver(PublicationChannel $channel, int $companyId = 1): AbstractPublishDriver
    {
        if ($channel->channel_type === 'sin_driver') {
            throw new \RuntimeException('No hay driver para canal: sin_driver');
        }

        return new DriverFalsoPublicacion($channel, $companyId);
    }
}

class DriverFalsoPublicacion extends AbstractPublishDriver
{
    public function canPublish(GeneratedContent $content): array
    {
        return ['can' => true, 'reason' => null];
    }

    public function validateCredentials(): array
    {
        return ['valid' => true, 'message' => 'ok'];
    }

    public function publish(Publication $pub): array
    {
        return ManagerFalsoPublicacion::$publicarOk
            ? ['success' => true, 'external_post_id' => 'fake-post-1', 'external_post_url' => 'https://ejemplo.invalid/p/1']
            : ['success' => false, 'error' => 'Meta simulado caído'];
    }

    public function fetchMetrics(Publication $pub): array
    {
        return ['likes' => 3];
    }

    public function getRequiredCredentials(): array
    {
        return [];
    }
}
