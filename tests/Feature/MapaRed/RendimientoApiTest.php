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
        // #2954 — megaisp_test no trae filas de permisos: el grupo contenido-site (PermisoEscritura) exige uno de ellos.
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'maps_site_edit', 'guard_name' => 'web']);
        auth()->user()->givePermissionTo('maps_site_edit');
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

    /**
     * #2906 — caché del esqueleto: dos lecturas seguidas usan caché (la segunda no consulta SQL) y un
     * alta en el árbol la invalida, de modo que la siguiente lectura trae el cambio. Se prueba el
     * comportamiento (no el nombre de la llave) para que valga con o sin llave versionada.
     */
    public function test_esqueleto_usa_cache_y_el_alta_la_invalida(): void
    {
        $url = '/mapa-red/api/projects/esqueleto';
        $nombres = fn ($r) => collect($r->json())->flatten(1)->pluck('name')->filter()->all();

        $primera = $this->getJson($url)->assertOk();
        $consultas = 0;
        DB::listen(function () use (&$consultas) { $consultas++; });
        $segunda = $this->getJson($url)->assertOk();
        $this->assertSame($primera->getContent(), $segunda->getContent(), 'La segunda lectura debe salir de caché');
        $this->assertLessThanOrEqual(3, $consultas, 'La segunda lectura no debe reconstruir el árbol (solo auth/permisos)');
        $this->assertStringNotContainsString('SINT-ALTA-2906', $segunda->getContent());

        \App\Modules\Addons\MapaRed\Models\MapaRedProyect::create(['name' => 'SINT-ALTA-2906', 'classification' => 'network', 'level' => 1]);

        $tercera = $this->getJson($url)->assertOk();
        $this->assertStringContainsString('SINT-ALTA-2906', $tercera->getContent(), 'El alta debe invalidar el esqueleto en caché');
    }

    /** #2916 — esqueleto del árbol (#2883): las consultas no crecen con el número de nodos. */
    public function test_esqueleto_del_arbol(): void
    {
        $this->verificar('esqueleto', '/mapa-red/api/projects/esqueleto');
    }

    /** #2916 — /layers (#2895): los clientes se resuelven en un solo SELECT, no uno por capa. */
    public function test_layers(): void
    {
        $this->verificar('layers', '/mapa-red/api/layers');
    }

    public function test_ficha_de_elemento(): void
    {
        $this->verificar('ficha', "/mapa-red/api/layers/{$this->layerId}/resumen");
    }

    /**
     * #3178 — abrir una caja (completa, ficha y modelo) conectada a su OLT, con 8 y con 32 puertos ocupados:
     * las consultas tienen meta y no crecen con los puertos, clientes, empalmes ni entradas.
     */
    public function test_abrir_caja_no_crece_con_los_puertos(): void
    {
        $chica = $this->sembrarCajaConectada(8, 'A');
        $grande = $this->sembrarCajaConectada(32, 'B');
        foreach (['completa', 'ficha', 'modelo'] as $vista) {
            [$pocas] = $this->medir("/mapa-red/api/cajas/{$chica}/{$vista}");
            $meta = RendimientoMetas::METAS["caja_{$vista}"];
            $this->verificar("caja_{$vista}", "/mapa-red/api/cajas/{$grande}/{$vista}");
            [$muchas] = $this->medir("/mapa-red/api/cajas/{$grande}/{$vista}");
            $this->assertLessThanOrEqual($pocas + 2, $muchas, "{$vista}: {$pocas} consultas con 8 puertos vs {$muchas} con 32 (meta {$meta['consultas']})");
        }
        $completa = $this->getJson("/mapa-red/api/cajas/{$grande}/completa");
        $this->assertCount(32, $completa->json('empalmes'));
        $this->assertCount(32, $completa->json('splitters.0.salidas'));
        $modelo = $this->getJson("/mapa-red/api/cajas/{$grande}/modelo");
        $this->assertCount(32, $modelo->json('clientes'));
        $this->assertSame('online', $modelo->json('clientes.0.onu'));
        $this->assertNotNull($modelo->json('entradas.0.ruta'));
    }

    /** OLT en un site → organizador → splitter de la caja → un cliente por salida, más la captura de la caja. Sintético. */
    private function sembrarCajaConectada(int $puertos, string $tag): int
    {
        $now = now()->toDateTimeString();
        $t = ['created_at' => $now, 'updated_at' => $now];
        $P = \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class;
        $capa = fn (string $type, string $dialog, string $text) => DB::table('mapared_layers')->insertGetId(['type' => $type, 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'classification' => 'project', 'coords' => '[]', 'data' => '{}', 'text' => $text] + $t);
        $site = $capa('marker', 'site', "SINT-SITE-{$tag}");
        $caja = $capa('marker', 'service_box', "SINT-CAJA-{$tag}");
        $dev = fn (string $tipo, int $l, array $data = []) => DB::table('mapared_devices')->insertGetId(['name' => "SINT-{$tipo}", 'type' => $tipo, 'layer_id' => $l, 'data' => json_encode($data ?: new \stdClass())]);
        $port = fn (int $d, string $tipo, string $n, array $x = []) => DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $d] + $x);
        $con = fn (int $a, int $b, int $l) => DB::table('mapared_devices_ports_connections')->insert(['from_id' => $a, 'from_type' => $P, 'to_id' => $b, 'to_type' => $P, 'from_element' => 'p'.$a, 'to_element' => 'p'.$b, 'layer_id' => $l]);
        $pon = $port($dev('olt', $site), 'out', '1', ['potencia_inicial_dbm' => 5]);
        $org = $dev('organizer', $site);
        [$orgIn, $orgOut] = [$port($org, 'in', '1'), $port($org, 'out', '1')];
        $con($pon, $orgIn, $site);
        $spl = $dev('splitter', $caja, ['relacion' => $puertos]);
        $con($orgOut, $port($spl, 'in', 'IN'), $caja);
        DB::table('mapared_caja_splitters')->insert(['layer_id' => $caja, 'splitter_id' => $spl, 'ratio' => "1:{$puertos}"] + $t);

        $olt = DB::table('olts')->insertGetId(['name' => "SINT-OLT-{$tag}", 'olt_hardware_version' => 'M'] + $t);
        for ($i = 1; $i <= $puertos; $i++) {
            $salida = $port($spl, 'out', sprintf('%02d', $i));
            $numero = 9700000 + ($tag === 'A' ? 0 : 1000) + $i;
            $cliente = DB::table('client_main_information')->insertGetId(['client_id' => $numero, 'estado' => 'Activo', 'name' => "SINT {$tag} {$i}"]);
            $con($salida, $port($dev('client', $caja), 'in', 'P', ['client_id' => $cliente]), $caja);
            DB::table('olt_onus')->insert(['client_id' => $numero, 'sn' => "SINT{$tag}{$i}", 'board' => 1, 'port' => 1, 'olt_id' => $olt, 'status' => 'Online', 'signal_1490' => '-20.5', 'last_synced_at' => $now] + $t);
            DB::table('mapared_caja_salidas')->insert(['layer_id' => $caja, 'splitter_id' => $spl, 'salida' => $i, 'estado' => 'drop', 'cliente_id' => $cliente] + $t);
            $ruta = $capa('route', 'route', "SINT-RUTA-{$tag}-{$i}");
            $entrada = DB::table('mapared_caja_entradas')->insertGetId(['layer_id' => $caja, 'lado' => 'izq', 'posicion' => $i, 'ruta_id' => $ruta] + $t);
            $fibra = DB::table('mapared_fibers')->insertGetId(['fiber_id' => $ruta, 'buffer' => 1, 'number' => 1, 'color' => 'azul']);
            $hilo = DB::table('mapared_caja_hilos')->insertGetId(['layer_id' => $caja, 'entrada_id' => $entrada, 'fiber_id' => $fibra, 'estado' => 'fusion'] + $t);
            $empalme = DB::table('mapared_caja_empalmes')->insertGetId(['layer_id' => $caja, 'union' => 'hilo_splitter', 'tipo' => 'fusion'] + $t);
            DB::table('mapared_caja_empalme_extremos')->insert([
                ['empalme_id' => $empalme, 'orden' => 1, 'caja_hilo_id' => $hilo, 'splitter_id' => null, 'splitter_puerto' => null] + $t,
                ['empalme_id' => $empalme, 'orden' => 2, 'caja_hilo_id' => null, 'splitter_id' => $spl, 'splitter_puerto' => $i] + $t,
            ]);
        }

        return $caja;
    }

    /**
     * #3334 (compuerta de #3274) — ruta encendida con clientes ubicados: sin postes (línea recta) y con postes
     * (trazo y escritura de longitudes). Las consultas no crecen con los clientes. Datos ficticios.
     */
    public function test_ruta_encendida_con_drops_por_postes(): void
    {
        config(['mapared.drop_postes' => ['tramo_max_m' => 100, 'desvio_max_fraccion' => 0.30]]);
        $medidas = [];
        foreach ([8 => ['A', 19.6], 32 => ['B', 19.7]] as $puertos => [$tag, $lat]) {
            $caja = $this->sembrarCajaConectada($puertos, $tag);
            DB::table('mapared_layers')->where('id', $caja)->update(['lat' => $lat, 'lng' => -99.3]);
            $clientes = DB::table('client_main_information')->where('name', 'like', "SINT {$tag} %")->orderBy('id')->pluck('id');
            foreach ($clientes as $i => $id) { // unos 157 m al este de la caja
                DB::table('client_main_information')->where('id', $id)->update(['geodata' => ($lat + $i * 0.000005).',-99.2985']);
            }
            $pon = (int) DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
                ->join('mapared_layers as l', 'l.id', '=', 'd.layer_id')->where('l.text', "SINT-SITE-{$tag}")->where('d.type', 'olt')->value('p.id');
            $url = "/mapa-red/api/rutas-encendidas/zona/{$pon}?fresco=1";

            $medidas["{$puertos} rectos"] = $this->medir($url);
            $this->assertCount($puertos, $this->getJson($url)->json('clientes_mapa'));
            $this->assertSame([], $this->getJson($url)->json('drops_ruta'));

            foreach ([-99.2995, -99.299] as $lng) {
                DB::table('mapared_layers')->insert(['type' => 'marker', 'dialog' => 'pole', 'text' => 'SINT-POSTE', 'route' => 'poles', 'icon' => '', 'label' => '',
                    'data' => '{}', 'coords' => json_encode(['lat' => $lat, 'lng' => $lng]), 'lat' => $lat, 'lng' => $lng]);
            }
            $medidas["{$puertos} con postes"] = $this->medir($url);
            $this->assertCount($puertos, $this->getJson($url)->json('drops_ruta'));
            $this->assertSame($puertos, DB::table('mapared_drop_rutas')->where('caja_layer_id', $caja)->count());
        }
        foreach ($medidas as $caso => [$consultas, $kb, $ms]) {
            fwrite(STDERR, "\n[rendimiento] ruta_encendida_drops {$caso}: {$consultas} consultas, {$kb} KB, {$ms} ms\n");
        }
        foreach (['rectos', 'con postes'] as $caso) {
            $this->assertLessThanOrEqual($medidas["8 {$caso}"][0] + 2, $medidas["32 {$caso}"][0], "{$caso}: las consultas no deben crecer con los clientes");
        }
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

    /**
     * #2930 (compuerta #1320 del cambio de #2867) — ruta encendida de una zona PON con cajas de paso (el hilo se fusiona
     * consigo mismo E1→E2, sin corte) y cajas de empalme normales (hilo de un cable → hilo de otro). La meta es que las
     * consultas NO crezcan con el número de cajas: se mide con pocas y con muchas y se compara.
     */
    public function test_ruta_encendida_no_crece_con_las_cajas(): void
    {
        $chico = $this->sembrarRutaEncendida(2);
        [$qA, $kbA, $msA] = $this->medir("/mapa-red/api/rutas-encendidas/zona/{$chico['pon']}?fresco=1");
        [$qPA] = $this->medir('/mapa-red/api/rutas-encendidas/caja/' . $chico['paso'] . '/pasos?rutas[]=zona-' . $chico['pon']);
        $grande = $this->sembrarRutaEncendida(12);
        [$qB, $kbB, $msB] = $this->medir("/mapa-red/api/rutas-encendidas/zona/{$grande['pon']}?fresco=1");
        [$qPB] = $this->medir('/mapa-red/api/rutas-encendidas/caja/' . $grande['paso'] . '/pasos?rutas[]=zona-' . $grande['pon']);
        fwrite(STDERR, "\n[rendimiento] ruta_encendida 2 cajas: {$qA} consultas, {$kbA} KB, {$msA} ms · pasos {$qPA} consultas\n");
        fwrite(STDERR, "[rendimiento] ruta_encendida 12 cajas: {$qB} consultas, {$kbB} KB, {$msB} ms · pasos {$qPB} consultas\n");
        Log::info("RendimientoApi ruta_encendida: 2 cajas {$qA} consultas {$msA} ms; 12 cajas {$qB} consultas {$msB} ms; pasos {$qPA}/{$qPB}");
        // Antes de #2946: ~3 consultas por caja (34→63). Con la CTE que precarga el componente: 29→33 de 2 a 12 cajas (casi constante).
        $this->assertLessThanOrEqual($qA + 8, $qB, 'ruta encendida: las consultas no deben crecer con las cajas (#2946)');
        $this->assertLessThanOrEqual($qPA + 4 * 10, $qPB, 'pasos de la caja: las consultas crecen más de 4 por caja');
    }

    /** @return array{pon:int,paso:int} una OLT en el site y una cadena de $n cajas (paso y empalme alternadas) con un solo hilo de luz */
    private function sembrarRutaEncendida(int $n): array
    {
        $caja = fn (string $dialog, float $lng) => DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => "SINT-RE-{$dialog}-{$lng}", 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => $lng]);
        $conexion = fn (string $ta, int $a, string $tb, int $b, int $capa, int $ea = 0, int $eb = 0) => DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a' . $a, 'to_element' => 'b' . $b, 'layer_id' => $capa, 'from_input' => $ea, 'to_input' => $eb]);
        $cable = function (array $entradas) {
            $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'SINT-RE-ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 100]]), 'distance' => 1000]);
            foreach ($entradas as $capa => $es) {
                foreach ($es as $e) {
                    DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $capa, 'input' => $e]);
                }
            }

            return DB::table('mapared_fibers')->insertGetId(['buffer' => 4, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
        };
        $P = \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class;
        $F = \App\Modules\Addons\MapaRed\Models\MapaRedFiber::class;

        $site = $caja('site', 0.0);
        $dev = fn (string $tipo, int $capa) => DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $capa]);
        $pon = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'out', 'device_id' => $dev('olt', $site)]);
        $odf = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'in', 'device_id' => $dev('odf', $site)]);
        $conexion($P, $pon, $P, $odf, $site);

        $paso = 0;
        $lng = 1.0;
        $previo = null; // hilo que llega a la caja actual
        for ($i = 1; $i <= $n; $i++) {
            $esPaso = $i % 2 === 1;
            $c = $caja($esPaso ? 'junction_box' : 'splice_box', $lng++);
            if ($esPaso) {
                // el hilo entra por E1 y sigue por E2 en la misma caja, sin corte
                $h = $previo ?? $cable([$site => [1], $c => [1, 2]]);
                if ($previo === null) {
                    $conexion($P, $odf, $F, $h, $site, 0, 1);
                } else {
                    DB::table('mapared_layers_routes')->insert(['route_id' => DB::table('mapared_fibers')->where('id', $h)->value('fiber_id'), 'layer_id' => $c, 'input' => 1]);
                    DB::table('mapared_layers_routes')->insert(['route_id' => DB::table('mapared_fibers')->where('id', $h)->value('fiber_id'), 'layer_id' => $c, 'input' => 2]);
                }
                $conexion($F, $h, $F, $h, $c, 2, 1);
                $paso = $paso ?: $c;
                $previo = $h;
            } else {
                // empalme normal: el hilo del cable anterior se fusiona con el de un cable nuevo
                $nuevo = $cable([$c => [1]]);
                DB::table('mapared_layers_routes')->insert(['route_id' => DB::table('mapared_fibers')->where('id', $previo)->value('fiber_id'), 'layer_id' => $c, 'input' => 2]);
                $conexion($F, $previo, $F, $nuevo, $c, 2, 1);
                $previo = $nuevo;
            }
        }
        \Illuminate\Support\Facades\Cache::flush();

        return ['pon' => $pon, 'paso' => $paso];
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

    /**
     * #2936 — compuerta (#1320) de la serie SFP: la configuración del site con un switch de puertos SFP
     * (simples y duales, #2829/#2846) no debe pedir más consultas por tener más puertos. Se mide con 4 y
     * con 40 puertos; las consultas son las mismas y la respuesta trae los campos SFP calculados.
     */
    public function test_configuracion_del_site_con_puertos_sfp(): void
    {
        $chico = $this->sembrarSite();
        $this->agregarSwitchSfp($chico, 4);
        $grande = $this->sembrarSite();
        $this->agregarSwitchSfp($grande, 40);

        // Calentamiento (#2955): la primera petición del proceso carga además los roles del usuario
        // (1 consulta que se hace una sola vez); sin ella el sitio chico pagaba una consulta de más.
        $this->postJson("/mapa-red/api/layers/configuration/{$chico}")->assertOk();
        [$consultasChico] = $this->medir("/mapa-red/api/layers/configuration/{$chico}", 'POST');
        [$consultasGrande, $kb, $ms] = $this->medir("/mapa-red/api/layers/configuration/{$grande}", 'POST');
        fwrite(STDERR, "\n[rendimiento] configuracion_site_sfp: {$consultasChico} consultas con 4 puertos, {$consultasGrande} con 40, {$kb} KB, {$ms} ms\n");
        $this->assertSame($consultasChico, $consultasGrande, 'Las consultas crecen con el número de puertos SFP');
        $meta = RendimientoMetas::METAS['configuracion_site'];
        $this->assertLessThanOrEqual($meta['consultas'] * (1 + RendimientoMetas::TOLERANCIA), $consultasGrande, 'configuracion_site_sfp: demasiadas consultas SQL');

        $switch = collect($this->postJson("/mapa-red/api/layers/configuration/{$grande}")->assertOk()->json('devices'))
            ->firstWhere('name', 'SINT-SWITCH-SFP');
        $this->assertNotNull($switch, 'El switch SFP debe venir en la configuración');
        $puertos = $switch['ports'];
        $puertos = $puertos['filas'] ?? $puertos;
        $this->assertCount(40, $puertos);
    }

    /**
     * #2936 — POST /mapa-red/api/connections/dual (#2840): conectar un puerto SFP dual a dos puertos de
     * un ODF cuesta lo mismo con un ODF de 4 que con uno de 48 puertos (sin consultas por puerto).
     */
    public function test_conexion_dual_a_dos_puertos_del_odf(): void
    {
        $contar = function (int $puertosOdf): int {
            $site = $this->sembrarSite();
            $now = now()->toDateTimeString();
            $odf = DB::table('mapared_devices')->insertGetId([
                'name' => "SINT-ODF-DUAL-{$puertosOdf}", 'type' => 'organizer', 'layer_id' => $site,
                'data' => json_encode(['rows' => 1, 'columns' => $puertosOdf]), 'created_at' => $now, 'updated_at' => $now,
            ]);
            $filas = [];
            for ($i = 1; $i <= $puertosOdf; $i++) {
                $filas[] = ['name' => sprintf('%02d', $i), 'type' => 'out', 'card' => null, 'device_id' => $odf, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('mapared_devices_ports')->insert($filas);
            $this->agregarSwitchSfp($site, 4);
            $sfp = (int) DB::table('mapared_devices_ports')->where('transceiver', 'dual')
                ->whereIn('device_id', DB::table('mapared_devices')->where('layer_id', $site)->where('name', 'SINT-SWITCH-SFP')->select('id'))
                ->value('id');
            [$a, $b] = DB::table('mapared_devices_ports')->where('device_id', $odf)->orderBy('id')->limit(2)->pluck('id')->all();

            $n = 0;
            DB::listen(function () use (&$n) { $n++; });
            $this->postJson('/mapa-red/api/connections/dual', ['layer_id' => $site, 'puerto_id' => $sfp, 'odf_a_id' => $a, 'odf_b_id' => $b])
                ->assertOk();
            $this->assertSame(2, DB::table('mapared_devices_ports_connections')->where('from_id', $sfp)->count(), 'Debe crear las dos líneas A y B');

            return $n;
        };

        // Calentamiento (#2965): la primera conexión dual del proceso carga además los permisos del
        // usuario (1 consulta, una sola vez); sin ella el ODF chico, medido primero, pagaba una de más.
        $contar(4);
        $chico = $contar(4);
        $grande = $contar(48);
        fwrite(STDERR, "\n[rendimiento] conexion_dual: {$chico} consultas con ODF de 4 puertos, {$grande} con ODF de 48\n");
        $this->assertSame($chico, $grande, 'Las consultas de la conexión dual crecen con el tamaño del ODF');
    }

    /** Switch de $n puertos SFP: el primero dual, el resto simples, con forma y pulido guardados. */
    private function agregarSwitchSfp(int $site, int $n): int
    {
        $now = now()->toDateTimeString();
        $switch = DB::table('mapared_devices')->insertGetId([
            'name' => 'SINT-SWITCH-SFP', 'type' => 'switch', 'layer_id' => $site, 'position_x' => 60, 'position_y' => 20,
            'data' => json_encode(['ports' => $n]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $filas = [];
        for ($i = 1; $i <= $n; $i++) {
            $filas[] = [
                'name' => sprintf('%02d', $i), 'type' => 'out', 'card' => null, 'device_id' => $switch,
                'transceiver' => $i === 1 ? 'dual' : 'simple', 'conector_forma' => $i % 2 ? 'LC' : 'SC',
                'pulido' => $i % 3 ? 'APC' : 'UPC', 'tipo_puerto' => 'sfp', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('mapared_devices_ports')->insert($filas);

        return $switch;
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
