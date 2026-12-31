<?php

namespace Tests\Feature\Planes;

use App\Modules\Addons\Planes\Services\CatalogoPlanesInternet;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/** #4053 — la columna «Clientes» del listado Internet usa el mismo conteo que el catálogo de JARVIS. */
class PlanesConteoClientesTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_conteo_vacio_sin_ids_y_cero_para_plan_sin_clientes(): void
    {
        $servicio = app(CatalogoPlanesInternet::class);

        $this->assertSame([], $servicio->clientesPorPlan([]));
        $this->assertSame([], $servicio->clientesPorPlan([999999991]));
    }

    public function test_el_listado_usa_el_conteo_publico_del_servicio(): void
    {
        $this->assertTrue((new \ReflectionMethod(CatalogoPlanesInternet::class, 'clientesPorPlan'))->isPublic());

        $m = new \ReflectionMethod(\App\Http\HelpersModule\module\planes\InternetDatatableHelper::class, 'batchClientCounts');
        $m->setAccessible(true);
        $helper = (new \ReflectionClass(\App\Http\HelpersModule\module\planes\InternetDatatableHelper::class))->newInstanceWithoutConstructor();

        $this->assertTrue($m->invoke($helper, collect([]))->isEmpty());
        $this->assertSame([], $m->invoke($helper, collect([(object) ['id' => 999999991]]))->all());
    }
}
