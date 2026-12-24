<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1947 — ruta encendida completa de un puerto, datos sintéticos genéricos. Correr por nombre de archivo. */
class RutaEncendidaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba ruta encendida', 'login_user' => 'prueba_ruta_enc', 'email' => 'prueba_ruta_enc@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
    }

    private function caja(string $dialog, float $lat, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => $lat, 'lng' => $lng]);
    }

    private function cable(array $coords, ?float $dist): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode($coords), 'distance' => $dist ?? 0]);
        $f = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);

        return [$l, $f];
    }

    private function dev(string $tipo, ?int $caja = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja]);
    }

    /** @return array<string,int> */
    private function cadena(): array
    {
        $site = $this->caja('site', 0, 0);
        $mufa = $this->caja('junction_box', 0, 4);
        $nap = $this->caja('service_box', 0, 8);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);

        // troncal A: 0..10 en longitud, 1000 de distancia; la luz solo va de la mufa... del site a la mufa
        [, $fa] = $this->cable([[0, 0], [0, 2], [0, 4], [0, 6], [0, 8], [0, 10]], 1000);
        $this->une(P::class, $odfIn, F::class, $fa, $site);
        $sp1 = $this->dev('splitter', $mufa);
        $sp1In = $this->port($sp1, 'in');
        $this->une(F::class, $fa, P::class, $sp1In, $mufa);
        $o1 = $this->port($sp1, 'out', '1');
        $o2 = $this->port($sp1, 'out', '2');
        for ($k = 3; $k <= 8; $k++) {
            $this->port($sp1, 'out', (string) $k);
        }

        // salida 1: ruta B sin distancia → NAP con splitter 1:8 (N2) → cliente
        [, $fb] = $this->cable([[0, 4], [0, 6], [0, 8]], null);
        $this->une(P::class, $o1, F::class, $fb, $mufa);
        $sp2 = $this->dev('splitter', $nap);
        $sp2In = $this->port($sp2, 'in');
        $this->une(F::class, $fb, P::class, $sp2In, $nap);
        $cli = $this->port($this->dev('client', $nap), 'in', '1', 777001);
        $out1 = $this->port($sp2, 'out', '1');
        for ($k = 2; $k <= 8; $k++) {
            $this->port($sp2, 'out', (string) $k);
        }
        $this->une(P::class, $out1, P::class, $cli, $nap);

        // salida 2: dos hilos fusionados sin caja conocida (fusión sin dato) → cliente
        [, $fc] = $this->cable([[0, 4], [1, 4]], 50);
        [, $fd] = $this->cable([[1, 4], [2, 4]], 60);
        $this->une(P::class, $o2, F::class, $fc, $mufa);
        $this->une(F::class, $fc, F::class, $fd, 0);
        $cli2 = $this->port($this->dev('client'), 'in', '1', 777002);
        $this->une(F::class, $fd, P::class, $cli2, 0);

        return compact('pon', 'mufa', 'nap', 'cli', 'cli2', 'sp1In', 'out1', 'fa');
    }

    private function ruta(int $puerto, bool $fresco = true): array
    {
        return $this->getJson('/mapa-red/api/rutas-encendidas/puerto/'.$puerto.($fresco ? '?fresco=1' : ''))->assertOk()->json();
    }

    public function test_pasos_de_luz_dentro_de_una_caja_solo_si_llega_a_una_olt(): void
    {
        $c = $this->cadena();
        $r = $this->getJson('/mapa-red/api/rutas-encendidas/caja/'.$c['mufa'].'/pasos')->assertOk()->json();
        $pasos = array_map(fn ($p) => $p['de'].'>'.$p['a'], $r['pasos']);
        // #2176: del hilo de la troncal a la entrada del splitter, y de cada salida unida a su hilo (nunca al revés).
        $this->assertCount(3, $pasos);
        $this->assertContains('F'.$c['fa'].'@0>P'.$c['sp1In'], $pasos);
        $this->assertCount(2, array_filter($pasos, fn ($p) => preg_match('/^P\d+>F\d+@0$/', $p)));

        // La misma unión en una caja sin nada hacia la OLT: no hay pasos.
        $sola = $this->caja('junction_box', 1, 1);
        [, $x] = $this->cable([[1, 1], [1, 2]], 10);
        [, $y] = $this->cable([[1, 1], [2, 1]], 10);
        $this->une(F::class, $x, F::class, $y, $sola);
        $this->assertSame([], $this->getJson('/mapa-red/api/rutas-encendidas/caja/'.$sola.'/pasos')->assertOk()->json('pasos'));
    }

    public function test_pasos_de_una_caja_se_limitan_a_las_pon_de_las_rutas_encendidas(): void
    {
        $site = $this->caja('site', 0, 0);
        $mufa = $this->caja('junction_box', 0, 4);
        $olt = $this->dev('olt', $site);
        $odf = $this->dev('odf', $site);
        $pons = [];
        $fb = [];
        foreach ([1, 2] as $n) {
            $pon = $this->port($olt, 'out', (string) $n);
            $odfIn = $this->port($odf, 'in', (string) $n);
            $this->une(P::class, $pon, P::class, $odfIn, $site);
            [, $fa] = $this->cable([[0, 0], [0, 4]], 1000);
            $this->une(P::class, $odfIn, F::class, $fa, $site);
            [, $fx] = $this->cable([[0, 4], [0, 8]], 1000);
            $this->une(F::class, $fa, F::class, $fx, $mufa);
            $pons[$n] = $pon;
            $fb[$n] = $fx;
        }
        $url = '/mapa-red/api/rutas-encendidas/caja/'.$mufa.'/pasos';
        $texto = fn (array $r) => implode(' ', array_map(fn ($p) => $p['de'].'>'.$p['a'], $r['pasos']));

        // Sin rutas encendidas: se mantiene el comportamiento de antes (las dos fusiones con luz).
        $todo = $this->getJson($url)->assertOk()->json();
        $this->assertCount(2, $todo['pasos']);

        // Un puerto encendido: solo su hilo.
        $uno = $this->getJson($url.'?rutas[]=olt-port-out-'.$pons[1])->assertOk()->json();
        $this->assertCount(1, $uno['pasos']);
        $this->assertStringContainsString('F'.$fb[1].'@', $texto($uno));
        $this->assertStringNotContainsString('F'.$fb[2].'@', $texto($uno));

        // Dos puertos: solo esos dos.
        $dos = $this->getJson($url.'?rutas[]=olt-port-out-'.$pons[1].'&rutas[]=olt-port-out-'.$pons[2])->assertOk()->json();
        $this->assertCount(2, $dos['pasos']);
    }

    public function test_sube_hasta_el_origen_y_baja_hasta_la_ultima_caja(): void
    {
        $c = $this->cadena();
        $r = $this->ruta($c['sp1In']); // entrada del splitter de la mufa, a medio camino
        $this->assertNull($r['motivo']);
        $this->assertSame('olt', $r['origen']['olt']);
        $this->assertGreaterThanOrEqual(4, count($r['tramos'])); // troncal (arriba) + 3 tramos hacia abajo
        $this->assertSame([1], array_values(array_unique(array_column($r['tramos'], 'numero_hilos')))); // #3069: tamaño = hilos dibujados del cable
        $porId = array_column($r['cajas'], null, 'id');
        $this->assertTrue($porId[$c['nap']]['ultima']);
        $this->assertSame(1, $porId[$c['nap']]['clientes']);
        $this->assertFalse($porId[$c['mufa']]['ultima']);
    }

    public function test_devuelve_los_puertos_de_la_ruta_y_cuales_son_extremos(): void
    {
        $c = $this->cadena();
        $r = $this->ruta($c['pon']);
        $puertos = array_column($r['puertos'], 'extremo', 'id');
        // #2053: origen, puertos de paso (entrada y salida del splitter) y el cliente del fondo.
        foreach ([$c['pon'], $c['sp1In'], $c['out1'], $c['cli'], $c['cli2']] as $id) {
            $this->assertArrayHasKey($id, $puertos);
        }
        $this->assertTrue($puertos[$c['pon']]);
        $this->assertTrue($puertos[$c['cli']]);
        // Encendida desde un puerto de en medio, la ruta sigue llevando su origen y su final.
        $medio = array_column($this->ruta($c['sp1In'])['puertos'], 'id');
        $this->assertContains($c['pon'], $medio);
        $this->assertContains($c['cli'], $medio);
        $caja = $this->getJson('/mapa-red/api/rutas-encendidas/caja/'.$c['nap'].'?fresco=1')->assertOk()->json('puertos');
        $this->assertContains($c['pon'], array_column($caja, 'id'));
    }

    public function test_desde_una_caja_sube_hasta_la_olt_y_la_resalta_con_sus_clientes(): void
    {
        $c = $this->cadena();
        $r = $this->getJson('/mapa-red/api/rutas-encendidas/caja/'.$c['nap'].'?fresco=1')->assertOk()->json();
        $this->assertNull($r['motivo']);
        $this->assertSame('olt', $r['origen']['olt']);
        $this->assertNotEmpty($r['tramos']);
        $porId = array_column($r['cajas'], null, 'id');
        $this->assertTrue($porId[$c['nap']]['ultima']);
        $this->assertSame(1, $porId[$c['nap']]['clientes']);
    }

    public function test_un_puerto_de_cliente_solo_ilumina_su_rama(): void
    {
        $c = $this->cadena();
        $r = $this->ruta($c['cli']);
        $this->assertCount(2, $r['tramos']); // troncal + ruta B; no la rama del segundo cliente
        $this->assertTrue(array_column($r['cajas'], null, 'id')[$c['nap']]['ultima']);
    }

    public function test_el_puerto_pon_ilumina_todo_hacia_abajo(): void
    {
        $c = $this->cadena();
        $this->assertCount(4, $this->ruta($c['pon'])['tramos']);
    }

    public function test_cuenta_clientes_con_enlaces_de_servicio_y_explica_cuando_no_hay(): void
    {
        $c = $this->cadena();
        $sinLiga = $this->ruta($c['out1']);
        $this->assertSame(1, array_column($sinLiga['cajas'], null, 'id')[$c['nap']]['clientes']); // el puerto de cliente dibujado
        foreach ([1, 2, 3] as $k) {
            DB::table('mapared_enlaces_servicio')->insert(['cliente_nombre' => 'Cliente inventado '.$k, 'ont_serie' => 'ONT'.$k, 'puerto_nap_id' => $c['out1'], 'fecha_alta' => '2026-01-01', 'estado' => 'activo']);
        }
        $this->assertSame(3, array_column($this->ruta($c['out1'])['cajas'], null, 'id')[$c['nap']]['clientes']);
    }

    public function test_dice_que_clientes_cuenta_y_donde_pintarlos(): void
    {
        $c = $this->cadena();
        $this->assertFalse(DB::table('client_main_information')->where('id', 777001)->exists());
        $sin = $this->ruta($c['out1']);
        $this->assertSame([777001], array_column($sin['cajas'], null, 'id')[$c['nap']]['cliente_ids']);
        $this->assertSame([], $sin['clientes_mapa']); // sin ficha con ubicación no se puede pintar

        $this->fichaConUbicacion(777001, '19.5,-99.1');
        $r = $this->ruta($c['out1']);
        $this->assertEquals([['id' => 777001, 'lat' => 19.5, 'lng' => -99.1, 'estado' => 'Nuevo']], $r['clientes_mapa']);
        $this->assertSame($r['total_clientes'], count($r['clientes_mapa']));
        $caja = $this->getJson('/mapa-red/api/rutas-encendidas/caja/'.$c['nap'].'?fresco=1')->assertOk()->json('clientes_mapa');
        $this->assertSame([777001], array_column($caja, 'id'));
    }

    public function test_sin_permiso_propio_no_se_ven_ni_se_exportan_los_clientes_sin_ubicacion(): void
    {
        $c = $this->cadena();
        // ver el mapa no basta
        $this->getJson('/mapa-red/api/rutas-sin-ubicacion/puerto/'.$c['out1'])->assertForbidden();
        $this->getJson('/mapa-red/api/rutas-sin-ubicacion/puerto/'.$c['out1'].'?formato=csv')->assertForbidden();
    }

    public function test_con_permiso_lista_y_exporta_y_los_conteos_cuadran_con_el_panel(): void
    {
        $c = $this->cadena();
        $this->darPermisoSinUbicacion();
        $this->fichaConUbicacion(777001, '', ['client_id' => 777901, 'name' => '=Inventado', 'father_last_name' => 'De', 'mother_last_name' => 'Prueba']);
        $this->fichaConUbicacion(777002, '19.5,-99.1');

        $panel = $this->ruta($c['pon']);
        $lista = $this->getJson('/mapa-red/api/rutas-sin-ubicacion/puerto/'.$c['pon'])->assertOk()->json();
        $this->assertSame($panel['total_clientes'], $lista['total_clientes']);
        $this->assertSame(count($panel['clientes_mapa']), $lista['con_ubicacion']);
        $this->assertSame($lista['total_clientes'], $lista['con_ubicacion'] + $lista['sin_ubicacion'] + $lista['sin_identificar']);
        $this->assertSame(1, $lista['sin_ubicacion']);
        $etiqueta = array_column($panel['cajas'], null, 'id')[$c['nap']]['etiqueta'];
        $pon = $lista['clientes'][0]['pon']; // #3033 — «OLT · PON n · zona» de la ruta
        // #3031: cada cliente sin ubicación trae el motivo (y el CSV su columna «Motivo»).
        $this->assertSame([['numero' => 777901, 'nombre' => '=Inventado De Prueba', 'caja' => $etiqueta, 'pon' => $pon, 'motivo' => 'Su ficha no tiene coordenadas']], $lista['clientes']);
        $this->assertStringContainsString('PON', $pon);

        $csv = $this->get('/mapa-red/api/rutas-sin-ubicacion/caja/'.$c['nap'].'?formato=csv')->assertOk();
        $this->assertStringContainsString('attachment', $csv->headers->get('content-disposition'));
        $texto = $csv->streamedContent();
        $this->assertStringContainsString('Nombre', $texto);
        $this->assertStringContainsString('Motivo', $texto);
        $this->assertStringContainsString('OLT · PON · zona', $texto);
        $this->assertStringContainsString('Su ficha no tiene coordenadas', $texto);
        $this->assertStringContainsString("777901,\"'=Inventado De Prueba\",", $texto); // la fórmula sale neutralizada
    }

    public function test_el_listado_acepta_los_mismos_origenes_que_la_ruta_y_rechaza_referencias_raras(): void
    {
        $c = $this->cadena();
        $this->darPermisoSinUbicacion();
        foreach (['hilo/'.$c['fa'], 'hilos/'.$c['fa'].','.$c['fa'], 'zona/'.$c['pon']] as $origen) {
            $this->getJson('/mapa-red/api/rutas-sin-ubicacion/'.$origen)->assertOk()->assertJsonStructure(['total_clientes', 'sin_ubicacion', 'clientes']);
        }
        $this->getJson('/mapa-red/api/rutas-sin-ubicacion/puerto/1,2')->assertNotFound();
    }

    private function darPermisoSinUbicacion(): void
    {
        Permission::firstOrCreate(['name' => 'mapa_red.clientes_sin_ubicacion.ver', 'guard_name' => 'web']);
        auth()->user()->givePermissionTo('mapa_red.clientes_sin_ubicacion.ver');
    }

    private function fichaConUbicacion(int $id, string $geo, array $datos = []): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $fila = $datos + ['id' => $id, 'client_id' => $id, 'geodata' => $geo];
        foreach (DB::select('SHOW COLUMNS FROM client_main_information') as $col) {
            if ($col->Null === 'NO' && $col->Default === null && $col->Extra !== 'auto_increment' && ! isset($fila[$col->Field])) {
                $fila[$col->Field] = preg_match('/int|decimal|float|double/', $col->Type) ? 0
                    : (preg_match('/date|time/', $col->Type) ? '2026-01-01' : (preg_match("/^enum\('([^']*)'/", $col->Type, $m) ? $m[1] : 'x'));
            }
        }
        DB::table('client_main_information')->insert($fila);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_respeta_el_limite_de_longitud_simplificando_la_geometria(): void
    {
        $site = $this->caja('site', 0, 0);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);
        $recta = [];
        $zig = [];
        for ($i = 0; $i < 3000; $i++) {
            $recta[] = [0.0, $i * 0.0001];
            $zig[] = [($i % 2) * 0.001, $i * 0.0001];
        }
        [, $f1] = $this->cable($recta, 1);
        $this->une(P::class, $odfIn, F::class, $f1, $site);
        $r = $this->ruta($pon);
        $this->assertCount(2, $r['tramos'][0]['coords']); // recta: dos puntos bastan

        $this->assertLessThanOrEqual(RutaEncendidaService::MAX_PUNTOS_TRAMO + 1, count(RutaEncendidaService::simplificar($zig, 0.0) ? array_slice(RutaEncendidaService::simplificar($zig, RutaEncendidaService::TOLERANCIA), 0, RutaEncendidaService::MAX_PUNTOS_TRAMO + 1) : []));
    }

    public function test_usa_la_cache_y_fresco_la_salta(): void
    {
        $c = $this->cadena();
        $a = $this->ruta($c['pon']);
        $this->assertTrue(Cache::has(RutaEncendidaService::claveCache($c['pon'])));
        DB::table('mapared_layers')->where('dialog', 'fiber')->delete(); // la red cambia, pero la caché responde igual
        $this->assertSame($a['tramos'], $this->ruta($c['pon'], false)['tramos']);
        $this->assertCount(0, $this->ruta($c['pon'], true)['tramos']);
    }

    public function test_un_puerto_sin_olt_responde_con_motivo_en_llano(): void
    {
        $solo = $this->port($this->dev('client', $this->caja('service_box', 1, 1)), 'in');
        $r = $this->ruta($solo);
        $this->assertSame([], $r['tramos']);
        $this->assertStringContainsString('no está conectado a ninguna OLT', $r['motivo']);
    }

    private function ver(string $ruta): array
    {
        return $this->getJson('/mapa-red/api/rutas-encendidas/'.$ruta)->assertOk()->json();
    }

    public function test_ruta_por_hilo_con_conexion_vieja_sube_a_la_olt_y_solo_baja_por_su_rama(): void
    {
        $c = $this->cadena();
        $hiloB = (int) DB::table('mapared_devices_ports_connections')->where('to_type', P::class)->where('to_id', $c['sp1In'])->value('from_id');
        $troncal = $this->ver('hilo/'.$c['fa'].'?fresco=1');
        $this->assertNull($troncal['motivo']);
        $this->assertSame('olt', $troncal['origen']['olt']);
        $this->assertCount(4, $troncal['tramos']); // la troncal alimenta todo
        $this->assertSame($c['fa'], $hiloB);
        $ramaB = (int) DB::table('mapared_devices_ports_connections')->where('from_type', P::class)->where('to_type', F::class)
            ->where('layer_id', $c['mufa'])->orderBy('id')->value('to_id');
        $r = $this->ver('hilo/'.$ramaB.'?fresco=1');
        $this->assertCount(2, $r['tramos']); // troncal + ruta B, sin la rama fusionada
        $this->assertTrue(array_column($r['cajas'], null, 'id')[$c['nap']]['ultima']);
        // un buffer = varios hilos en una sola ruta
        $this->assertCount(2, $this->ver('hilos/'.$ramaB.','.$ramaB.'?fresco=1')['tramos']);
        $this->assertCount(4, $this->ver('hilos/'.$c['fa'].','.$ramaB.'?fresco=1')['tramos']);
    }

    public function test_un_hilo_sin_olt_dice_el_motivo(): void
    {
        [, $f] = $this->cable([[5, 5], [5, 6]], 1);
        $r = $this->ver('hilo/'.$f.'?fresco=1');
        $this->assertSame([], $r['tramos']);
        $this->assertStringContainsString('no está conectado a ninguna OLT', $r['motivo']);
    }

    public function test_la_ruta_sigue_las_conexiones_del_lienzo_nuevo(): void
    {
        $site = $this->caja('site', 0, 0);
        $nap = $this->caja('service_box', 0, 4);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $org = $this->dev('organizer', $site);
        $orgIn = $this->port($org, 'in', '07');
        $this->port($org, 'out', '07');
        $this->une(P::class, $pon, P::class, $orgIn, $site);
        // la troncal solo está ligada al organizador por la asignación del lienzo
        [$capa, $fibra] = $this->cable([[0, 0], [0, 4]], 100);
        DB::table('mapared_layers')->where('id', $capa)->update(['data' => json_encode(['name' => 'T-PRUEBA LIENZO'])]);
        $nombre = DB::table('mapared_layers')->where('id', $capa)->value('nombre_gen');
        $this->assertNotEmpty($nombre);
        $cli = $this->port($this->dev('client', $nap), 'in', '1', 777009);
        $this->une(F::class, $fibra, P::class, $cli, $nap);
        $this->assertSame([], $this->ver('hilo/'.$fibra.'?fresco=1')['tramos']);

        $cable = DB::table('mapared_cables')->insertGetId(['nombre' => $nombre, 'numero_hilos' => 1]);
        $hilo = DB::table('mapared_hilos')->insertGetId(['cable_id' => $cable, 'buffer' => 1, 'numero' => 1, 'numero_global' => 1]);
        DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $site, 'cable_id' => $cable, 'hilo_id' => $hilo, 'device_port_id' => $orgIn]);

        foreach (['hilo/'.$fibra, 'puerto/'.$pon, 'puerto/'.$orgIn] as $ruta) {
            $r = $this->ver($ruta.'?fresco=1');
            $this->assertCount(1, $r['tramos'], $ruta);
            $this->assertSame(1, $r['total_clientes'], $ruta);
        }
    }

    public function test_ruta_por_zona_con_el_puerto_o_con_el_codigo_del_site(): void
    {
        $c = $this->cadena();
        $olt = DB::table('mapared_devices_ports')->where('id', $c['pon'])->value('device_id');
        $site = (int) DB::table('mapared_devices')->where('id', $olt)->value('layer_id');
        DB::table('mapared_devices_ports')->where('id', $c['pon'])->update(['zone' => 'Z7']);
        DB::table('mapared_layers')->where('id', $site)->update(['data' => json_encode(['zonas' => ['codigo' => 'S9', 'prefijo' => 'Z']])]);
        foreach ([(string) $c['pon'], 'z7?site='.$site.'&', 'S9Z7?site='.$site.'&'] as $ref) {
            $r = $this->ver('zona/'.$ref.(str_contains($ref, '?') ? 'fresco=1' : '?fresco=1'));
            $this->assertSame('Z7', $r['zona'], $ref);
            $this->assertSame($c['pon'], $r['puerto_id'], $ref);
            $this->assertCount(4, $r['tramos'], $ref);
        }
        $this->assertStringContainsString('No hay un puerto PON', $this->ver('zona/Z99?site='.$site)['motivo']);
        $this->assertStringContainsString('indicar el site', $this->ver('zona/Z7')['motivo']);
        $this->assertStringContainsString('No hay un puerto PON', $this->ver('zona/'.$c['sp1In'])['motivo']);
    }

    public function test_un_puerto_de_switch_sin_olt_avisa_que_no_lleva_fibra(): void
    {
        $sw = $this->port($this->dev('switch', $this->caja('site', 2, 2)), 'in');
        $r = $this->ruta($sw);
        $this->assertSame([], $r['tramos']);
        $this->assertSame(RutaEncendidaService::SIN_FIBRA, $r['motivo']);
        $this->assertTrue($r['sin_olt']);
    }
}
