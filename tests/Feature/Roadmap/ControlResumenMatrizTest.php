<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Services\Control\EvaluacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\EvidenciaComponentes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2203 — resumen ejecutivo, matriz de madurez y exportación, en una transacción que se deshace.
 * Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlResumenMatrizTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    private const CRITERIO = 'funcional.flujo_principal';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        foreach ([
            'devctl_assessment_evidences', 'devctl_assessments', 'devctl_certifications', 'devctl_evidences',
            'devctl_features', 'devctl_component_items', 'devctl_component_history',
        ] as $tabla) {
            DB::table($tabla)->delete();
        }
        DB::table('devctl_components')->update(['padre_id' => null]);
        DB::table('devctl_components')->delete();
        DB::table('devctl_methodologies')->delete();
        (require base_path('app/Modules/Addons/Roadmap/migrations/2026_11_27_160400_seed_devctl_initial_methodology.php'))->up();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'evaluar', 'exportar'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }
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

    private function componente(string $clave, array $extra = []): DevctlComponent
    {
        return DevctlComponent::create($extra + [
            'clave' => "prueba:{$clave}", 'nombre' => "Componente {$clave}", 'tipo' => 'modulo', 'origen' => 'manual',
            'clasificacion' => 'confirmado',
        ]);
    }

    private function calificar(DevctlComponent $c, User $persona, string $resultado, string $alcance = 'Flujo principal'): void
    {
        $e = app(EvidenciaComponentes::class)->registrar($c, [
            'tipo' => 'validacion_manual', 'fecha' => now()->toDateString(), 'origen' => 'Revisión en pantalla',
            'alcance' => $alcance, 'version' => 'V1.0', 'vigente_hasta' => now()->addMonth()->toDateString(),
        ], $persona);
        app(EvaluacionComponentes::class)->registrar($c, self::CRITERIO, $resultado, null, $persona, [$e->id]);
    }

    private function avance(DevctlComponent $c, string ...$estados): void
    {
        foreach ($estados as $i => $estado) {
            $c->funcionalidades()->create(['nombre' => "Funcionalidad {$i}", 'comprometida' => true, 'estado' => $estado]);
        }
    }

    private function resumen(): array
    {
        return $this->getJson(self::BASE . '/tablero/resumen')->assertOk()->json();
    }

    private function matriz(array $filtro = []): array
    {
        return $this->getJson(self::BASE . '/tablero/matriz?' . http_build_query($filtro + ['por_pagina' => 100]))
            ->assertOk()->json();
    }

    private function indicador(array $resumen, string $grupo, string $clave): int
    {
        return collect($resumen['grupos'][$grupo])->firstWhere('clave', $clave)['total'];
    }

    /** Un inventario variado: evaluado, sin evaluar, con avance, con riesgo y fuera del producto. */
    private function inventario(User $persona): array
    {
        $a = $this->componente('a', ['criticidad' => 'alta']);
        $this->calificar($a, $persona, 'cumple');
        $this->avance($a, 'entregada', 'pendiente');
        $b = $this->componente('b', ['clasificacion' => 'candidato', 'desaparecido_at' => now()]);
        $this->calificar($b, $persona, 'no_cumple');
        $c = $this->componente('c', ['clasificacion' => 'candidato']);
        $this->avance($c, 'pendiente');
        $d = $this->componente('d', ['clasificacion' => 'excluido', 'criticidad' => 'critica']);

        return [$a, $b, $c, $d];
    }

    public function test_ver_y_exportar_exigen_su_permiso(): void
    {
        $c = $this->componente('a');
        $rutas = ['/tablero/resumen', '/tablero/matriz', "/tablero/matriz/{$c->id}/funcional", '/exportar?formato=csv'];

        $this->actingAs($this->persona('exportar'));
        foreach ($rutas as $ruta) {
            $this->getJson(self::BASE . $ruta)->assertForbidden();
        }

        $this->actingAs($this->persona('view'));
        $this->getJson(self::BASE . '/exportar?formato=csv')->assertForbidden();
        $this->getJson(self::BASE . '/exportar?formato=xlsx')->assertForbidden();
        $this->assertFalse($this->resumen()['puede']['exportar']);

        $this->actingAs($this->persona('view', 'exportar'));
        $this->assertTrue($this->matriz()['puede']['exportar']);
        $this->get(self::BASE . '/exportar?formato=csv')->assertOk()->assertDownload();
        $this->getJson(self::BASE . '/exportar?formato=pdf')->assertStatus(422);

        config()->set('roadmap_control.habilitado', false);
        $this->getJson(self::BASE . '/tablero/resumen')->assertNotFound();
    }

    public function test_sin_datos_dice_sin_informacion_y_no_cero(): void
    {
        $this->actingAs($this->persona('view'));
        $vacio = $this->resumen();
        $this->assertTrue($vacio['inventario_vacio']);
        $this->assertSame([], $vacio['puntos']);

        $this->componente('a');
        $r = $this->resumen();
        $this->assertSame(1, $this->indicador($r, 'cobertura', 'madurez.sin'));
        $this->assertSame(1, $this->indicador($r, 'produccion', 'produccion.sin_informacion'));
        $this->assertNull($r['areas'][0]['promedio']);
        $fila = $this->matriz()['filas'][0];
        $this->assertNull($fila['madurez']);
        $this->assertNull($fila['avance']);
        $this->assertSame('sin_informacion', $fila['dimensiones']['funcional']['estado']);

        DB::table('devctl_methodologies')->delete();
        $sin = $this->resumen();
        $this->assertNull($sin['metodologia']);
        $this->assertSame([], $sin['areas']);
        $this->assertNull($this->matriz()['filas'][0]['bloqueantes']);
    }

    public function test_cada_cifra_del_resumen_coincide_con_la_lista_a_la_que_enlaza(): void
    {
        $persona = $this->persona('view', 'evaluar');
        $this->actingAs($persona);
        $this->inventario($persona);
        $r = $this->resumen();

        $indicadores = collect($r['grupos'])->flatten(1)
            ->concat(collect($r['areas'])->flatMap(fn ($a) => array_values($a['estados'])));
        $this->assertGreaterThan(60, $indicadores->count());
        foreach ($indicadores as $i) {
            $this->assertSame($i['total'], $this->matriz($i['filtro'])['paginacion']['total'], $i['clave']);
        }

        $this->assertSame(4, $this->indicador($r, 'inventario', 'total'));
        $this->assertSame(3, $this->indicador($r, 'inventario', 'vigentes'));
        $this->assertSame(2, $this->indicador($r, 'cobertura', 'madurez.calculado'));
        $this->assertSame(1, $this->indicador($r, 'riesgos', 'riesgo.desaparecido'));
        $this->assertSame(1, $this->indicador($r, 'riesgos', 'riesgo.critico'));
        $this->assertSame(1, $this->indicador($r, 'avance_madurez', 'am.ambos'));
        $this->assertSame(['Componente a'], array_column($r['puntos'], 'nombre'));
        $this->assertEquals(50, $r['puntos'][0]['avance']);
    }

    public function test_el_promedio_por_area_espera_a_que_no_queden_candidatos_y_la_cifra_se_actualiza(): void
    {
        $persona = $this->persona('view', 'evaluar');
        $this->actingAs($persona);
        $a = $this->componente('a');
        $b = $this->componente('b', ['clasificacion' => 'candidato']);
        $this->calificar($a, $persona, 'cumple');

        $r = $this->resumen();
        $this->assertSame(1, $r['candidatos_pendientes']);
        $this->assertNull($r['areas'][0]['promedio']);

        $b->update(['clasificacion' => 'excluido']);
        $b->historial()->create(['evento' => 'revisado', 'origen' => 'persona', 'cambios' => []]);
        $r = $this->resumen();
        $this->assertSame('funcional', $r['areas'][0]['clave']);
        $this->assertEquals(50, $r['areas'][0]['promedio']);
        $this->assertSame(1, $r['areas'][0]['promedio_sobre']);

        // Una evaluación nueva se ve en la siguiente consulta, sin esperar a que venza la caché.
        $this->calificar($a, $persona, 'no_cumple');
        $this->assertEquals(0, $this->resumen()['areas'][0]['promedio']);
        $this->assertEquals(0, $this->matriz()['filas'][0]['dimensiones']['funcional']['porcentaje']);
    }

    public function test_la_celda_muestra_sus_criterios_y_evidencias(): void
    {
        $persona = $this->persona('view', 'evaluar');
        $this->actingAs($persona);
        $a = $this->componente('a');
        $this->calificar($a, $persona, 'cumple', 'Demuestra el alta');

        $celda = $this->getJson(self::BASE . "/tablero/matriz/{$a->id}/funcional")->assertOk()->json();
        $this->assertSame('funcional', $celda['dimension']['clave']);
        $criterios = collect($celda['criterios'])->keyBy('clave');
        $this->assertSame('cumple', $criterios[self::CRITERIO]['resultado']);
        $this->assertSame('Demuestra el alta', $criterios[self::CRITERIO]['evidencias'][0]['alcance']);
        $this->assertSame('vigente', $criterios[self::CRITERIO]['evidencias'][0]['vigencia']);
        $this->assertSame([], $criterios['funcional.comprometido']['evidencias']);

        $this->getJson(self::BASE . "/tablero/matriz/{$a->id}/inexistente")->assertNotFound();
    }

    public function test_la_exportacion_no_lleva_texto_libre_datos_sensibles_ni_formulas(): void
    {
        $persona = $this->persona('view', 'evaluar', 'exportar');
        $this->actingAs($persona);
        $a = $this->componente('a', ['ruta' => 'ruta/interna/secreta']);
        $this->calificar($a, $persona, 'no_cumple', 'TEXTO-LIBRE-DE-EVIDENCIA');
        $this->componente('b', ['nombre' => 'Contacto persona@example.com']);
        $this->componente('c', ['nombre' => '=HYPERLINK("x")']);

        $csv = file_get_contents($this->get(self::BASE . '/exportar?formato=csv')->assertOk()->baseResponse->getFile()->getPathname());
        foreach (['TEXTO-LIBRE-DE-EVIDENCIA', 'ruta/interna/secreta', 'persona@example.com', 'Revisión en pantalla', $persona->login_user] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $csv);
        }
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv); // sin BOM Excel rompe los acentos
        $filas = array_map(fn ($l) => str_getcsv($l), array_filter(preg_split('/\r?\n/', substr($csv, 3))));
        $this->assertCount(4, $filas);
        $porId = collect(array_slice($filas, 1))->map(fn ($f) => array_combine($filas[0], $f))->keyBy('Id');
        $this->assertSame('0', $porId['prueba:a']['Cumplimiento funcional %']);
        $this->assertSame('sin información', $porId['prueba:b']['Madurez %']);
        $this->assertStringContainsString('[omitido', $porId['prueba:b']['Componente']);
        $this->assertSame('\'=HYPERLINK("x")', $porId['prueba:c']['Componente']);

        // El filtro de la matriz también acota el archivo.
        $filtrado = $this->get(self::BASE . '/exportar?formato=csv&madurez=calculado')->assertOk();
        $this->assertSame(2, count(array_filter(preg_split('/\r?\n/', file_get_contents($filtrado->baseResponse->getFile()->getPathname())))));

        $xlsx = $this->get(self::BASE . '/exportar?formato=xlsx')->assertOk()->baseResponse->getFile()->getPathname();
        $libro = IOFactory::createReader('Xlsx')->load($xlsx);
        $this->assertSame(['Matriz', 'Criterios'], $libro->getSheetNames());
        $texto = json_encode(array_map(fn ($h) => $h->toArray(), $libro->getAllSheets()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['TEXTO-LIBRE-DE-EVIDENCIA', 'ruta/interna/secreta', 'persona@example.com'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $texto);
        }
        $this->assertStringContainsString(self::CRITERIO, $texto);
    }

    public function test_las_consultas_no_crecen_con_300_componentes(): void
    {
        $persona = $this->persona('view', 'evaluar', 'exportar');
        $this->actingAs($persona);
        $this->inventario($persona);
        $this->resumen(); // calienta permisos y sesión

        $rutas = ['/tablero/resumen', '/tablero/matriz', '/exportar?formato=csv'];
        $medir = function (string $ruta): int {
            cache()->flush();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(self::BASE . $ruta, ['Accept' => 'application/json'])->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        array_map($medir, $rutas);
        $pocos = array_map($medir, $rutas);

        for ($i = 0; $i < 296; $i++) {
            $c = $this->componente("masivo-{$i}");
            if ($i % 10 === 0) {
                $this->calificar($c, $persona, 'cumple');
                $this->avance($c, 'entregada');
            }
        }
        $this->assertSame(300, DevctlComponent::count());
        $muchos = array_map($medir, $rutas);

        $this->assertSame($pocos, $muchos);
        $this->assertLessThanOrEqual(30, max($muchos), implode(',', $muchos));
        fwrite(STDERR, "\nconsultas resumen/matriz/exportar con 300 componentes: " . implode('/', $muchos) . "\n");

        // En caché solo queda la huella (y lo de autenticar).
        DB::flushQueryLog();
        $this->matriz();
        DB::enableQueryLog();
        $this->matriz();
        DB::disableQueryLog();
        $this->assertLessThan($muchos[1], count(DB::getQueryLog()));
    }
}
