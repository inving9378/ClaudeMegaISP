<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use App\Modules\Addons\MapaRed\Support\EstructuraSite;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Item #1318 (M1.1 de #1247) — mide consultas SQL y KB de la API del mapa con datos 100% sintéticos
 * (10,000 nodos, 3,000 clientes). Falla si se pasa de la meta (RendimientoMetas) en más de 50%;
 * los tiempos solo se registran. Correr SOLO por nombre de archivo (megaisp_test), nunca megaisp.
 */
class RendimientoApiTest extends TestCase
{
    use DatabaseTransactions;

    private array $enlaceIds = [];
    private int $layerId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
        $this->sembrar();
    }

    private function sembrar(): void
    {
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $filas = [];
        for ($i = 1; $i <= RendimientoMetas::NODOS; $i++) {
            $filas[] = [
                'type' => 'marker', 'route' => '', 'dialog' => $i % 10 === 0 ? 'service_box' : 'junction_box',
                'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'network', 'coords' => '[]',
                'data' => json_encode(['name' => "SINT-NODO-{$i}"]), 'text' => "SINT-NODO-{$i}",
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('mapared_layers')->insert($lote);
        }
        $this->layerId = (int) DB::table('mapared_layers')->where('text', 'SINT-NODO-10')->value('id');

        $clientes = [];
        for ($i = 1; $i <= RendimientoMetas::CLIENTES; $i++) {
            $clientes[] = [
                'client_id' => 9000000 + $i, 'name' => "SINT{$i}", 'father_last_name' => 'PRUEBA', 'mother_last_name' => 'DEMO',
                'geodata' => '19.4' . ($i % 100) . ',-99.1' . ($i % 100),
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($clientes, 500) as $lote) {
            DB::table('client_main_information')->insert($lote);
        }

        $puertoId = DB::table('mapared_puertos')->insertGetId([
            'puertable_type' => 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer', 'puertable_id' => $this->layerId,
            'numero' => '1', 'rol' => 'nap_salida', 'estado' => 'ocupado', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $enlaces = [];
        for ($i = 1; $i <= 50; $i++) {
            $enlaces[] = [
                'cliente_nombre' => "SINT{$i} PRUEBA DEMO", 'ont_serie' => "SINTONT{$i}", 'puerto_nap_id' => $puertoId,
                'fecha_alta' => '2030-01-01', 'estado' => 'activo', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('mapared_enlaces_servicio')->insert($enlaces);
        $this->enlaceIds = MapaRedEnlaceServicio::where('ont_serie', 'like', 'SINTONT%')->pluck('id')->all();
        MapaRedProyectRepository::invalidateNodesCache();
    }

    /** @return array{0:int,1:float,2:int} consultas, KB, ms */
    private function medir(string $url, string $metodo = 'GET'): array
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $t = microtime(true);
        $resp = $this->json($metodo, $url);
        $ms = (int) round((microtime(true) - $t) * 1000);
        $resp->assertStatus(200);

        return [$n, round(strlen($resp->getContent()) / 1024, 1), $ms];
    }

    private function verificar(string $clave, string $url, string $metodo = 'GET'): void
    {
        [$consultas, $kb, $ms] = $this->medir($url, $metodo);
        $meta = RendimientoMetas::METAS[$clave];
        $f = 1 + RendimientoMetas::TOLERANCIA;
        Log::info("RendimientoApi {$clave}: {$consultas} consultas, {$kb} KB, {$ms} ms", $meta);
        fwrite(STDERR, "\n[rendimiento] {$clave}: {$consultas} consultas, {$kb} KB, {$ms} ms (meta {$meta['consultas']}/{$meta['kb']} KB)\n");
        $this->assertLessThanOrEqual($meta['consultas'] * $f, $consultas, "{$clave}: demasiadas consultas SQL");
        $this->assertLessThanOrEqual($meta['kb'] * $f, $kb, "{$clave}: respuesta demasiado grande (KB)");
    }

    public function test_projects(): void
    {
        $this->verificar('projects', '/mapa-red/api/projects');
    }

    /**
     * #2057 — buscador único del árbol, con clientes. Antes (MR-22, #1318): 4 consultas, 0.8 KB, 13 ms.
     * Se miden el texto que llena todos los grupos, el número de cliente y una búsqueda sin resultados.
     */
    public function test_buscar(): void
    {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'client_view_client', 'guard_name' => 'web']);
        auth()->user()->givePermissionTo('client_view_client');
        $this->verificar('buscar', '/mapa-red/api/buscar?q=SINT');
        $this->verificar('buscar_numero', '/mapa-red/api/buscar?q=9000001');
        $this->verificar('buscar_sin_resultados', '/mapa-red/api/buscar?q=qqqqnoexiste');
    }

    public function test_ficha_de_elemento(): void
    {
        $this->verificar('ficha', "/mapa-red/api/layers/{$this->layerId}/resumen");
    }

    public function test_trazo(): void
    {
        $this->verificar('trazo', "/mapa-red/api/enlaces-servicio/{$this->enlaceIds[0]}/trazo");
    }

    /**
     * #1371 (punto 4) — trazo de una ruta real de varios saltos: cliente → puerto del NAP → cable →
     * empalme → cable → empalme → splitter de nivel 1 → cable → empalme → puerto PON de la OLT. El
     * caso de `test_trazo` (enlace colgado de un NAP sin empalme) no mide lo que cuesta cada salto.
     */
    public function test_trazo_varios_saltos(): void
    {
        $enlace = $this->sembrarRutaVariosSaltos();
        $r = $this->getJson("/mapa-red/api/enlaces-servicio/{$enlace}/trazo")->assertOk();
        $this->assertTrue($r->json('completa'), 'La ruta sintética debe llegar al puerto PON');
        $this->assertSame(
            ['enlace_servicio', 'cable', 'empalme', 'cable', 'empalme', 'splitter', 'cable', 'empalme', 'puerto_pon'],
            array_column($r->json('elementos'), 'tipo')
        );
        $this->assertSame(['lat' => 19.5, 'lng' => -99.2], $r->json('elementos.8.posicion'), 'La OLT es un equipo con coordenadas');
        $this->assertNull($r->json('elementos.0.posicion'), 'El NAP es una capa: sin posición de equipo');

        \Illuminate\Support\Facades\Cache::flush();
        $this->verificar('trazo_varios_saltos', "/mapa-red/api/enlaces-servicio/{$enlace}/trazo");
    }

    private function sembrarRutaVariosSaltos(): int
    {
        $now = now()->toDateTimeString();
        $ns = 'App\\Modules\\Addons\\MapaRed\\Models\\';
        $t = ['created_at' => $now, 'updated_at' => $now];
        $olt = DB::table('mapared_devices')->insertGetId(['name' => 'SINT-OLT', 'type' => 'olt', 'lat' => 19.5, 'lng' => -99.2] + $t);
        $devSpl = DB::table('mapared_devices')->insertGetId(['name' => 'SINT-SPL', 'type' => 'splitter', 'lat' => 19.45, 'lng' => -99.15] + $t);
        $tipo = DB::table('mapared_tipo_splitter')->insertGetId(['nombre' => 'SINT 1:8', 'ratio' => '1:8', 'numero_puertos' => 8, 'perdida_db' => 10.5] + $t);
        $spl = DB::table('mapared_splitters')->insertGetId(['tipo_splitter_id' => $tipo, 'nivel' => 1, 'device_id' => $devSpl] + $t);
        // numero 9: el puerto 1 de nap_salida de esta capa ya lo crea sembrar() (índice único dueño+rol+número).
        $puerto = fn (string $tipo, int $id, string $rol) => DB::table('mapared_puertos')->insertGetId(
            ['puertable_type' => $ns . $tipo, 'puertable_id' => $id, 'numero' => '9', 'frame' => '0', 'slot' => '1', 'rol' => $rol, 'estado' => 'ocupado'] + $t
        );
        $pon = $puerto('MapaRedDevice', $olt, 'pon');
        $splIn = $puerto('MapaRedSplitter', $spl, 'splitter_in');
        $splOut = $puerto('MapaRedSplitter', $spl, 'splitter_out');
        $nap = $puerto('MapaRedLayer', $this->layerId, 'nap_salida');
        $hilo = function (int $n) use ($t) {
            $cable = DB::table('mapared_cables')->insertGetId(['nombre' => "SINT-CABLE-{$n}", 'numero_hilos' => 12, 'longitud_metros' => 100 * $n, 'lat' => 19.4, 'lng' => -99.1] + $t);

            return DB::table('mapared_hilos')->insertGetId(['cable_id' => $cable, 'buffer' => 1, 'numero' => 1] + $t);
        };
        [$h1, $h2, $h3] = [$hilo(1), $hilo(2), $hilo(3)];
        $empalme = fn (int $hiloA, string $tipoB, int $idB) => DB::table('mapared_empalmes')->insertGetId([
            'hilo_a_id' => $hiloA, 'extremo_b_type' => $ns . $tipoB, 'extremo_b_id' => $idB,
            'elemento_contenedor_type' => $ns . 'MapaRedLayer', 'elemento_contenedor_id' => $this->layerId,
            'tipo' => 'fusion', 'fecha' => '2030-01-01',
        ] + $t);
        $empalme($h1, 'MapaRedPuerto', $nap);    // alimenta el puerto del NAP
        $empalme($h2, 'MapaRedHilo', $h1);       // H1 ← H2
        $empalme($h2, 'MapaRedPuerto', $splOut); // H2 sale de una salida del splitter
        $empalme($h3, 'MapaRedPuerto', $splIn);  // la entrada del splitter la alimenta H3
        $empalme($h3, 'MapaRedPuerto', $pon);    // H3 viene del puerto PON

        return DB::table('mapared_enlaces_servicio')->insertGetId([
            'cliente_nombre' => 'SINT RUTA LARGA', 'ont_serie' => 'SINTRUTA1', 'puerto_nap_id' => $nap,
            'fecha_alta' => '2030-01-01', 'estado' => 'activo',
        ] + $t);
    }

    /**
     * #1331 (Fase A de #1330): abrir la configuración de un site sintético — 1 rack con un ODF de
     * 2×24 puertos y una OLT de 16, y una troncal de 48 hilos en la ENTRADA 1. La meta es la línea
     * base al entrar la Fase A (incluye la consulta por hilo que corrige #1338); no debe empeorar.
     */
    public function test_configuracion_del_site(): void
    {
        $site = $this->sembrarSite();
        $this->verificar('configuracion_site', "/mapa-red/api/layers/configuration/{$site}", 'POST');
    }

    /**
     * #2050 — la carga ligera y la estructura empaquetada del site: se miden las dos y la estructura,
     * desarmada, trae los mismos equipos, puertos e hilos sin las columnas que el lienzo no dibuja.
     */
    public function test_carga_ligera_y_estructura_del_site(): void
    {
        $site = $this->sembrarSite();
        $url = "/mapa-red/api/layers/configuration/{$site}";
        $this->verificar('configuracion_site_ligero', "{$url}?ligero=1", 'POST');
        $this->verificar('estructura_site', "{$url}?ligero=1&estructura=1", 'POST');

        $ligero = $this->postJson("{$url}?ligero=1")->assertOk()->json();
        $estructura = $this->postJson("{$url}?ligero=1&estructura=1")->assertOk()->json();
        $this->assertSame(array_column($ligero['devices'], 'id'), array_column($estructura['devices'], 'id'));

        $comparar = function (array $normales, array $tabla, array $fuera) {
            $this->assertSame(['tabla', 'comun', 'campos', 'filas'], array_keys($tabla));
            $this->assertSame(count($normales), $tabla['tabla']);
            foreach ($tabla['filas'] as $i => $fila) {
                $armado = $tabla['comun'] + ($tabla['campos'] ? array_combine($tabla['campos'], $fila) : []);
                $this->assertSame([], array_intersect(array_keys($armado), $fuera), 'Viajan columnas que el lienzo no dibuja');
                foreach ($armado as $campo => $valor) {
                    $this->assertEquals($normales[$i][$campo], $valor, "Cambió el campo {$campo}");
                }
            }
        };
        foreach ($estructura['devices'] as $i => $equipo) {
            $this->assertArrayNotHasKey('devices', $equipo, 'Sin la copia anidada de equipos');
            if ($equipo['ports']['tabla']) {
                $comparar($ligero['devices'][$i]['ports'], $equipo['ports'], [...EstructuraSite::FUERA_PUNTO, 'data']);
            }
        }
        $this->assertNotEmpty($estructura['routes']);
        $comparar($ligero['routes'][0]['fibers'], $estructura['routes'][0]['fibers'], EstructuraSite::FUERA_PUNTO);
        $this->assertArrayNotHasKey('coords', $estructura['routes'][0]);
    }

    private function sembrarSite(): int
    {
        $now = now()->toDateTimeString();
        $proyecto = (int) DB::table('mapared_layers')->where('id', $this->layerId)->value('project_id');
        $nuevo = fn (array $extra) => DB::table('mapared_layers')->insertGetId($extra + [
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $site = $nuevo(['dialog' => 'site', 'data' => json_encode(['name' => 'SINT-SITE']), 'text' => 'SINT-SITE']);
        $troncal = $nuevo(['type' => 'polyline', 'dialog' => 'route', 'data' => json_encode(['name' => 'SINT-TRONCAL', 'fibers_amount' => 48]), 'text' => 'SINT-TRONCAL']);

        $equipo = fn (string $tipo, ?int $padre, array $data) => DB::table('mapared_devices')->insertGetId([
            'name' => "SINT-{$tipo}", 'type' => $tipo, 'layer_id' => $site, 'parent_id' => $padre,
            'position_x' => 20, 'position_y' => 20, 'data' => json_encode($data), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $rack = $equipo('rack', null, []);
        $odf = $equipo('organizer', $rack, ['rows' => 2, 'columns' => 12]);
        $olt = $equipo('olt', $rack, ['wan_ports' => 0, 'console_ports' => 0, 'service_cards' => [['order' => 'asc', 'ports' => 16]]]);

        $puertos = [];
        foreach (['in', 'out'] as $lado) {
            for ($i = 1; $i <= 24; $i++) {
                $puertos[] = ['name' => sprintf('%02d', $i), 'type' => $lado, 'card' => null, 'device_id' => $odf, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        for ($i = 1; $i <= 16; $i++) {
            $puertos[] = ['name' => sprintf('%02d', $i), 'type' => 'out', 'card' => 1, 'device_id' => $olt, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('mapared_devices_ports')->insert($puertos);

        $hilos = [];
        for ($i = 1; $i <= 48; $i++) {
            $hilos[] = ['parent_buffer' => 1, 'buffer' => intdiv($i - 1, 12) + 1, 'number' => ($i - 1) % 12 + 1, 'color' => 'blue-7', 'fiber_id' => $troncal, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('mapared_fibers')->insert($hilos);
        DB::table('mapared_layers_routes')->insert([
            'route_id' => $troncal, 'layer_id' => $site, 'position_x' => 20, 'position_y' => 20, 'direction' => 'right', 'input' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return (int) $site;
    }
}
