<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Models\DevctlFeature;
use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2204 — mapa jerárquico de Control de desarrollo, dentro de una transacción que se deshace.
 * Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlMapaApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const MAPA = '/api/roadmap/control/mapa';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        DB::table('devctl_component_items')->delete();
        DB::table('devctl_component_history')->delete();
        DB::table('devctl_features')->delete();
        DB::table('devctl_assessment_evidences')->delete();
        DB::table('devctl_certifications')->delete();
        DB::table('devctl_evidences')->delete();
        DB::table('devctl_assessments')->delete();
        DB::table('devctl_components')->update(['padre_id' => null]);
        DB::table('devctl_components')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'roadmap.control.view', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function entrar(bool $conPermiso = true): void
    {
        $sufijo = uniqid();
        $u = User::forceCreate([
            'name' => 'Prueba', 'login_user' => "devctl_{$sufijo}", 'email' => "devctl_{$sufijo}@example.test",
            'password' => 'x',
        ]);
        if ($conPermiso) {
            $u->givePermissionTo('roadmap.control.view');
        }
        $this->actingAs($u);
    }

    private function componente(string $clave, array $extra = []): DevctlComponent
    {
        return DevctlComponent::create($extra + [
            'clave' => $clave, 'nombre' => ucfirst($clave), 'tipo' => 'modulo', 'origen' => 'carpeta',
            'clasificacion' => 'candidato',
        ])->refresh();
    }

    private function vincular(DevctlComponent $c, string $titulo, string $estado, string $status = 'pending'): int
    {
        $item = RoadmapItem::create(['title' => $titulo]);
        if ($status === 'done') {
            // Directo a la tabla: el cierre real pasa por compuertas que no vienen al caso.
            DB::table('roadmap_items')->where('id', $item->id)->update(['status' => 'done', 'estado_aprobacion' => 'completado']);
        }
        DB::table('devctl_component_items')->insert([
            'component_id' => $c->id, 'roadmap_item_id' => $item->id, 'estado' => $estado,
        ]);

        return $item->id;
    }

    private function evaluar(DevctlComponent $c, string $resultado): string
    {
        $m = DevctlMethodology::activa();
        $criterio = $m->criterios()->get()->first(fn ($x) => $x->aplicaA($c->tipo));
        DB::table('devctl_assessments')->insert([
            'component_id' => $c->id, 'methodology_id' => $m->id, 'criterion_id' => $criterio->id,
            'criterio_clave' => $criterio->clave, 'criterio_huella' => $criterio->huella(),
            'resultado' => $resultado, 'evaluado_por_id' => auth()->id(),
        ]);

        return $criterio->clave;
    }

    private function nodo(string $nodo, string $extra = '')
    {
        return $this->getJson(self::MAPA . '?nodo=' . rawurlencode($nodo) . $extra);
    }

    public function test_exige_sesion_permiso_y_que_este_habilitada(): void
    {
        $this->getJson(self::MAPA)->assertUnauthorized();

        $this->entrar(false);
        $this->getJson(self::MAPA)->assertForbidden();

        $this->entrar();
        $this->getJson(self::MAPA)->assertOk();
        config()->set('roadmap_control.habilitado', false);
        $this->getJson(self::MAPA)->assertNotFound();
    }

    public function test_la_raiz_agrupa_por_area_con_conteos_y_sin_porcentajes(): void
    {
        $this->entrar();
        $padre = $this->componente('alfa', ['area' => 'Zona A', 'clasificacion' => 'confirmado']);
        $this->componente('beta', ['area' => 'Zona A', 'tipo' => 'compartido']);
        $this->componente('gama');
        $this->componente('hija', ['padre_id' => $padre->id]);
        $this->evaluar($padre, 'cumple');

        $r = $this->getJson(self::MAPA)->assertOk();
        $r->assertJsonPath('padre.nombre', 'MegaISP')->assertJsonPath('padre.resumen.total', 4)
            ->assertJsonPath('padre.resumen.evaluados', 1)->assertJsonPath('paginacion.total', 2)
            ->assertJsonPath('nodos.0.id', 'area:Zona A')->assertJsonPath('nodos.0.resumen.total', 2)
            ->assertJsonPath('nodos.0.resumen.confirmados', 1)->assertJsonPath('nodos.0.resumen.candidatos', 1)
            ->assertJsonPath('nodos.0.resumen.compartidos', 1)
            ->assertJsonPath('nodos.1.id', 'area:')->assertJsonPath('nodos.1.nombre', 'Sin área asignada')
            // El subcomponente cuelga de su padre, no del área.
            ->assertJsonPath('nodos.1.resumen.total', 1)
            ->assertJsonPath('sin_fuente', ['congelado', 'abandonado']);
        $this->assertStringNotContainsString('madurez', $r->getContent());
    }

    public function test_el_area_lista_sus_componentes_y_lo_no_evaluado_es_null(): void
    {
        $this->entrar();
        $sin = $this->componente('alfa');
        $con = $this->componente('beta');
        $vacio = $this->componente('gama');
        $clave = $this->evaluar($con, 'no_cumple');
        $this->evaluar($vacio, 'no_evaluado');
        $this->vincular($con, 'Pendiente de beta', 'confirmado');
        $this->vincular($con, 'Cerrado de beta', 'confirmado', 'done');
        $this->vincular($con, 'Sugerido de beta', 'sugerido');

        $r = $this->nodo('area:')->assertOk();
        $r->assertJsonPath('nodos.0.componente_id', $sin->id)
            ->assertJsonPath('nodos.0.cobertura', null)
            ->assertJsonPath('nodos.0.verificado', null)->assertJsonPath('nodos.0.bloqueos', null)
            ->assertJsonPath('nodos.0.pendientes', null)
            ->assertJsonPath('nodos.0.estado_desarrollo', 'sin_informacion')
            ->assertJsonPath('nodos.1.pendientes', 1)
            ->assertJsonPath('nodos.2.cobertura', null)->assertJsonPath('nodos.2.bloqueos', null);
        // Evaluado sin evidencia: la confianza en cero es un dato, distinto de «sin información».
        $this->assertNotNull($r->json('nodos.1.verificado'));
        $this->assertSame(0, (int) $r->json('nodos.1.verificado'));
        $this->assertGreaterThan(0, $r->json('nodos.1.cobertura'));
        $this->assertStringNotContainsString('madurez', $r->getContent());
        $this->assertIsInt($r->json('nodos.1.bloqueos'), $clave);

        $this->nodo('area:No existe')->assertNotFound();
    }

    public function test_un_componente_trae_grupos_subcomponentes_funcionalidades_y_tareas(): void
    {
        $this->entrar();
        $c = $this->componente('alfa');
        $hija = $this->componente('hija', ['padre_id' => $c->id]);
        DevctlFeature::create(['component_id' => $c->id, 'nombre' => 'Exportar', 'estado' => 'entregada', 'comprometida' => true]);
        $cerrado = $this->vincular($c, 'Cerrado', 'confirmado', 'done');
        $abierto = $this->vincular($c, 'Abierto', 'confirmado');
        $this->vincular($c, 'Rechazado', 'rechazado');

        $this->nodo("comp:{$c->id}")->assertOk()
            ->assertJsonPath('fijos.0.id', "func:{$c->id}")->assertJsonPath('fijos.0.tiene_hijos', true)
            ->assertJsonPath('fijos.1.id', "tareas:{$c->id}")->assertJsonPath('fijos.1.nota', '2 confirmada(s)')
            ->assertJsonPath('fijos.2.grupo', 'evidencias')->assertJsonPath('fijos.2.tiene_hijos', false)
            ->assertJsonPath('nodos.0.componente_id', $hija->id)->assertJsonPath('paginacion.total', 1);

        $this->nodo("func:{$c->id}")->assertOk()
            ->assertJsonPath('nodos.0.nombre', 'Exportar')->assertJsonPath('nodos.0.estado', 'entregada');
        $r = $this->nodo("tareas:{$c->id}")->assertOk()->assertJsonPath('paginacion.total', 2)
            ->assertJsonPath('nodos.0.item_id', $abierto)->assertJsonPath('nodos.1.item_id', $cerrado);
        $this->assertArrayNotHasKey('log', $r->json('nodos.0'));

        DevctlEvidence::create([
            'component_id' => $c->id, 'tipo' => 'medicion', 'fecha' => now()->toDateString(), 'origen' => 'Medición genérica',
            'alcance' => 'Texto del alcance', 'version' => '1.0', 'vigente_hasta' => now()->addMonth()->toDateString(),
            'registrada_por_id' => auth()->id(),
        ]);
        $this->nodo("comp:{$c->id}")->assertJsonPath('fijos.2.tiene_hijos', true)->assertJsonPath('fijos.2.nota', '1 registrada(s)');
        $e = $this->nodo("evidencias:{$c->id}")->assertOk()
            ->assertJsonPath('nodos.0.nombre', 'Medición genérica')->assertJsonPath('nodos.0.estado', 'vigente');
        $this->assertStringNotContainsString('Texto del alcance', $e->getContent());

        $this->nodo("comp:{$hija->id}")->assertJsonPath('fijos.0.tiene_hijos', false)
            ->assertJsonPath('fijos.1.nota', 'Sin información: no hay items confirmados');

        foreach (['comp:999999999', 'func:999999999', 'tareas:999999999', 'evidencias:999999999'] as $inexistente) {
            $this->nodo($inexistente)->assertNotFound();
        }
        $this->nodo('otra:1')->assertStatus(422);
    }

    public function test_buscar_y_filtrar_devuelve_resultados_planos_con_ubicacion(): void
    {
        $this->entrar();
        $padre = $this->componente('alfa', ['area' => 'Zona A', 'clasificacion' => 'confirmado']);
        $hija = $this->componente('zzhija', ['padre_id' => $padre->id, 'tipo' => 'compartido']);
        $this->componente('viejo', ['desaparecido_at' => now()]);
        DevctlFeature::create(['component_id' => $padre->id, 'nombre' => 'Conciliar saldos']);

        $this->getJson(self::MAPA . '?q=zzhija')->assertOk()->assertJsonPath('busqueda', true)
            ->assertJsonPath('paginacion.total', 1)->assertJsonPath('nodos.0.componente_id', $hija->id)
            ->assertJsonPath('nodos.0.ubicacion', 'Sin área asignada › Alfa');
        $this->getJson(self::MAPA . '?q=Conciliar')->assertJsonPath('nodos.0.componente_id', $padre->id);
        $this->getJson(self::MAPA . '?q=%25')->assertJsonPath('paginacion.total', 0);
        $this->getJson(self::MAPA . '?clasificacion=confirmado')->assertJsonPath('paginacion.total', 1);
        $this->getJson(self::MAPA . '?marca=compartido')->assertJsonPath('nodos.0.componente_id', $hija->id);
        $this->getJson(self::MAPA . '?marca=desaparecido')->assertJsonPath('paginacion.total', 1);
        // No hay fuente para «congelado»: no se ofrece como filtro que responda cero.
        $this->getJson(self::MAPA . '?marca=congelado')->assertStatus(422);
    }

    public function test_con_mil_nodos_carga_por_nivel_con_las_mismas_consultas(): void
    {
        $this->entrar();
        $medir = function (string $url): array {
            $this->getJson($url)->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $inicio = microtime(true);
            $r = $this->getJson($url)->assertOk();
            $ms = (microtime(true) - $inicio) * 1000;
            DB::disableQueryLog();

            return [count(DB::getQueryLog()), $ms, strlen($r->getContent()), $r];
        };

        $primero = $this->componente('generico0001');
        $urls = [
            'raiz'       => self::MAPA,
            'area'       => self::MAPA . '?nodo=area%3A&por_pagina=100',
            'componente' => self::MAPA . "?nodo=comp%3A{$primero->id}&por_pagina=100",
            'busqueda'   => self::MAPA . '?q=generico&por_pagina=100',
        ];
        $conUno = array_map($medir, $urls);

        DB::table('devctl_components')->insert(array_map(fn ($n) => [
            'clave' => sprintf('generico%04d', $n), 'nombre' => sprintf('Generico %04d', $n), 'tipo' => 'modulo',
            'origen' => 'carpeta', 'clasificacion' => 'candidato',
            // 100 cuelgan del primero para que también ese nivel tenga una página llena.
            'padre_id' => $n <= 101 ? $primero->id : null,
        ], range(2, 1000)));
        DB::table('devctl_components')->where('id', '!=', $primero->id)->whereNull('padre_id')
            ->orderBy('id')->limit(100)->pluck('id')
            ->each(fn ($id) => $this->evaluar(DevctlComponent::find($id), 'cumple'));

        foreach ($urls as $nombre => $url) {
            [$consultas, $ms, $bytes, $r] = $medir($url);
            fwrite(STDERR, sprintf(
                "\n[mapa 1000] %-10s consultas %d (con 1 nodo: %d) · %.0f ms · %.1f KB · %d nodos",
                $nombre, $consultas, $conUno[$nombre][0], $ms, $bytes / 1024, count($r->json('nodos'))
            ));
            $this->assertLessThanOrEqual(100, count($r->json('nodos')), $nombre);
            // Con evaluaciones se lee algo más que vacío, pero nunca una consulta por nodo.
            $this->assertLessThanOrEqual($conUno[$nombre][0] + 1, $consultas, $nombre);
            $this->assertLessThan(2000, $ms, $nombre);
        }
        $this->getJson($urls['raiz'])->assertJsonPath('padre.resumen.total', 1000);
        $this->getJson($urls['area'])->assertJsonPath('paginacion.total', 900);
    }
}
