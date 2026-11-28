<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\LuzEsperadaVsRealService;
use App\Modules\Addons\MapaRed\Services\MedicionesPotenciaService as S;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1656 — mediciones de potencia del técnico por caja/puerto. Datos sintéticos; por nombre de archivo (megaisp_test). */
class MedicionesPotenciaTest extends TestCase
{
    use DatabaseTransactions;

    private function marker(string $dialog): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0]);
    }

    private function dev(string $t, ?int $caja = null, ?int $olt = null, string $n = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $n ?? $t, 'type' => $t, 'layer_id' => $caja, 'olt_id' => $olt]);
    }

    private function port(int $dev, string $t, string $n = '1', ?int $cli = null, ?string $card = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $t, 'device_id' => $dev, 'client_id' => $cli, 'card' => $card]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja]);
    }

    /** @return array{nap:int,olt:int} */
    private function cadena(array $clientes): array
    {
        $now = now()->toDateTimeString();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        $site = $this->marker('site');
        $nap = $this->marker('service_box');
        $pon = $this->port($this->dev('olt', $site, $olt, 'OLT-GEN'), 'out', '3', null, '2');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => '[[0,0],[0,2]]', 'distance' => 1000]);
        $f = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
        $this->une(P::class, $odfIn, F::class, $f, $site);
        $sp = $this->dev('splitter', $nap);
        $this->une(F::class, $f, P::class, $this->port($sp, 'in'), $nap);
        $outs = [];
        for ($k = 1; $k <= 8; $k++) {
            $outs[$k] = $this->port($sp, 'out', (string) $k);
        }
        foreach ($clientes as $i => $cid) {
            $cli = $this->port($this->dev('client', $nap), 'in', (string) ($i + 1), $cid);
            $this->une(P::class, $outs[$i + 1], P::class, $cli, $nap);
        }

        return ['nap' => $nap, 'olt' => $olt];
    }

    private function usuario(array $permisos, string $n): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate(['name' => 'Prueba mediciones', 'login_user' => 'prueba_med_'.$n, 'email' => "prueba_med_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function url(int $caja): string
    {
        return '/mapa-red/api/cajas/'.$caja.'/mediciones';
    }

    public function test_alta_valida_lista_y_evaluacion(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $c = $this->cadena([9701]);
        $puerto = DB::table('mapared_devices_ports')->where('client_id', 9701)->value('id');
        $esp = app(LuzEsperadaVsRealService::class)->porCaja($c['nap'])['filas'][0]['esperada_dbm'];
        $this->assertNotNull($esp);
        $u = $this->usuario(['mapa_red_view', 'mapa_red_medicion_registrar'], 'a');

        $this->actingAs($u)->postJson($this->url($c['nap']), ['puerto_id' => $puerto, 'dbm' => $esp + 1, 'longitud_onda' => 1490, 'nota' => 'prueba'])->assertCreated();
        $this->actingAs($u)->postJson($this->url($c['nap']), ['puerto_id' => $puerto, 'dbm' => $esp - 8, 'longitud_onda' => 1490])->assertCreated();
        $this->actingAs($u)->postJson($this->url($c['nap']), ['dbm' => -35, 'longitud_onda' => 1550])->assertCreated();

        $r = $this->actingAs($u)->getJson($this->url($c['nap']))->assertOk()->json('mediciones');
        $this->assertCount(3, $r);
        $porDbm = collect($r)->keyBy(fn ($m) => (string) $m['dbm']);
        $this->assertSame('ok', $porDbm[(string) round($esp + 1, 2)]['estado']);
        $this->assertSame('desvio', $porDbm[(string) round($esp - 8, 2)]['estado']);
        $this->assertSame('sin_esperada', $porDbm['-35']['estado']);
        $this->assertTrue($porDbm['-35']['fuera_de_rango']);
        $this->assertSame('prueba_med_a', $r[0]['usuario']);

        $fila = app(LuzEsperadaVsRealService::class)->porCaja($c['nap'])['filas'][0];
        $this->assertEqualsWithDelta($esp - 8, $fila['medida_tecnico_dbm'], 0.01);
        $this->assertNotNull($fila['medida_tecnico_at']);
    }

    public function test_lista_sin_nombres_de_clientes(): void
    {
        $c = $this->cadena([9702]);
        $u = $this->usuario(['mapa_red_view', 'mapa_red_medicion_registrar'], 'b');
        $this->actingAs($u)->postJson($this->url($c['nap']), ['dbm' => -20, 'longitud_onda' => 1490])->assertCreated();
        $txt = $this->actingAs($u)->getJson($this->url($c['nap']))->assertOk()->getContent();
        $this->assertStringNotContainsStringIgnoringCase('nombre_cliente', $txt);
        $this->assertStringNotContainsString('"cliente"', $txt);
    }

    public function test_validacion_422(): void
    {
        $a = $this->cadena([9703]);
        $b = $this->cadena([9704]);
        $ajeno = DB::table('mapared_devices_ports')->where('client_id', 9704)->value('id');
        $u = $this->usuario(['mapa_red_view', 'mapa_red_medicion_registrar'], 'c');
        $this->actingAs($u)->postJson($this->url($a['nap']), ['dbm' => 11, 'longitud_onda' => 1490])->assertStatus(422);
        $this->actingAs($u)->postJson($this->url($a['nap']), ['dbm' => -41, 'longitud_onda' => 1490])->assertStatus(422);
        $this->actingAs($u)->postJson($this->url($a['nap']), ['dbm' => -20, 'longitud_onda' => 850])->assertStatus(422);
        $this->actingAs($u)->postJson($this->url($a['nap']), ['dbm' => -20, 'longitud_onda' => 1490, 'puerto_id' => $ajeno])->assertStatus(422);
        $this->assertSame(0, DB::table('mapared_mediciones_potencia')->count());
    }

    public function test_sin_permiso_de_escritura_403(): void
    {
        $c = $this->cadena([9705]);
        $this->actingAs($this->usuario(['mapa_red_view'], 'd'))->postJson($this->url($c['nap']), ['dbm' => -20, 'longitud_onda' => 1490])->assertForbidden();
        $this->actingAs($this->usuario(['mapa_red_view'], 'e'))->getJson($this->url($c['nap']))->assertOk();
        $this->actingAs($this->usuario([], 'f'))->getJson($this->url($c['nap']))->assertForbidden();
    }

    public function test_evaluacion_pura(): void
    {
        $this->assertSame([null, 'sin_esperada'], S::evaluar(-20.0, 1490, null));
        $this->assertSame([null, 'sin_esperada'], S::evaluar(-20.0, 1310, -19.0));
        $this->assertSame([1.0, 'ok'], S::evaluar(-19.0, 1490, -20.0));
        $this->assertSame('desvio', S::evaluar(-30.0, 1490, -20.0)[1]);
        $this->assertTrue(S::fueraDeRango(-30.0));
        $this->assertFalse(S::fueraDeRango(-20.0));
    }

    // ── #1660: permiso PROPIO de mediciones (decisión de Irving, 18-nov) ───────────────────────────────────────

    private function qr(int $caja, string $codigo = 'QRMED001'): string
    {
        DB::table('mapared_layers')->where('id', $caja)->update(['codigo_qr' => $codigo]);

        return $codigo;
    }

    public function test_tecnico_sin_mapa_registra_por_qr_y_no_ve_ni_edita_el_mapa(): void
    {
        $c = $this->cadena([9711]);
        $cod = $this->qr($c['nap']);
        $tec = $this->usuario(['mapa_red_medicion_registrar'], 'tec1');

        $this->actingAs($tec)->get("/mapa-red/c/{$cod}")->assertOk()->assertSee('ficha-caja-movil', false);
        $f = $this->actingAs($tec)->getJson("/mapa-red/api/qr/{$cod}/ficha")->assertOk();
        $f->assertJsonPath('puede_registrar', true)->assertJsonPath('puede_marcar_dudosa', false)->assertJsonPath('caja.existe', true);
        $this->assertNotEmpty($f->json('puertos'));
        $puerto = $f->json('puertos.0.id');

        $this->actingAs($tec)->postJson("/mapa-red/api/qr/{$cod}/mediciones", ['puerto_id' => $puerto, 'dbm' => -19.5, 'longitud_onda' => 1490])->assertCreated()
            ->assertJsonPath('medicion.propia', true);
        $m = DB::table('mapared_mediciones_potencia')->first();
        $this->assertSame([(int) $tec->id, $c['nap'], $puerto, 'qr'], [(int) $m->user_id, (int) $m->layer_id, (int) $m->puerto_id, $m->origen], 'Guarda quién, en qué caja y puerto, y desde dónde');
        $this->assertNotNull($m->medido_at);

        // Nada del mapa con este permiso: ni verlo ni editarlo.
        $this->actingAs($tec)->getJson("/mapa-red/api/cajas/{$c['nap']}/ficha")->assertForbidden();
        $this->actingAs($tec)->getJson("/mapa-red/api/ruta-luz/caja/{$c['nap']}")->assertForbidden();
        $this->actingAs($tec)->putJson('/mapa-red/api/devices/999999', ['name' => 'x'])->assertForbidden();
        $this->assertNotSame(200, $this->actingAs($tec)->get('/mapa-red')->getStatusCode());
    }

    public function test_sin_sesion_o_sin_el_permiso_el_qr_no_abre_ni_registra(): void
    {
        $c = $this->cadena([9712]);
        $cod = $this->qr($c['nap']);

        $this->get("/mapa-red/c/{$cod}")->assertRedirect('/login');
        $this->getJson("/mapa-red/api/qr/{$cod}/ficha")->assertUnauthorized();
        $this->postJson("/mapa-red/api/qr/{$cod}/mediciones", ['dbm' => -20, 'longitud_onda' => 1490])->assertUnauthorized();

        $vista = $this->usuario(['mapa_red_view'], 'vista');
        $this->actingAs($vista)->get("/mapa-red/c/{$cod}")->assertForbidden();
        $this->actingAs($vista)->getJson("/mapa-red/api/qr/{$cod}/ficha")->assertForbidden();
        $this->actingAs($vista)->postJson("/mapa-red/api/qr/{$cod}/mediciones", ['dbm' => -20, 'longitud_onda' => 1490])->assertForbidden();

        // Editar el mapa no da el permiso de mediciones (es separado).
        $editor = $this->usuario(['mapa_red_view', 'maps_site_edit'], 'editor');
        $this->actingAs($editor)->postJson($this->url($c['nap']), ['dbm' => -20, 'longitud_onda' => 1490])->assertForbidden();
        $this->assertSame(0, DB::table('mapared_mediciones_potencia')->count());
    }

    public function test_el_tecnico_ve_y_corrige_solo_las_suyas(): void
    {
        $c = $this->cadena([9713]);
        $t1 = $this->usuario(['mapa_red_medicion_registrar'], 'tec2');
        $t2 = $this->usuario(['mapa_red_medicion_registrar'], 'tec3');
        $id1 = $this->actingAs($t1)->postJson($this->url($c['nap']), ['dbm' => -21, 'longitud_onda' => 1490])->assertCreated()->json('id');
        $id2 = $this->actingAs($t2)->postJson($this->url($c['nap']), ['dbm' => -22, 'longitud_onda' => 1490])->assertCreated()->json('id');

        $lista = $this->actingAs($t1)->getJson($this->url($c['nap']))->assertOk()->json('mediciones');
        $this->assertSame([$id1], array_column($lista, 'id'), 'Solo ve las suyas');

        $this->actingAs($t1)->putJson("/mapa-red/api/mediciones/{$id1}", ['dbm' => -20.5, 'longitud_onda' => 1490, 'nota' => 'corregida'])->assertOk()
            ->assertJsonPath('medicion.dbm', -20.5);
        $this->assertNotNull(DB::table('mapared_mediciones_potencia')->where('id', $id1)->value('corregida_at'));
        $this->assertTrue(DB::table('mapared_historial')->where('entidad_id', $id1)->where('campo', 'dbm')->exists(), 'El antes/después queda en el historial');

        $this->actingAs($t1)->putJson("/mapa-red/api/mediciones/{$id2}", ['dbm' => -10, 'longitud_onda' => 1490])->assertForbidden();
        $this->assertEqualsWithDelta(-22, (float) DB::table('mapared_mediciones_potencia')->where('id', $id2)->value('dbm'), 0.001);
    }

    public function test_el_supervisor_ve_todas_y_marca_dudosa_sin_borrar(): void
    {
        $c = $this->cadena([9714]);
        $puerto = DB::table('mapared_devices_ports')->where('client_id', 9714)->value('id');
        $tec = $this->usuario(['mapa_red_medicion_registrar'], 'tec4');
        $otro = $this->usuario(['mapa_red_medicion_registrar'], 'tec5');
        $id = $this->actingAs($tec)->postJson($this->url($c['nap']), ['puerto_id' => $puerto, 'dbm' => -18, 'longitud_onda' => 1490])->assertCreated()->json('id');
        $this->actingAs($otro)->postJson($this->url($c['nap']), ['dbm' => -23, 'longitud_onda' => 1490])->assertCreated();

        $sup = $this->usuario(['mapa_red_view', 'mapa_red_medicion_marcar_dudosa'], 'sup');
        $this->assertCount(2, $this->actingAs($sup)->getJson($this->url($c['nap']))->assertOk()->json('mediciones'), 'El supervisor ve todas');

        $this->actingAs($tec)->postJson("/mapa-red/api/mediciones/{$id}/dudosa", ['dudosa' => true, 'motivo' => 'x'])->assertForbidden();
        $this->actingAs($sup)->postJson("/mapa-red/api/mediciones/{$id}/dudosa", ['dudosa' => true])->assertStatus(422);
        $this->actingAs($sup)->postJson("/mapa-red/api/mediciones/{$id}/dudosa", ['dudosa' => true, 'motivo' => 'lectura con conector sucio'])->assertOk()
            ->assertJsonPath('medicion.dudosa', true)->assertJsonPath('medicion.dudosa_por', 'prueba_med_sup');
        $this->assertSame(2, DB::table('mapared_mediciones_potencia')->count(), 'Marcar dudosa no borra');

        // Una dudosa no cuenta como la última medida del técnico en «esperada vs medida».
        $fila = collect(app(LuzEsperadaVsRealService::class)->porCaja($c['nap'])['filas'])->firstWhere('puerto_id', $puerto);
        $this->assertNull($fila['medida_tecnico_dbm']);

        $this->actingAs($sup)->postJson("/mapa-red/api/mediciones/{$id}/dudosa", ['dudosa' => false])->assertOk()->assertJsonPath('medicion.dudosa', false);
    }

    /** #1661 — panel del supervisor: permiso, filtros, paginación y costo acotado. */
    public function test_revision_del_supervisor(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $a = $this->cadena([9711]);
        $esp = app(LuzEsperadaVsRealService::class)->porCaja($a['nap'])['filas'][0]['esperada_dbm'];
        $puerto = DB::table('mapared_devices_ports')->where('client_id', 9711)->value('id');
        $tec = $this->usuario(['mapa_red_view', 'mapa_red_medicion_registrar'], 'r1');
        $sup = $this->usuario(['mapa_red_view', 'mapa_red_medicion_marcar_dudosa'], 'r2');
        $url = '/mapa-red/api/mediciones/revision';

        $this->actingAs($tec)->getJson($url)->assertForbidden();
        $this->actingAs($this->usuario(['mapa_red_view'], 'r3'))->getJson($url)->assertForbidden();

        foreach ([$esp + 1, $esp - 8, $esp + 0.5] as $dbm) {
            $this->actingAs($tec)->postJson($this->url($a['nap']), ['puerto_id' => $puerto, 'dbm' => $dbm, 'longitud_onda' => 1490])->assertCreated();
        }
        $this->actingAs($tec)->postJson($this->url($a['nap']), ['dbm' => -35, 'longitud_onda' => 1490])->assertCreated();
        $malo = DB::table('mapared_mediciones_potencia')->where('puerto_id', $puerto)->orderBy('id')->skip(1)->value('id');
        $this->actingAs($sup)->postJson("/mapa-red/api/mediciones/{$malo}/dudosa", ['dudosa' => true, 'motivo' => 'lectura rara'])->assertOk();

        $todo = $this->actingAs($sup)->getJson($url)->assertOk()->json();
        $this->assertSame(4, $todo['total']);
        $this->assertSame(50, $todo['por_pagina']);
        $this->assertSame('prueba_med_r1', $todo['datos'][0]['usuario']);
        $this->assertArrayHasKey('codigo_qr', $todo['datos'][0]);
        $this->assertStringNotContainsStringIgnoringCase('nombre_cliente', json_encode($todo));

        $this->assertCount(1, $this->actingAs($sup)->getJson($url.'?dudosa=1')->json('datos'));
        $this->assertCount(3, $this->actingAs($sup)->getJson($url.'?dudosa=0')->json('datos'));
        $this->assertSame(2, $this->actingAs($sup)->getJson($url.'?estado=desvio')->json('total'));
        $this->assertSame(2, $this->actingAs($sup)->getJson($url.'?estado=ok')->json('total'));
        $this->assertSame(1, $this->actingAs($sup)->getJson($url.'?estado=fuera_de_rango')->json('total'));
        $this->assertSame(0, $this->actingAs($sup)->getJson($url.'?desde='.now()->addDay()->toDateString())->json('total'));
        $this->actingAs($sup)->getJson($url.'?estado=inventado')->assertStatus(422);

        // La esperada se calcula una vez por caja de la página: 4 filas de la misma caja cuestan lo mismo que 1.
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($sup)->getJson($url)->assertOk();
        $con4 = count(DB::getQueryLog());
        DB::table('mapared_mediciones_potencia')->where('id', '!=', $malo)->limit(2)->delete();
        DB::flushQueryLog();
        $this->actingAs($sup)->getJson($url)->assertOk();
        $con2 = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($con2, $con4, 'La esperada no debe recalcularse por fila');
    }
}
