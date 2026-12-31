<?php

namespace Tests\Feature\WarRoom;

use App\Models\User;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\WarRoom\Controllers\InsightsController;
use App\Modules\Addons\WarRoom\Jobs\RefreshInsightsJob;
use App\Modules\Addons\WarRoom\Models\InsightsCache;
use App\Modules\Addons\WarRoom\Services\InsightsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * Insights del War Room (#3880): sin IA cae al generador por reglas, se guarda en
 * warroom_insights_cache, la segunda lectura sale de caché y regenerate exige permiso.
 *
 * Sin RefreshDatabase: cada prueba va en una transacción que se deshace. La clase IA se
 * simula con un alias de Mockery, por eso cada prueba corre en su propio proceso.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class InsightsTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('warroom_insights_cache')) {
            Artisan::call('migrate', [
                '--path' => base_path('database/migrations/2026_05_29_800005_create_warroom_insights_cache_table.php'),
                '--realpath' => true, '--force' => true,
            ]);
        }
        DB::beginTransaction();
        InsightsCache::query()->delete();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        \Mockery::close();
        parent::tearDown();
    }

    /** IA sin asignación: enviar() lanza, como en una instancia sin módulo IA configurado. */
    private function iaSinConfigurar(): void
    {
        $ia = \Mockery::mock('alias:' . IA::class);
        $ia->shouldReceive('enviar')->andThrow(new \RuntimeException('Sin IA asignada'));
    }

    public function test_sin_ia_cae_al_generador_por_reglas_y_guarda_en_cache(): void
    {
        $this->iaSinConfigurar();

        $fila = app(InsightsService::class)->generate('marketing', '2026-11');

        $this->assertSame('rules', $fila->source);
        $this->assertCount(3, $fila->insights);
        $this->assertSame('positivo', $fila->insights[0]['type']);
        $this->assertDatabaseHas('warroom_insights_cache', [
            'view_key' => 'marketing', 'period' => '2026-11', 'source' => 'rules',
        ]);
    }

    public function test_vista_desconocida_devuelve_insight_generico_por_reglas(): void
    {
        $this->iaSinConfigurar();

        $fila = app(InsightsService::class)->generate('inventada', '2026-11');

        $this->assertSame('rules', $fila->source);
        $this->assertCount(1, $fila->insights);
        $this->assertStringContainsString('No hay datos suficientes', $fila->insights[0]['text']);
    }

    public function test_con_ia_valida_guarda_source_ai(): void
    {
        $ia = \Mockery::mock('alias:' . IA::class);
        $arreglo = [['type' => 'positivo', 'text' => 'Uno'], ['type' => 'atencion', 'text' => 'Dos']];
        $ia->shouldReceive('enviar')->once()->andReturn(['texto' => json_encode($arreglo)]);
        $ia->shouldReceive('json')->once()->andReturn($arreglo);

        $fila = app(InsightsService::class)->generate('ventas', '2026-11');

        $this->assertSame('ai', $fila->source);
        $this->assertSame($arreglo, $fila->insights);
    }

    public function test_respuesta_de_ia_que_no_es_arreglo_cae_a_reglas(): void
    {
        $ia = \Mockery::mock('alias:' . IA::class);
        $ia->shouldReceive('enviar')->andReturn(['texto' => 'no es json']);
        $ia->shouldReceive('json')->andReturn(null);

        $fila = app(InsightsService::class)->generate('ventas', '2026-11');

        $this->assertSame('rules', $fila->source);
    }

    public function test_generar_dos_veces_actualiza_la_misma_fila(): void
    {
        $this->iaSinConfigurar();
        $svc = app(InsightsService::class);

        $svc->generate('marketing', '2026-11');
        $svc->generate('marketing', '2026-11');

        $this->assertSame(1, InsightsCache::where('view_key', 'marketing')->where('period', '2026-11')->count());
    }

    public function test_show_sin_cache_encola_la_generacion(): void
    {
        Queue::fake();

        $resp = app(InsightsController::class)->show('marketing', '2026-11');

        $this->assertSame('generating', $resp->getData(true)['status']);
        $this->assertFalse($resp->getData(true)['cached']);
        Queue::assertPushed(RefreshInsightsJob::class, fn ($j) => $j->viewKey === 'marketing' && $j->period === '2026-11');
    }

    public function test_segunda_lectura_sale_de_cache_sin_encolar(): void
    {
        $this->iaSinConfigurar();
        app(InsightsService::class)->generate('marketing', '2026-11');
        Queue::fake();

        $datos = app(InsightsController::class)->show('marketing', '2026-11')->getData(true);

        $this->assertTrue($datos['cached']);
        $this->assertSame('ready', $datos['status']);
        $this->assertSame('rules', $datos['source']);
        $this->assertCount(3, $datos['insights']);
        Queue::assertNothingPushed();
    }

    public function test_regenerate_sin_permiso_es_rechazado(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $this->expectException(AuthorizationException::class);
        try {
            app(InsightsController::class)->regenerate(new Request(), 'marketing', '2026-11');
        } finally {
            Queue::assertNothingPushed();
        }
    }

    public function test_regenerate_con_permiso_borra_la_cache_y_encola(): void
    {
        $this->iaSinConfigurar();
        app(InsightsService::class)->generate('marketing', '2026-11');
        Queue::fake();

        Permission::findOrCreate('warroom.insights.regenerate', 'web');
        $usuario = User::factory()->create();
        $usuario->givePermissionTo('warroom.insights.regenerate');
        $this->actingAs($usuario);
        $this->assertTrue(Gate::allows('warroom.insights.regenerate'));

        $datos = app(InsightsController::class)->regenerate(new Request(), 'marketing', '2026-11')->getData(true);

        $this->assertTrue($datos['queued']);
        $this->assertSame(0, InsightsCache::where('view_key', 'marketing')->where('period', '2026-11')->count());
        Queue::assertPushed(RefreshInsightsJob::class);
    }
}
