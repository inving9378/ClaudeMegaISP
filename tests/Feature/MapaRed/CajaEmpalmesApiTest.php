<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Support\PermisoCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2013 (tramo c de #2010) — API de empalmes, charolas, splitters y corte de la caja. Ejemplo de derivación del punto 5 por
 * la API y leído de vuelta. Datos genéricos («Troncal A»). Correr SOLO por nombre de archivo (megaisp_test).
 */
class CajaEmpalmesApiTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja;
    private int $ruta;
    private array $ent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $mk = fn (string $dialog, string $t) => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'classification' => 'project',
            'coords' => '[]', 'data' => json_encode(['name' => $t]), 'text' => $t, 'created_at' => $now, 'updated_at' => $now]);
        $this->caja = $mk('service_box', 'Caja A');
        $this->ruta = $mk('route', 'Troncal A');
        foreach (['izq' => 1, 'der' => 1] as $lado => $pos) {
            $this->ent[$lado] = DB::table('mapared_caja_entradas')->insertGetId(['layer_id' => $this->caja, 'lado' => $lado, 'posicion' => $pos, 'created_at' => $now, 'updated_at' => $now]);
        }
        $permisos = array_merge(['mapa_red_view', 'maps_service_box_edit', 'mapa_red.caja.view'], array_values(PermisoCaja::ACCIONES));
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba empalmes', 'login_user' => 'prueba_empalmes_caja', 'email' => 'prueba_empalmes_caja@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo($permisos);
        $this->actingAs($u);
    }

    private function url(string $s = ''): string
    {
        return "/mapa-red/api/cajas/{$this->caja}$s";
    }

    /** Cable de 24 hilos (buffer 1 y 2) en las dos entradas: la MISMA troncal. */
    private function cableEnAmbas(): void
    {
        $r = $this->postJson($this->url('/cables'), ['entrada_id' => $this->ent['izq'], 'ruta_id' => $this->ruta, 'numero_hilos' => 24]);
        $this->assertSame(201, $r->status(), $r->getContent());
        $this->assertSame(24, $r->json('hilos_creados'));
        $this->assertSame(24, $r->json('hilos_ligados'));
        $r = $this->postJson($this->url('/cables'), ['entrada_id' => $this->ent['der'], 'ruta_id' => $this->ruta]);
        $this->assertSame(0, $r->json('hilos_creados'), 'la troncal ya tenía hilos: no se duplican');
        $this->assertSame(24, $r->json('hilos_ligados'));
    }

    /** @return array<string,int> id de caja_hilo por "lado:buffer:numero" */
    private function hilos(): array
    {
        $out = [];
        foreach ($this->getJson($this->url('/completa'))->json('entradas') as $e) {
            foreach ($e['buffers'] as $b) {
                foreach ($b['hilos'] as $h) {
                    $out["{$e['lado']}:{$b['buffer']}:{$h['numero']}"] = $h['id'];
                }
            }
        }

        return $out;
    }

    public function test_sin_datos_nuevos_la_lectura_completa_no_calcula_potencias(): void
    {
        // #3227: sin entradas, splitters ni empalmes la pantalla no muestra cálculos y no se recorre la ruta de luz.
        $this->assertNotNull($this->getJson($this->url('/completa'))->assertOk()->json('calculos'));
        DB::table('mapared_caja_entradas')->where('layer_id', $this->caja)->delete();
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('calculos', null)->assertJsonPath('entradas', []);
    }

    public function test_la_lectura_completa_dice_que_paneles_se_muestran(): void
    {
        // #2418: paneles «Entrada» ocultos por clave. #2460: «Equipos y puertos» se fija aquí porque el .env del 80 la
        // apaga (las pruebas lo leen). #2458: «Fusiones» y sincronizar se retiraron; sus claves ya no viajan.
        config(['mapared.caja_empalme.mostrar_equipos' => true, 'mapared.caja_empalme.mostrar_paneles_entrada' => false]);
        $this->getJson($this->url('/completa'))->assertOk()
            ->assertJsonPath('caja_empalme', ['mostrar_equipos' => true, 'mostrar_paneles_entrada' => false]);
        config(['mapared.caja_empalme.mostrar_paneles_entrada' => true]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_empalme.mostrar_paneles_entrada', true);
    }

    public function test_la_lectura_completa_dice_si_se_muestra_equipos_y_puertos(): void
    {
        // #2460 nació visible; desde la V1.126 (orden de Irving, 9-dic: producción igual que dev) viene oculta por defecto.
        $this->assertMatchesRegularExpression(
            "/'mostrar_equipos' => filter_var\\(env\\('MAPARED_CAJA_MOSTRAR_EQUIPOS', false\\)/",
            file_get_contents(config_path('mapared.php'))
        );
        config(['mapared.caja_empalme.mostrar_equipos' => false]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_empalme.mostrar_equipos', false);
        config(['mapared.caja_empalme.mostrar_equipos' => true]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_empalme.mostrar_equipos', true);
    }

    public function test_la_lectura_completa_dice_si_la_caja_de_servicio_usa_la_vista_banderas(): void
    {
        // #2432: apagado por defecto; la clave de configuración lo enciende. La prueba fija la clave: el .env del 80
        // de dev la trae encendida (5-dic) y las pruebas corren en ese checkout.
        config(['mapared.caja_servicio.vista_banderas' => false]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_servicio_vista_banderas', false);
        config(['mapared.caja_servicio.vista_banderas' => true]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_servicio_vista_banderas', true);
    }

    public function test_la_lectura_completa_dice_si_se_muestra_la_derivacion_de_la_caja_de_servicio(): void
    {
        // #2454: oculta por defecto (pedido de Irving); la clave la regresa. La prueba fija la clave (el .env del 80 manda).
        config(['mapared.caja_servicio.mostrar_derivacion' => false]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_servicio_mostrar_derivacion', false);
        config(['mapared.caja_servicio.mostrar_derivacion' => true]);
        $this->getJson($this->url('/completa'))->assertOk()->assertJsonPath('caja_servicio_mostrar_derivacion', true);
    }

    public function test_derivacion_completa_por_la_api_y_lectura_de_vuelta(): void
    {
        $this->cableEnAmbas();
        $h = $this->hilos();
        $this->assertCount(48, $h);
        $cha = $this->postJson($this->url('/charolas'), ['capacidad' => 12])->assertStatus(201)->json('charola_id');
        $spl = $this->postJson($this->url('/splitters'), ['ratio' => '1:8', 'charola_id' => $cha]);
        $this->assertSame(201, $spl->status(), $spl->getContent());
        $sid = $spl->json('splitter_id');
        $this->assertSame(8, $spl->json('puertos'));

        // Buffer 1, hilo 12 (izq) → entrada del splitter (puerto 0); el extremo derecho queda libre.
        $r = $this->postJson($this->url('/empalmes'), ['union' => 'hilo_splitter', 'tipo' => 'fusion', 'charola_id' => $cha,
            'a' => ['caja_hilo_id' => $h['izq:1:12']], 'b' => ['splitter_id' => $sid, 'splitter_puerto' => 0]]);
        $this->assertSame(201, $r->status(), $r->getContent());
        $this->assertTrue($r->json('estimado'));
        // Buffer 2, hilos 1..4: puertos 1-4 lado izq, 5-8 lado der.
        for ($i = 1; $i <= 4; $i++) {
            foreach ([['izq', $i], ['der', $i + 4]] as [$lado, $puerto]) {
                $r = $this->postJson($this->url('/empalmes'), ['union' => 'hilo_splitter', 'tipo' => 'fusion', 'charola_id' => $cha,
                    'a' => ['caja_hilo_id' => $h["$lado:2:$i"]], 'b' => ['splitter_id' => $sid, 'splitter_puerto' => $puerto]]);
                $this->assertSame(201, $r->status(), $r->getContent());
            }
        }
        // #2087: ya no hay potencia supuesta; sin OLT ni medición las potencia_* van null, así que se captura la medida.
        DB::table('mapared_layers')->where('id', $this->caja)->update(['potencia_instalacion_dbm' => 5.0]);
        $c = $this->getJson($this->url('/completa'))->assertOk()->json();
        $this->assertCount(2, $c['entradas']);
        $this->assertCount(9, $c['empalmes']);
        $this->assertSame('1:8', $c['splitters'][0]['ratio']);
        $this->assertEquals(10.5, $c['splitters'][0]['perdida_insercion_db']);
        $this->assertNotNull($c['splitters'][0]['entrada_empalme_id']);
        $this->assertCount(8, array_filter($c['splitters'][0]['salidas'], fn ($s) => $s['empalme_id'] !== null));
        $libres = 0;
        foreach ($c['entradas'] as $e) {
            foreach ($e['buffers'] as $b) {
                foreach ($b['hilos'] as $x) {
                    $libres += $x['empalme_id'] === null ? 1 : 0;
                }
            }
        }
        $this->assertSame(48 - 9, $libres, 'los demás hilos pasan de largo, sin captura');
        $this->assertArrayHasKey('calculos', $c);
        // #2015: el cálculo (#2012) ya está conectado: 19 hilos de paso de largo y, con 5 dBm medidos en la caja,
        // -5.6 dBm en los 8 puertos del splitter (5 - 10.5 splitter - 0.1 fusión).
        $this->assertSame(19, $c['calculos']['hilos_creados_automaticamente']);
        $this->assertCount(8, $c['calculos']['splitters'][0]['puertos']);
        foreach ($c['calculos']['splitters'][0]['puertos'] as $pt) {
            $this->assertEqualsWithDelta(-5.6, $pt['potencia_dbm'], 0.001);
        }
        // El siguiente puerto libre del splitter ya es ninguno (0..8 ocupados salvo ninguno): los 8 usados.
        $this->assertNull($this->getJson($this->url("/sugerir-libre?splitter_id=$sid"))->json('puerto'));
    }

    public function test_un_hilo_no_puede_estar_en_dos_empalmes_ni_un_puerto_dos_veces(): void
    {
        $this->cableEnAmbas();
        $h = $this->hilos();
        $this->postJson($this->url('/empalmes'), ['union' => 'hilo_hilo', 'tipo' => 'fusion', 'a' => ['caja_hilo_id' => $h['izq:1:1']], 'b' => ['caja_hilo_id' => $h['der:1:1']]])->assertStatus(201);
        $r = $this->postJson($this->url('/empalmes'), ['union' => 'hilo_hilo', 'tipo' => 'fusion', 'a' => ['caja_hilo_id' => $h['izq:1:1']], 'b' => ['caja_hilo_id' => $h['der:1:2']]]);
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('ya está en otro empalme', $r->json('message'));
        $this->assertSame(1, DB::table('mapared_caja_empalmes')->where('layer_id', $this->caja)->count());

        $sid = $this->postJson($this->url('/splitters'), ['ratio' => '1:2'])->json('splitter_id');
        $d = fn ($hilo) => ['union' => 'hilo_splitter', 'tipo' => 'fusion', 'a' => ['caja_hilo_id' => $hilo], 'b' => ['splitter_id' => $sid, 'splitter_puerto' => 1]];
        $this->postJson($this->url('/empalmes'), $d($h['izq:1:3']))->assertStatus(201);
        $r = $this->postJson($this->url('/empalmes'), $d($h['izq:1:4']));
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('ya está empalmado', $r->json('message'));
        $this->assertSame(422, $this->postJson($this->url('/empalmes'), ['union' => 'hilo_hilo', 'tipo' => 'fusion', 'a' => ['caja_hilo_id' => $h['izq:1:5']], 'b' => ['caja_hilo_id' => 999999999]])->status());
    }

    public function test_el_lado_solo_puede_ser_izquierda_o_derecha(): void
    {
        $r = $this->postJson($this->url('/acciones/entrada-agregar'), ['lado' => 'centro']);
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('«izq» o «der»', $r->json('message'));
    }

    public function test_emparejar_un_buffer_completo_empareja_sus_12_hilos(): void
    {
        $this->cableEnAmbas();
        $r = $this->postJson($this->url('/empalmes/buffer'), ['buffer_a' => ['entrada_id' => $this->ent['izq'], 'buffer' => 1],
            'buffer_b' => ['entrada_id' => $this->ent['der'], 'buffer' => 2], 'tipo' => 'fusion']);
        $this->assertSame(201, $r->status(), $r->getContent());
        $this->assertSame(12, $r->json('total'));
        $emps = DB::table('mapared_caja_empalmes')->where('grupo', $r->json('grupo'))->where('union', 'buffer_buffer')->pluck('id');
        $this->assertCount(12, $emps);
        // hilo n de un buffer con hilo n del otro
        $e = \App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalme::with('extremos')->find($emps[4]);
        $nums = DB::table('mapared_caja_hilos as h')->join('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')
            ->whereIn('h.id', $e->extremos->pluck('caja_hilo_id'))->pluck('f.number')->all();
        $this->assertCount(1, array_unique($nums));
        // repetir falla completo (los hilos ya están empalmados) y no deja nada a medias
        $r = $this->postJson($this->url('/empalmes/buffer'), ['buffer_a' => ['entrada_id' => $this->ent['izq'], 'buffer' => 1], 'buffer_b' => ['entrada_id' => $this->ent['der'], 'buffer' => 1]]);
        $this->assertSame(422, $r->status());
        $this->assertSame(12, DB::table('mapared_caja_empalmes')->where('layer_id', $this->caja)->count());
    }

    public function test_editar_borrar_empalme_corte_y_sugerencia(): void
    {
        $this->cableEnAmbas();
        $h = $this->hilos();
        $id = $this->postJson($this->url('/empalmes'), ['union' => 'hilo_hilo', 'tipo' => 'fusion', 'a' => ['caja_hilo_id' => $h['izq:1:1']], 'b' => ['caja_hilo_id' => $h['der:1:1']]])->json('id');
        $r = $this->putJson($this->url("/empalmes/$id"), ['tipo' => 'mecanico', 'perdida_db' => 0.31]);
        $this->assertSame(200, $r->status(), $r->getContent());
        $this->assertFalse($r->json('estimado'));
        $this->assertEquals(0.31, $r->json('perdida_db'));
        $this->assertNotNull($r->json('medido_en'));
        // siguiente hilo libre salta el empalmado
        $s = $this->getJson($this->url("/sugerir-libre?entrada_id={$this->ent['izq']}&buffer=1"))->json('hilo');
        $this->assertSame(2, $s['number']);
        // un hilo empalmado no se marca en corte; uno libre sí, con distancia
        $this->assertSame(422, $this->postJson($this->url('/cortes'), ['hilo_id' => $h['izq:1:1'], 'distancia_m' => 10])->status());
        $c = $this->postJson($this->url('/cortes'), ['hilo_id' => $h['izq:1:12'], 'distancia_m' => 120.5]);
        $this->assertSame(200, $c->status(), $c->getContent());
        $this->assertEquals(120.5, DB::table('mapared_caja_hilos')->where('id', $h['izq:1:12'])->value('corte_distancia_m'));
        $this->assertSame(422, $this->postJson($this->url('/cortes'), ['hilo_id' => $h['izq:1:11'], 'distancia_m' => -3])->status());
        // borrar libera los hilos
        $this->deleteJson($this->url("/empalmes/$id"))->assertOk();
        $this->assertSame(0, DB::table('mapared_caja_empalmes')->where('id', $id)->count());
        $this->assertSame(0, DB::table('mapared_caja_empalme_extremos')->where('empalme_id', $id)->count());
        $this->assertSame('linea', DB::table('mapared_caja_hilos')->where('id', $h['izq:1:1'])->value('estado'));
    }

    public function test_el_historial_registra_creacion_edicion_y_eliminacion(): void
    {
        $this->cableEnAmbas();
        $h = $this->hilos();
        $id = $this->postJson($this->url('/empalmes'), ['union' => 'hilo_hilo', 'tipo' => 'fusion', 'a' => ['caja_hilo_id' => $h['izq:1:1']], 'b' => ['caja_hilo_id' => $h['der:1:1']]])->json('id');
        $this->putJson($this->url("/empalmes/$id"), ['perdida_db' => 0.2])->assertOk();
        $this->deleteJson($this->url("/empalmes/$id"))->assertOk();
        $q = fn (string $a) => DB::table('mapared_historial')->where('entidad_tipo', 'mapared_caja_empalme')->where('entidad_id', $id)->where('accion', $a)->count();
        $this->assertSame(1, $q('crear'));
        $this->assertGreaterThanOrEqual(1, $q('editar'));
        $this->assertSame(1, $q('eliminar'));
    }

    public function test_sin_el_permiso_de_la_accion_se_bloquea(): void
    {
        $u = User::forceCreate(['name' => 'Solo ver', 'login_user' => 'prueba_empalmes_ver', 'email' => 'prueba_empalmes_ver@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo(['mapa_red_view', 'maps_service_box_edit', 'mapa_red.caja.view']);
        $this->actingAs($u);
        $this->assertSame(403, $this->postJson($this->url('/charolas'), ['capacidad' => 12])->status());
        $this->getJson($this->url('/completa'))->assertOk();
    }
}
