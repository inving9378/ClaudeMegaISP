<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Control\DevctlAuditRun;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlFinding;
use App\Modules\Addons\Roadmap\Services\Control\AuditoriaControl;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3459 — entrega de hallazgos de la auditoría a 4.b y endpoints de auditorías, en transacción. */
class ControlAuditoriaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control/auditorias';

    private DevctlComponent $componente;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('roadmap_control.habilitado', true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'roadmap.control.auditar', 'guard_name' => 'web']);
        $this->componente = DevctlComponent::create([
            'clave' => 'prueba:auditoria', 'nombre' => 'Componente de prueba', 'tipo' => 'modulo', 'origen' => 'manual',
        ]);
        $this->app->bind(AuditoriaControl::class, fn ($app) => new class($app->make(\App\Modules\Addons\Roadmap\Services\Control\SeguimientoComponentes::class)) extends AuditoriaControl {
            public static function auditar(): array
            {
                return ['generado_at' => now()->toDateTimeString(), 'metricas' => [], 'sospechas' => [['tipo' => 'cola_atascada', 'detalle' => 'x']],
                    'confirmados' => [['tipo' => 'job_fallido', 'cola' => 'default', 'cuando' => 'hoy', 'detalle' => 'Falla de prueba sin datos']]];
            }
        });
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function persona(bool $conPermiso): User
    {
        $u = User::factory()->create();
        $conPermiso && $u->givePermissionTo('roadmap.control.auditar');
        $this->actingAs($u);

        return $u;
    }

    public function test_sin_permiso_no_puede_lanzar_ni_listar(): void
    {
        $this->persona(false);
        $this->postJson(self::BASE, ['component_id' => $this->componente->id])->assertForbidden();
        $this->getJson(self::BASE)->assertForbidden();
    }

    public function test_lanzar_entrega_confirmados_como_hallazgos_y_no_duplica(): void
    {
        $this->persona(true);

        $r = $this->postJson(self::BASE, ['component_id' => $this->componente->id])->assertCreated();
        $r->assertJsonPath('corrida.estado', 'completada')->assertJsonPath('corrida.hallazgos_confirmados', 1)->assertJsonPath('corrida.hallazgos_sospechas', 1);
        $this->assertSame(1, DevctlFinding::where('component_id', $this->componente->id)->count());

        $this->postJson(self::BASE, ['component_id' => $this->componente->id])->assertCreated();
        $this->assertSame(1, DevctlFinding::where('component_id', $this->componente->id)->count());
        $this->assertSame(2, DevctlAuditRun::where('alcance', 'prueba:auditoria')->count());
    }

    public function test_listar_y_ver_corrida(): void
    {
        $this->persona(true);
        $id = $this->postJson(self::BASE, ['component_id' => $this->componente->id])->json('corrida.id');

        $this->getJson(self::BASE)->assertOk()->assertJsonPath('ok', true);
        $this->getJson(self::BASE . "/{$id}")->assertOk()->assertJsonPath('corrida.id', $id);
        $this->getJson(self::BASE . '/999999999')->assertNotFound();
    }

    public function test_componente_inexistente_se_rechaza(): void
    {
        $this->persona(true);
        $this->postJson(self::BASE, ['component_id' => 999999999])->assertStatus(422);
    }
}
