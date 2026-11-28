<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlDependency;
use App\Modules\Addons\Roadmap\Services\Control\DependenciasComponentes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2205 — API de dependencias entre componentes y sugerencias del análisis estático, dentro de una
 * transacción que se deshace. Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlDependenciasApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';
    private const ALTA = self::BASE . '/inventario/dependencias';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        DB::table('devctl_dependencies')->delete();
        DB::table('devctl_component_items')->delete();
        DB::table('devctl_component_history')->delete();
        DB::table('devctl_components')->update(['padre_id' => null]);
        DB::table('devctl_components')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'inventario'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(string ...$permisos): User
    {
        $sufijo = uniqid();
        $u = User::forceCreate([
            'name' => 'Prueba', 'login_user' => "devdep_{$sufijo}", 'email' => "devdep_{$sufijo}@example.test",
            'password' => 'x',
        ]);
        foreach ($permisos as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function componente(string $clave, array $extra = []): DevctlComponent
    {
        return DevctlComponent::create($extra + [
            'clave' => $clave, 'nombre' => ucfirst($clave), 'tipo' => 'modulo', 'origen' => 'carpeta',
            'ruta' => "app/Modules/Addons/{$clave}", 'clasificacion' => 'candidato',
        ])->refresh();
    }

    private function datos(DevctlComponent $de, DevctlComponent $a, array $extra = []): array
    {
        return $extra + [
            'component_id' => $de->id, 'depende_de_id' => $a->id, 'tipo' => 'funcional',
            'exigencia' => 'obligatoria', 'estado' => 'confirmada', 'situacion' => 'pendiente',
            'confianza' => 'alta', 'evidencia' => 'Acordado en la revisión',
        ];
    }

    public function test_leer_exige_vista_y_escribir_exige_inventario(): void
    {
        [$a, $b] = [$this->componente('alfa'), $this->componente('beta')];

        $this->actingAs($this->usuario());
        $this->getJson(self::BASE . '/dependencias')->assertForbidden();
        $this->postJson(self::ALTA, $this->datos($a, $b))->assertForbidden();

        $this->actingAs($this->usuario('view'));
        $this->getJson(self::BASE . '/dependencias')->assertOk()->assertJsonPath('puede.revisar', false);
        $this->postJson(self::ALTA, $this->datos($a, $b))->assertForbidden();
        $this->postJson(self::ALTA . '/1', ['estado' => 'confirmada', 'motivo' => 'Revisado'])->assertForbidden();
        $this->assertSame(0, DevctlDependency::query()->count());
    }

    public function test_apagada_en_la_instancia_responde_404(): void
    {
        config()->set('roadmap_control.habilitado', false);
        $this->actingAs($this->usuario('view'));

        $this->getJson(self::BASE . '/dependencias')->assertNotFound();
    }

    public function test_alta_valida_deja_historial_y_el_ciclo_se_senala(): void
    {
        [$a, $b] = [$this->componente('alfa'), $this->componente('beta')];
        $this->actingAs($this->usuario('view', 'inventario'));

        $this->postJson(self::ALTA, $this->datos($a, $a))->assertUnprocessable()->assertJsonValidationErrors('depende_de_id');
        $this->postJson(self::ALTA, $this->datos($a, $b, ['evidencia' => '']))->assertUnprocessable();
        $this->postJson(self::ALTA, $this->datos($a, $b))->assertCreated();
        $this->postJson(self::ALTA, $this->datos($a, $b))->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $this->postJson(self::ALTA, $this->datos($b, $a))->assertCreated();

        $this->assertSame(1, DevctlComponentHistory::query()->where('component_id', $a->id)->where('evento', 'dependencia')->count());
        $this->getJson(self::BASE . '/dependencias')->assertOk()
            ->assertJsonPath('conteos', ['por_confirmar' => 0, 'confirmada' => 2, 'descartada' => 0])
            ->assertJsonPath('analisis.ciclos', [[$a->id, $b->id]])
            ->assertJsonPath('analisis.ruta_critica.disponible', false)
            ->assertJsonPath('dependencias.0.origen', 'persona')
            ->assertJsonCount(2, 'componentes');
    }

    public function test_revisar_exige_motivo_y_descartar_no_borra(): void
    {
        [$a, $b] = [$this->componente('alfa'), $this->componente('beta')];
        $u = $this->usuario('view', 'inventario');
        $this->actingAs($u);
        $id = $this->postJson(self::ALTA, $this->datos($a, $b))->json('id');

        $this->postJson(self::ALTA . "/{$id}", ['estado' => 'descartada'])->assertUnprocessable();
        $this->postJson(self::ALTA . "/{$id}", ['estado' => 'descartada', 'motivo' => 'No aplica'])
            ->assertOk()->assertJsonPath('cambio', true);
        $this->postJson(self::ALTA . "/{$id}", ['estado' => 'descartada', 'motivo' => 'No aplica'])
            ->assertOk()->assertJsonPath('cambio', false);

        $fila = DevctlDependency::query()->findOrFail($id);
        $this->assertSame('descartada', $fila->estado);
        $this->assertSame($u->id, (int) $fila->revisado_por_id);
        $this->assertSame(2, DevctlComponentHistory::query()->where('component_id', $a->id)->count());
        $this->getJson(self::BASE . '/dependencias')->assertJsonPath('analisis.bloqueos.aristas', []);
    }

    public function test_el_numero_de_consultas_no_crece_con_las_dependencias(): void
    {
        $servicio = app(DependenciasComponentes::class);
        $componentes = array_map(fn ($i) => $this->componente("c{$i}"), range(1, 8));
        $contar = function () use ($servicio) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $servicio->panorama();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        DevctlDependency::create($this->datos($componentes[0], $componentes[1], ['origen' => 'persona']));
        $conUna = $contar();
        foreach (range(1, 6) as $i) {
            DevctlDependency::create($this->datos($componentes[$i], $componentes[$i + 1], ['origen' => 'persona']));
        }

        $this->assertSame($conUna, $contar());
        $this->assertSame(2, $conUna);
    }

    public function test_el_analisis_estatico_sugiere_por_confirmar_y_respeta_lo_revisado(): void
    {
        // Rutas reales del repo: Roadmap nombra clases del modelo base de la aplicación.
        $roadmap = $this->componente('roadmap', ['ruta' => 'app/Modules/Addons/Roadmap']);
        $modelos = $this->componente('modelos', ['ruta' => null, 'datos_descubiertos' => ['rutas' => ['app/Models']]]);
        $excluido = $this->componente('fuera', ['ruta' => 'app/Services', 'clasificacion' => 'excluido']);

        $this->artisan('roadmap:control-dependencias')->assertSuccessful();
        $this->assertSame(0, DevctlDependency::query()->count(), 'La simulación no escribe');

        $this->artisan('roadmap:control-dependencias', ['--aplicar' => true])->assertSuccessful();
        $fila = DevctlDependency::query()->where('component_id', $roadmap->id)->where('depende_de_id', $modelos->id)->sole();
        $this->assertSame(
            ['tecnica', 'por_confirmar', 'sin_informacion', 'sin_informacion', 'analisis_estatico'],
            [$fila->tipo, $fila->estado, $fila->exigencia, $fila->situacion, $fila->origen]
        );
        $this->assertSame(0, DevctlDependency::query()
            ->where('component_id', $excluido->id)->orWhere('depende_de_id', $excluido->id)->count());

        $total = DevctlDependency::query()->count();
        $fila->forceFill(['estado' => 'descartada', 'evidencia' => 'Revisada', 'revisado_at' => now()])->save();
        $this->artisan('roadmap:control-dependencias', ['--aplicar' => true])->assertSuccessful();

        $this->assertSame($total, DevctlDependency::query()->count());
        $this->assertSame(['descartada', 'Revisada'], [$fila->refresh()->estado, $fila->evidencia]);
    }
}
