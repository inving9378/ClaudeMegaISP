<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlAssessment;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Services\Control\EvaluacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\FiltroTextoSensible;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2202 — evidencias, vigencia, confianza y filtro de datos sensibles, en una transacción que se
 * deshace. Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlEvidenciasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    private const CRITERIO = 'funcional.flujo_principal';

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
        foreach (['view', 'evaluar'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }

        $this->componente = DevctlComponent::create([
            'clave' => 'prueba:evidencias', 'nombre' => 'Componente de prueba', 'tipo' => 'modulo', 'origen' => 'manual',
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
        foreach ($permisos as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function datos(array $extra = []): array
    {
        return $extra + [
            'tipo' => 'prueba_automatica', 'fecha' => now()->toDateString(), 'origen' => 'tests/Feature/EjemploTest.php',
            'alcance' => 'Flujo principal; no cubre importaciones.', 'version' => 'V1.0',
            'vigente_hasta' => now()->addMonth()->toDateString(),
        ];
    }

    private function url(string $sufijo): string
    {
        return self::BASE . "/evaluaciones/componentes/{$this->componente->id}/{$sufijo}";
    }

    private function capturar(array $extra = []): int
    {
        return $this->postJson($this->url('evidencias'), $this->datos($extra))->assertCreated()->json('id');
    }

    private function calificar(array $evidencias, string $resultado = 'cumple')
    {
        return $this->postJson($this->url('criterios'), [
            'criterio' => self::CRITERIO, 'resultado' => $resultado, 'evidencias' => $evidencias,
        ]);
    }

    private function calidad(): array
    {
        return $this->getJson(self::BASE . "/componentes/{$this->componente->id}/calidad")->assertOk()->json();
    }

    public function test_capturar_y_consultar_exige_permiso(): void
    {
        $this->actingAs($this->persona('view'));
        $this->postJson($this->url('evidencias'), $this->datos())->assertForbidden();
        $this->calificar([])->assertForbidden();
        $this->postJson($this->url('revalidacion'), ['motivo' => 'regresion', 'detalle' => 'Falló'])->assertForbidden();

        $this->actingAs($this->persona());
        $this->getJson(self::BASE . "/componentes/{$this->componente->id}/calidad")->assertForbidden();
        $this->assertSame(0, DevctlEvidence::count());
    }

    public function test_la_evidencia_se_consulta_en_el_expediente_y_no_se_edita(): void
    {
        $persona = $this->persona('view', 'evaluar');
        $this->actingAs($persona);
        $id = $this->capturar(['commit' => 'abc1234']);

        $e = $this->calidad()['evidencias'][0];
        $this->assertSame([$id, 'V1.0', 'abc1234', 'vigente'], [$e['id'], $e['version'], $e['commit'], $e['vigencia']]);
        $this->assertSame($persona->id, DevctlEvidence::find($id)->registrada_por_id);

        $this->expectException(LogicException::class);
        DevctlEvidence::find($id)->update(['alcance' => 'otro']);
    }

    public function test_cumple_exige_evidencia_vigente_y_del_mismo_componente(): void
    {
        $this->actingAs($this->persona('view', 'evaluar'));

        $this->calificar([])->assertStatus(422)->assertJsonValidationErrors('evidencias');

        $vencida = $this->capturar([
            'fecha' => now()->subMonths(2)->toDateString(), 'vigente_hasta' => now()->subDay()->toDateString(),
        ]);
        $this->calificar([$vencida])->assertStatus(422);

        $otro = DevctlComponent::create(['clave' => 'prueba:otro', 'nombre' => 'Otro', 'tipo' => 'modulo', 'origen' => 'manual']);
        $ajena = DevctlEvidence::create($this->datos(['component_id' => $otro->id, 'registrada_por_id' => 1]));
        $this->calificar([$ajena->id])->assertStatus(422);

        $this->componente->update(['version_actual' => 'V2.0']);
        $this->calificar([$this->capturar()])->assertStatus(422);
        $this->assertSame(0, DevctlAssessment::count());

        $this->calificar([$this->capturar(['version' => 'v2.0'])])->assertCreated();
        // Sin «cumple» no se exige evidencia.
        $this->calificar([], 'parcial')->assertCreated();
    }

    public function test_evidencia_vencida_o_de_otra_version_es_historica_y_baja_la_confianza(): void
    {
        $this->actingAs($this->persona('view', 'evaluar'));
        $this->calificar([$this->capturar()])->assertCreated();
        $this->assertEquals(100, $this->calidad()['calculo']['confianza']['porcentaje']);

        $this->componente->update(['version_actual' => 'V2.0']);
        $d = $this->calidad();
        $this->assertSame('historica', $d['evidencias'][0]['vigencia']);
        $this->assertEquals(0, $d['calculo']['confianza']['porcentaje']);

        $this->componente->update(['version_actual' => 'V1.0']);
        $this->travel(2)->months();
        $d = $this->calidad();
        $this->assertSame('historica', $d['evidencias'][0]['vigencia']);
        $this->assertEquals(0, $d['calculo']['confianza']['porcentaje']);
        // La calificación se conserva: solo baja la confianza.
        $criterio = collect($d['calculo']['criterios'])->firstWhere('clave', self::CRITERIO);
        $this->assertSame(['cumple', 'historica'], [$criterio['resultado'], $criterio['evidencia']]);
    }

    public function test_sin_evaluaciones_la_confianza_es_sin_informacion_y_no_cero(): void
    {
        $this->actingAs($this->persona('view'));

        $confianza = $this->calidad()['calculo']['confianza'];
        $this->assertSame('sin_informacion', $confianza['estado']);
        $this->assertNull($confianza['porcentaje']);
    }

    public function test_los_textos_con_secretos_o_datos_personales_se_rechazan(): void
    {
        $this->actingAs($this->persona('view', 'evaluar'));
        // Armados por partes: el repositorio no debe contener nada que parezca un secreto.
        $malos = [
            'sk-' . str_repeat('a1', 12),
            'ghp_' . str_repeat('A1b2', 8),
            'AKIA' . str_repeat('Z', 16),
            '-----BEGIN RSA ' . 'PRIVATE KEY-----',
            'password' . '=Hola1234',
            'Contraseña' . ': secreta99',
            'API_KEY' . ' => "abcd1234"',
            'https://usuario' . ':clave@example.test/ruta',
            str_repeat('aB3d', 10),
            'persona' . '@example.test',
            'llamar al ' . '55 0000 0000',
            'tarjeta ' . '4111 1111 1111 1111',
            'XEXX' . '010101HNEXXXA4',
            'XAXX' . '010101000',
        ];
        foreach ($malos as $texto) {
            foreach (['origen', 'alcance', 'referencia'] as $campo) {
                $this->postJson($this->url('evidencias'), $this->datos([$campo => "Ver {$texto}"]))
                    ->assertStatus(422)->assertJsonValidationErrors($campo);
            }
        }
        $this->postJson($this->url('criterios'), [
            'criterio' => self::CRITERIO, 'resultado' => 'no_cumple', 'justificacion' => $malos[4],
        ])->assertStatus(422)->assertJsonValidationErrors('justificacion');
        $this->postJson($this->url('revalidacion'), ['motivo' => 'regresion', 'detalle' => $malos[0]])
            ->assertStatus(422)->assertJsonValidationErrors('detalle');

        $this->assertSame(0, DevctlEvidence::count());
        $this->assertSame(0, DevctlAssessment::count());
    }

    public function test_el_filtro_deja_pasar_texto_tecnico_normal(): void
    {
        $filtro = new FiltroTextoSensible();
        foreach ([
            'tests/Feature/Roadmap/ControlEvidenciasTest.php: 7 pruebas el 2026-11-27 09:15',
            'Commit 23b71991d5c0a1b2c3d4e5f60718293a4b5c6d7e en main, versión V1.101',
            'Se revisó el token de sesión y la contraseña se guarda con bcrypt.',
            'Medición de 1,200 consultas en 350 ms; item #2202.',
        ] as $texto) {
            $this->assertNull($filtro->detectar($texto), $texto);
        }
    }

    public function test_evaluar_desde_el_servicio_sigue_funcionando_sin_evidencia_si_no_es_cumple(): void
    {
        $e = app(EvaluacionComponentes::class)
            ->registrar($this->componente, self::CRITERIO, 'no_cumple', null, $this->persona('evaluar'));

        $this->assertSame('no_cumple', $e->resultado);
    }
}
