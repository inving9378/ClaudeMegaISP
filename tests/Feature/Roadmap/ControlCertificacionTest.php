<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlCertification;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Services\Control\CertificacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\EvaluacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\EvidenciaComponentes;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2202 — certificación por versión (solo persona con sesión web) y revalidación sin borrar historial,
 * en una transacción que se deshace. Requiere las migraciones devctl_* en la base de pruebas.
 */
class ControlCertificacionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    private DevctlComponent $componente;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        DB::table('devctl_assessment_evidences')->delete();
        DB::table('devctl_assessments')->delete();
        DB::table('devctl_certifications')->delete();
        DB::table('devctl_methodologies')->delete();
        (require base_path('app/Modules/Addons/Roadmap/migrations/2026_11_27_160400_seed_devctl_initial_methodology.php'))->up();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'evaluar', 'certificar'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }

        $this->componente = DevctlComponent::create([
            'clave' => 'prueba:certificacion', 'nombre' => 'Componente de prueba', 'tipo' => 'modulo', 'origen' => 'manual',
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function persona(string ...$permisos): User
    {
        $u = User::factory()->create();
        foreach ($permisos ?: ['view', 'evaluar', 'certificar'] as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function cumplir(User $persona, string $version = 'V1.0'): void
    {
        $e = app(EvidenciaComponentes::class)->registrar($this->componente, [
            'tipo' => 'validacion_manual', 'fecha' => now()->toDateString(), 'origen' => 'Revisión en pantalla',
            'alcance' => 'Flujo principal', 'version' => $version, 'vigente_hasta' => now()->addMonth()->toDateString(),
        ], $persona);
        app(EvaluacionComponentes::class)->registrar(
            $this->componente, 'funcional.flujo_principal', 'cumple', null, $persona, [$e->id]
        );
    }

    private function certificar(array $extra = [])
    {
        return $this->postJson(self::BASE . "/certificaciones/componentes/{$this->componente->id}", $extra + [
            'version' => 'V1.0', 'nota' => 'Revisado y aprobado', 'confirmo' => true,
        ]);
    }

    private function revalidar(array $extra = [])
    {
        return $this->postJson(self::BASE . "/evaluaciones/componentes/{$this->componente->id}/revalidacion", $extra + [
            'motivo' => 'cambio_relevante', 'detalle' => 'Cambió el flujo principal',
        ]);
    }

    public function test_una_persona_con_permiso_certifica_y_queda_registrado_quien(): void
    {
        $persona = $this->persona();
        $this->cumplir($persona);
        $this->actingAs($persona);

        $this->certificar(['commit' => 'abc1234'])->assertCreated();

        $c = DevctlCertification::sole();
        $this->assertSame(
            ['V1.0', 'vigente', $persona->id, $persona->login_user],
            [$c->version, $c->estado, $c->certificada_por_id, $c->certificada_por_login]
        );
        $this->assertNotNull($c->certificada_at);
        $this->assertNotEmpty($c->resumen['evaluaciones']);
        $this->assertSame('V1.0', $this->componente->fresh()->version_actual);
        $this->assertSame(1, DevctlComponentHistory::where('evento', 'certificado')->count());

        $this->certificar()->assertStatus(422)->assertJsonValidationErrors('version');
    }

    public function test_sin_permiso_o_sin_confirmar_no_certifica(): void
    {
        $this->cumplir($this->persona());

        $this->actingAs($this->persona('view', 'evaluar'));
        $this->certificar()->assertForbidden();

        $this->actingAs($this->persona());
        $this->certificar(['confirmo' => false])->assertStatus(422);
        $this->assertSame(0, DevctlCertification::count());
    }

    public function test_sin_sesion_web_o_con_token_no_certifica(): void
    {
        $persona = $this->persona();
        $this->cumplir($persona);

        $this->certificar()->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer ficticio')->certificar()->assertUnauthorized();
        // Ni siquiera con sesión, si la petición llega con token.
        $this->actingAs($persona)->withHeader('Authorization', 'Bearer ficticio')->certificar()->assertForbidden();
        $this->assertSame(0, DevctlCertification::count());
    }

    public function test_desde_consola_o_un_agente_no_se_puede_certificar(): void
    {
        $persona = $this->persona();
        $this->cumplir($persona);
        auth()->guard('web')->setUser($persona); // como lo intentaría un tinker o un job

        try {
            app(CertificacionComponentes::class)->certificar($this->componente, 'V1.0', null, 'Aprobado');
            $this->fail('El servicio no debe certificar fuera de la ruta web.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        try {
            DevctlCertification::create([
                'component_id' => $this->componente->id, 'methodology_id' => 1, 'version' => 'V1.0', 'nota' => 'x',
                'resumen' => [], 'certificada_por_id' => $persona->id, 'certificada_por_login' => 'x',
                'certificada_at' => now(),
            ]);
            $this->fail('El modelo no debe crear certificaciones por fuera del servicio.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, DevctlCertification::count());
    }

    public function test_no_certifica_sin_criterios_con_bloqueos_o_sin_evidencia_vigente(): void
    {
        $persona = $this->persona();
        $this->actingAs($persona);
        $this->certificar()->assertStatus(422);

        $this->cumplir($persona);
        $this->certificar(['version' => 'V9.9'])->assertStatus(422); // evidencia de otra versión

        app(EvaluacionComponentes::class)
            ->registrar($this->componente, 'seguridad.autorizacion', 'no_cumple', null, $persona);
        $this->certificar()->assertStatus(422);
        $this->assertSame(0, DevctlCertification::count());
    }

    public function test_la_revalidacion_conserva_el_historial_y_exige_certificar_de_nuevo(): void
    {
        $persona = $this->persona();
        $this->cumplir($persona);
        $this->actingAs($persona);
        $this->certificar()->assertCreated();

        $this->revalidar(['version_nueva' => 'V2.0'])->assertOk()->assertJson(['pendientes' => 1]);

        $vieja = DevctlCertification::sole();
        $this->assertSame(
            ['pendiente_revalidacion', 'cambio_relevante', 'V1.0', $persona->id],
            [$vieja->estado, $vieja->revalidacion_motivo, $vieja->version, $vieja->certificada_por_id]
        );
        $this->assertSame('V2.0', $this->componente->fresh()->version_actual);
        $this->assertSame(1, DevctlComponentHistory::where('evento', 'pendiente_revalidacion')->count());

        // La evidencia anterior ya es histórica: no alcanza para certificar la nueva.
        $this->certificar(['version' => 'V2.0'])->assertStatus(422);
        $this->cumplir($persona, 'V2.0');
        $this->certificar(['version' => 'V2.0'])->assertCreated();
        $this->assertSame(2, DevctlCertification::count());

        foreach (['dependencia_critica', 'regresion'] as $motivo) {
            $this->revalidar(['motivo' => $motivo])->assertOk();
        }
        $this->assertSame(2, DevctlCertification::where('estado', 'pendiente_revalidacion')->count());
    }

    public function test_una_certificacion_no_se_edita_ni_se_borra_ni_vuelve_a_vigente(): void
    {
        $persona = $this->persona();
        $this->cumplir($persona);
        $this->actingAs($persona);
        $this->certificar()->assertCreated();
        $this->revalidar()->assertOk();

        foreach ([
            fn () => DevctlCertification::sole()->update(['estado' => 'vigente']),
            fn () => DevctlCertification::sole()->update(['nota' => 'otra']),
            fn () => DevctlCertification::sole()->delete(),
        ] as $accion) {
            try {
                $accion();
                $this->fail('Debió rechazarse.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_el_permiso_nace_solo_en_los_roles_de_acceso_total(): void
    {
        $roles = ['super-administrator', 'DESARROLLADOR'];
        foreach ($roles as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $migracion = require base_path(
            'app/Modules/Addons/Roadmap/migrations/2026_11_27_170200_create_roadmap_control_certify_permission.php'
        );
        $migracion->down();
        $migracion->up();
        $migracion->up();

        $permiso = Permission::where('name', 'roadmap.control.certificar')->where('guard_name', 'web')->sole();
        $this->assertEqualsCanonicalizing($roles, $permiso->roles()->pluck('name')->all());
    }
}
