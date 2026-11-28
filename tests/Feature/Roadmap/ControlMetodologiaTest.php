<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlAssessment;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Models\DevctlFeature;
use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use App\Modules\Addons\Roadmap\Services\Control\EvaluacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\MetodologiaInicial;
use App\Modules\Addons\Roadmap\Services\Control\MetodologiaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2201 — versiones de la metodología y evaluaciones append-only, en una transacción que se deshace.
 * Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlMetodologiaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERMISOS = ['roadmap.control.evaluar', 'roadmap.control.configurar'];

    private User $persona;

    private DevctlComponent $componente;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('devctl_assessment_evidences')->delete();
        DB::table('devctl_assessments')->delete();
        DB::table('devctl_certifications')->delete();
        DB::table('devctl_methodologies')->delete();
        $this->migracion('160400_seed_devctl_initial_methodology')->up();
        $this->migracion('160300_create_roadmap_control_evaluation_permissions')->up();

        $this->persona = $this->usuario();
        $this->persona->givePermissionTo(self::PERMISOS);

        $this->componente = DevctlComponent::create([
            'clave' => 'prueba:componente', 'nombre' => 'Componente de prueba', 'tipo' => 'modulo', 'origen' => 'manual',
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function migracion(string $nombre): object
    {
        return require base_path("app/Modules/Addons/Roadmap/migrations/2026_11_27_{$nombre}.php");
    }

    private function usuario(): User
    {
        return User::factory()->create();
    }

    private function evaluar(string $criterio, string $resultado, ?string $justificacion = null): DevctlAssessment
    {
        // Desde #2202 «cumple» exige una evidencia vigente.
        $evidencias = $resultado !== 'cumple' ? [] : [DevctlEvidence::create([
            'component_id' => $this->componente->id, 'tipo' => 'otro', 'fecha' => now(), 'origen' => 'prueba',
            'alcance' => 'prueba', 'version' => 'V1', 'vigente_hasta' => now()->addDay(),
            'registrada_por_id' => $this->persona->id,
        ])->id];

        return app(EvaluacionComponentes::class)
            ->registrar($this->componente, $criterio, $resultado, $justificacion, $this->persona, $evidencias);
    }

    private function calcular(): array
    {
        return app(EvaluacionComponentes::class)->calcular($this->componente);
    }

    private function nuevaVersion(array $definicion): DevctlMethodology
    {
        $s = app(MetodologiaService::class);

        return $s->activar($s->crearVersion($definicion, $this->persona->id));
    }

    private function assertRechaza(callable $accion): void
    {
        try {
            $accion();
        } catch (ValidationException|LogicException $e) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('Debió rechazarse.');
    }

    public function test_se_siembra_la_version_1_activa_con_niveles_sin_aprobar(): void
    {
        $this->migracion('160400_seed_devctl_initial_methodology')->up();

        $this->assertSame(1, DevctlMethodology::count());
        $m = DevctlMethodology::activa();
        $this->assertSame(1, $m->version);
        $this->assertFalse($m->nivelesAprobados());
        $this->assertSame(100.0, (float) $m->dimensiones->sum('peso'));
        $this->assertSame(count(MetodologiaInicial::definicion()['criterios']), $m->criterios->count());
    }

    public function test_sin_evaluaciones_no_hay_cifras_ni_niveles(): void
    {
        $r = $this->calcular();

        $this->assertSame('sin_informacion', $r['madurez']['estado']);
        $this->assertNull($r['madurez']['porcentaje']);
        $this->assertSame('pendiente_aprobacion', $r['nivel']['estado']);
    }

    public function test_las_evaluaciones_solo_se_agregan_y_vale_la_ultima(): void
    {
        $primera = $this->evaluar('funcional.flujo_principal', 'cumple');
        $this->evaluar('funcional.flujo_principal', 'no_cumple');

        $this->assertSame(2, DevctlAssessment::count());
        $this->assertRechaza(fn () => $primera->update(['resultado' => 'parcial']));
        $this->assertRechaza(fn () => $primera->delete());
        $this->assertSame(0.0, $this->calcular()['madurez']['porcentaje']);
    }

    public function test_evaluar_exige_permiso_justificacion_y_un_criterio_del_tipo(): void
    {
        $sinPermiso = $this->usuario();
        $s = app(EvaluacionComponentes::class);

        $this->assertRechaza(fn () => $s->registrar($this->componente, 'funcional.flujo_principal', 'cumple', null, $sinPermiso));
        $this->assertRechaza(fn () => $this->evaluar('funcional.flujo_principal', 'no_aplica', '   '));
        $this->assertRechaza(fn () => $this->evaluar('funcional.flujo_principal', 'excelente'));
        $this->assertRechaza(fn () => $this->evaluar('integraciones.limites_ia', 'cumple'));
        $this->assertRechaza(fn () => $this->evaluar('no.existe', 'cumple'));
        $this->assertSame(0, DevctlAssessment::count());
    }

    public function test_cambiar_la_metodologia_crea_version_sin_reescribir_evaluaciones(): void
    {
        $this->evaluar('funcional.flujo_principal', 'cumple');
        $this->evaluar('seguridad.autorizacion', 'cumple');
        $antes = DB::table('devctl_assessments')->orderBy('id')->get();
        $v1 = DevctlMethodology::activa();
        app(MetodologiaService::class)->aprobarNiveles($v1, $this->persona);

        $d = MetodologiaInicial::definicion();
        $d['criterios'][0]['nombre'] = 'Texto distinto del primer criterio';
        $v2 = $this->nuevaVersion($d);

        $this->assertSame(2, $v2->version);
        $this->assertSame('archivada', $v1->fresh()->estado);
        $this->assertSame(1, DevctlMethodology::where('estado', 'activa')->count());
        $this->assertFalse($v2->nivelesAprobados());
        $this->assertEquals($antes, DB::table('devctl_assessments')->orderBy('id')->get());

        $r = $this->calcular();
        $porClave = array_column($r['detalle'], null, 'clave');
        $this->assertSame(2, $r['metodologia_version']);
        $this->assertSame('no_evaluado', $porClave['funcional.flujo_principal']['resultado']);
        $this->assertSame('cumple', $porClave['seguridad.autorizacion']['resultado']);
    }

    public function test_una_version_guardada_no_se_edita(): void
    {
        $m = DevctlMethodology::activa();

        $this->assertRechaza(fn () => $m->update(['nombre' => 'Otro']));
        $this->assertRechaza(fn () => $m->dimensiones->first()->update(['peso' => 1]));
        $this->assertRechaza(fn () => $m->criterios->first()->update(['peso' => 9]));
        $this->assertRechaza(fn () => $m->criterios->first()->delete());
    }

    public function test_se_rechaza_una_definicion_incoherente(): void
    {
        $pesos = MetodologiaInicial::definicion();
        $pesos['dimensiones'][0]['peso'] = 30;
        $huerfano = MetodologiaInicial::definicion();
        $huerfano['criterios'][0]['dimension'] = 'inexistente';

        $this->assertRechaza(fn () => $this->nuevaVersion($pesos));
        $this->assertRechaza(fn () => $this->nuevaVersion($huerfano));
        $this->assertSame(1, DevctlMethodology::count());
    }

    public function test_los_niveles_se_muestran_solo_cuando_una_persona_con_permiso_los_aprueba(): void
    {
        $this->evaluar('funcional.flujo_principal', 'cumple');
        $m = DevctlMethodology::activa();
        $s = app(MetodologiaService::class);

        $this->assertRechaza(fn () => $s->aprobarNiveles($m, $this->usuario()));
        $this->assertSame('pendiente_aprobacion', $this->calcular()['nivel']['estado']);

        $s->aprobarNiveles($m, $this->persona);
        $this->assertSame('M1', $this->calcular()['nivel']['nivel']);
    }

    public function test_cerrar_tareas_no_puntua_y_las_funcionalidades_si_miden_avance(): void
    {
        DevctlFeature::create([
            'component_id' => $this->componente->id, 'nombre' => 'Una', 'comprometida' => true, 'estado' => 'entregada',
        ]);
        DevctlFeature::create([
            'component_id' => $this->componente->id, 'nombre' => 'Otra', 'comprometida' => true, 'estado' => 'pendiente',
        ]);
        $item = DB::table('roadmap_items')->insertGetId([
            'title' => 'Tarea de prueba', 'status' => 'done', 'estado_aprobacion' => 'completado',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('devctl_component_items')->insert([
            'component_id' => $this->componente->id, 'roadmap_item_id' => $item, 'estado' => 'confirmado',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->calcular();

        $this->assertSame(50.0, $r['avance_funcional']['porcentaje']);
        $this->assertSame('sin_informacion', $r['madurez']['estado']);
        $this->assertSame('sin_informacion', $r['cobertura']['estado']);
    }

    public function test_los_permisos_nuevos_son_solo_de_los_roles_de_acceso_total_y_reversibles(): void
    {
        foreach (['super-administrator', 'DESARROLLADOR'] as $n) {
            Role::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
        }
        $migracion = $this->migracion('160300_create_roadmap_control_evaluation_permissions');
        $migracion->down();
        $total = Permission::count();

        $migracion->up();
        $migracion->up();

        $this->assertSame($total + 2, Permission::count());
        foreach (self::PERMISOS as $permiso) {
            $roles = Permission::where('name', $permiso)->firstOrFail()->roles()->pluck('name')->all();
            $this->assertEqualsCanonicalizing(['super-administrator', 'DESARROLLADOR'], $roles, $permiso);
        }
        $manifiesto = json_decode(file_get_contents(base_path('app/Modules/Addons/Roadmap/module.json')), true);
        $this->assertSame([], array_diff(self::PERMISOS, array_column($manifiesto['permissions'], 'name')));
    }
}
