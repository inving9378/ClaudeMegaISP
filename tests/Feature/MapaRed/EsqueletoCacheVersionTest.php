<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository as Repo;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Item #3947 — prueba de #2904: la versión de llave del esqueleto invalida la caché (sin construir el árbol). */
class EsqueletoCacheVersionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(Repo::SKELETON_VERSION_KEY);
    }

    protected function tearDown(): void
    {
        Cache::forget(Repo::SKELETON_VERSION_KEY);
        parent::tearDown();
    }

    public function test_llave_sin_version_termina_en_cero(): void
    {
        $this->assertSame(Repo::SKELETON_CACHE_KEY.':0', Repo::skeletonCacheKey());
    }

    public function test_invalidar_sube_la_version_y_cambia_la_llave(): void
    {
        $k0 = Repo::skeletonCacheKey();
        Repo::invalidateNodesCache();
        $k1 = Repo::skeletonCacheKey();
        Repo::invalidateNodesCache();
        $k2 = Repo::skeletonCacheKey();

        $this->assertSame(1, (int) Cache::get(Repo::SKELETON_VERSION_KEY) - 1);
        $this->assertStringEndsWith(':1', $k1);
        $this->assertStringEndsWith(':2', $k2);
        $this->assertCount(3, array_unique([$k0, $k1, $k2]));
    }

    public function test_valor_en_llave_vieja_ya_no_se_lee_tras_invalidar(): void
    {
        $vieja = Repo::skeletonCacheKey();
        Cache::put($vieja, 'viejo', 60);
        $this->assertSame('viejo', Cache::get(Repo::skeletonCacheKey()));

        Repo::invalidateNodesCache();

        $this->assertNull(Cache::get(Repo::skeletonCacheKey()));
        Cache::forget($vieja);
    }

    public function test_ttl_del_esqueleto_es_3600(): void
    {
        $this->assertSame(3600, Repo::SKELETON_CACHE_TTL);
    }
}
