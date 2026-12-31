<?php

namespace Tests\Feature\Marketing;

use App\Models\Core\ApiIntegration;
use App\Models\Marketing\Publication;
use App\Models\Marketing\PublicationChannel;
use App\Modules\Addons\Marketing\Jobs\FetchAllMetricsJob;
use App\Modules\Addons\Marketing\Jobs\FetchMetricsJob;
use App\Modules\Addons\Marketing\Jobs\RefreshMetaTokensJob;
use App\Modules\Addons\Marketing\Services\Publishing\ChannelManager;
use Illuminate\Support\Facades\Http;

/**
 * Item #3776 — Jobs de métricas y renovación de tokens de Meta, con HTTP simulado (Http::fake).
 * Datos inventados; ninguna aserción lee ni imprime tokens.
 */
class MetaJobsTest extends MarketingTestCase
{
    private const EMPRESA = 987654;

    private function canal(string $pageId = 'pg-prueba-1'): PublicationChannel
    {
        return PublicationChannel::withoutGlobalScopes()->create([
            'company_id'      => self::EMPRESA,
            'platform'        => 'facebook',
            'channel_type'    => 'page_feed',
            'name'            => 'Página de prueba',
            'slug'            => 'pagina-prueba-' . uniqid(),
            'platform_config' => ['page_id' => $pageId, 'page_access_token' => 'token-viejo-inventado'],
            'supported_aspect_ratios' => ['9:16'],
            'active'          => true,
            'credentials_ready' => true,
        ]);
    }

    private function publicacion(PublicationChannel $canal, string $post = 'post-1'): Publication
    {
        return Publication::withoutGlobalScopes()->create([
            'company_id'       => self::EMPRESA,
            'channel_id'       => \Illuminate\Support\Facades\DB::table('marketing_channels')->insertGetId([
                'company_id' => self::EMPRESA, 'code' => 'fb-' . substr(uniqid(), -8), 'name' => 'Canal de prueba',
                'created_at' => now(), 'updated_at' => now(),
            ]),
            'pub_channel_id'   => $canal->id,
            'status'           => 'published',
            'scheduled_at'     => now(),
            'external_post_id' => $post,
        ]);
    }

    private function integracion(): ApiIntegration
    {
        return ApiIntegration::create([
            'company_id' => self::EMPRESA,
            'provider'   => 'meta',
            'slug'       => 'meta-prueba-' . uniqid(),
            'name'       => 'Meta de prueba',
            'active'     => true,
            'is_default_for_provider' => true,
            'config'     => ['app_id' => '111', 'app_secret' => 'secreto-inventado', 'user_access_token' => 'usuario-viejo'],
        ]);
    }

    public function test_fetch_metrics_job_guarda_metricas(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response([
            'likes' => ['summary' => ['total_count' => 7]],
            'comments' => ['summary' => ['total_count' => 2]],
            'shares' => ['count' => 3],
            'reactions' => ['summary' => ['total_count' => 9]],
        ], 200)]);

        $pub = $this->publicacion($this->canal());
        (new FetchMetricsJob($pub))->handle(app(\App\Modules\Addons\Marketing\Services\Publishing\PostPublisherService::class));

        $pub->refresh();
        $this->assertSame(7, $pub->metrics['likes']);
        $this->assertSame(3, $pub->metrics['shares']);
        $this->assertNotNull($pub->metrics_updated_at);
    }

    public function test_fetch_metrics_job_ignora_publicaciones_no_publicadas(): void
    {
        Http::fake();
        $pub = $this->publicacion($this->canal());
        $pub->update(['status' => 'failed']);

        (new FetchMetricsJob($pub))->handle(app(\App\Modules\Addons\Marketing\Services\Publishing\PostPublisherService::class));

        Http::assertNothingSent();
    }

    public function test_fetch_metrics_tolera_error_4xx_sin_romper(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Token inválido']], 400)]);

        $pub = $this->publicacion($this->canal());
        (new FetchMetricsJob($pub))->handle(app(\App\Modules\Addons\Marketing\Services\Publishing\PostPublisherService::class));

        $pub->refresh();
        $this->assertNull($pub->metrics_updated_at);
        $this->assertEmpty($pub->metrics ?? []);
    }

    public function test_fetch_all_actualiza_las_vencidas_y_sigue_tras_un_error(): void
    {
        Http::fake([
            '*/malo-1*' => Http::response(['error' => ['message' => 'x']], 403),
            'graph.facebook.com/*'     => Http::response(['likes' => ['summary' => ['total_count' => 4]]], 200),
        ]);

        $canal  = $this->canal();
        $mala   = $this->publicacion($canal, 'malo-1');
        $buena  = $this->publicacion($canal, 'bueno-1');
        $fresca = $this->publicacion($canal, 'fresco-1');
        $fresca->update(['metrics_updated_at' => now()->subHour()]);

        (new FetchAllMetricsJob())->handle(app(\App\Modules\Addons\Marketing\Services\Publishing\PostPublisherService::class));

        $this->assertNull($mala->fresh()->metrics_updated_at);
        $this->assertSame(4, $buena->fresh()->metrics['likes']);
        $this->assertEmpty($fresca->fresh()->metrics ?? [], 'La reciente no se vuelve a consultar');
    }

    public function test_renueva_token_solo_si_vence_en_menos_de_7_dias(): void
    {
        $integ = $this->integracion();
        Http::fake([
            '*/debug_token*'  => Http::response(['data' => ['expires_at' => time() + 2 * 86400]], 200),
            '*/oauth/access_token*' => Http::response(['access_token' => 'usuario-nuevo'], 200),
            '*/me/accounts*'  => Http::response(['data' => []], 200),
        ]);

        (new RefreshMetaTokensJob(self::EMPRESA))->handle(app(\App\Modules\Addons\Marketing\Services\Publishing\TokenRefresher::class));

        Http::assertSent(fn ($r) => str_contains($r->url(), '/oauth/access_token'));
        $this->assertSame('usuario-nuevo', $integ->fresh()->config['user_access_token']);
    }

    public function test_no_renueva_si_el_token_tiene_vida_de_sobra(): void
    {
        $integ = $this->integracion();
        Http::fake([
            '*/debug_token*' => Http::response(['data' => ['expires_at' => time() + 30 * 86400]], 200),
            '*/me/accounts*' => Http::response(['data' => []], 200),
        ]);

        (new RefreshMetaTokensJob(self::EMPRESA))->handle(app(\App\Modules\Addons\Marketing\Services\Publishing\TokenRefresher::class));

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/oauth/access_token'));
        $this->assertSame('usuario-viejo', $integ->fresh()->config['user_access_token']);
    }

    public function test_meta_rechaza_la_renovacion_y_el_token_no_cambia(): void
    {
        $integ = $this->integracion();
        Http::fake([
            '*/debug_token*'        => Http::response(['data' => ['expires_at' => time() + 86400]], 200),
            '*/oauth/access_token*' => Http::response(['error' => ['message' => 'rechazado']], 400),
            '*/me/accounts*'        => Http::response(['error' => ['message' => 'rechazado']], 400),
        ]);

        $res = app(\App\Modules\Addons\Marketing\Services\Publishing\TokenRefresher::class)->refreshMetaTokens(self::EMPRESA);

        $this->assertSame('usuario-viejo', $integ->fresh()->config['user_access_token']);
        $this->assertNotEmpty(array_filter($res['actions'], fn ($a) => str_starts_with($a, 'ERROR')));
    }

    public function test_renueva_el_token_de_la_pagina_del_canal(): void
    {
        $this->integracion();
        $canal = $this->canal('pg-renovar');
        Http::fake([
            '*/debug_token*' => Http::response(['data' => ['expires_at' => time() + 30 * 86400]], 200),
            '*/me/accounts*' => Http::response(['data' => [['id' => 'pg-renovar', 'name' => 'Página de prueba', 'access_token' => 'pagina-nuevo']]], 200),
        ]);

        app(\App\Modules\Addons\Marketing\Services\Publishing\TokenRefresher::class)->refreshMetaTokens(self::EMPRESA);

        $this->assertSame('pagina-nuevo', $canal->fresh()->platform_config['page_access_token']);
    }

    public function test_si_meta_rechaza_el_canal_queda_invalido(): void
    {
        $canal = $this->canal();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Token expirado']], 401)]);

        $res = app(ChannelManager::class)->validateAllChannels(self::EMPRESA);

        $this->assertFalse($res[0]['valid']);
        $canal->refresh();
        $this->assertFalse($canal->credentials_ready);
        $this->assertNotNull($canal->credentials_validated_at);
    }
}
