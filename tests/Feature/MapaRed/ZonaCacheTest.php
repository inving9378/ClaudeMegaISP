<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use App\Modules\Addons\MapaRed\Services\MapaRedZonaCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ZonaCacheTest extends TestCase
{
    public function test_celda_clave_y_cache(): void
    {
        Cache::flush();
        [$x, $y] = MapaRedZonaCache::celdaDe(19.43, -99.13, 10);
        $this->assertSame(floor(-99.13 / (360 / 4096)), (float) $x);
        $n = 0;
        $f = function () use (&$n) { return ['n' => ++$n]; };
        $this->assertSame(['n' => 1], MapaRedZonaCache::remember(10, $x, $y, $f));
        $this->assertSame(['n' => 1], MapaRedZonaCache::remember(10, $x, $y, $f));
        $this->assertSame(['n' => 2], MapaRedZonaCache::remember(10, $x + 1, $y, $f));
    }

    public function test_invalida_junto_a_nodes_cache(): void
    {
        Cache::flush();
        $k1 = MapaRedZonaCache::key(10, 1, 2);
        MapaRedZonaCache::remember(10, 1, 2, fn () => 'a');
        MapaRedProyectRepository::invalidateNodesCache();
        $this->assertNotSame($k1, MapaRedZonaCache::key(10, 1, 2));
        $this->assertSame('b', MapaRedZonaCache::remember(10, 1, 2, fn () => 'b'));
    }
}
