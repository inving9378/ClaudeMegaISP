<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2455 — «Ir al otro extremo»: las cajas vecinas de cada entrada sobre su cable. Datos genéricos sobre una línea recta
 * (Caja A ← 100 m → Caja B ← 100 m → Site C). Correr SOLO por nombre de archivo (megaisp_test).
 */
class OtrosExtremosCajaTest extends TestCase
{
    use DatabaseTransactions;

    private array $l = [];
    private array $e = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        // Línea norte-sur: 0.0009° de latitud ≈ 100 m.
        $mk = fn (string $dialog, string $t, ?float $lat, string $tipo = 'marker', ?string $coords = null) => DB::table('mapared_layers')->insertGetId([
            'type' => $tipo, 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'classification' => 'network',
            'coords' => $coords ?? '[]', 'data' => json_encode(['name' => $t]), 'text' => $t, 'lat' => $lat, 'lng' => $lat === null ? null : -99.0,
            'created_at' => $now, 'updated_at' => $now]);
        $this->l['a'] = $mk('junction_box', 'Caja A', 19.0);
        $this->l['b'] = $mk('service_box', 'Caja B', 19.0009);
        $this->l['c'] = $mk('site', 'Site C', 19.0018);
        $this->l['sola'] = $mk('service_box', 'Caja sola', 19.5);
        $linea = json_encode([['lat' => 19.0, 'lng' => -99.0], ['lat' => 19.0018, 'lng' => -99.0]]);
        $this->l['cable'] = $mk('route', 'Troncal prueba', null, 'polyline', $linea);
        $this->l['suelto'] = $mk('route', 'Cable sin otro extremo', null, 'polyline', $linea);
        $ent = fn (string $capa, string $cable, int $input) => DB::table('mapared_layers_routes')->insertGetId([
            'layer_id' => $this->l[$capa], 'route_id' => $this->l[$cable], 'input' => $input, 'direction' => 'right',
            'position_x' => 0, 'position_y' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $this->e['a'] = $ent('a', 'cable', 1);
        $this->e['b'] = $ent('b', 'cable', 1);
        $this->e['c'] = $ent('c', 'cable', 1);
        $this->e['sola'] = $ent('sola', 'suelto', 1);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba extremos', 'login_user' => 'prueba_otro_extremo', 'email' => 'prueba_otro_extremo@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo(['mapa_red_view']);
        $this->actingAs($u);
    }

    private function extremos(string $capa): array
    {
        $r = $this->getJson("/mapa-red/api/cajas/{$this->l[$capa]}/otros-extremos");
        $this->assertSame(200, $r->status(), $r->getContent());

        return $r->json('entradas');
    }

    public function test_con_la_clave_apagada_no_responde_y_la_lectura_completa_lo_dice(): void
    {
        config(['mapared.ir_otro_extremo' => false]);
        $this->getJson("/mapa-red/api/cajas/{$this->l['a']}/otros-extremos")->assertStatus(404);
        $this->assertFalse($this->getJson("/mapa-red/api/cajas/{$this->l['a']}/completa")->json('caja_ir_otro_extremo'));
        config(['mapared.ir_otro_extremo' => true]);
        $this->assertTrue($this->getJson("/mapa-red/api/cajas/{$this->l['a']}/completa")->json('caja_ir_otro_extremo'));
    }

    /** #2456 — el zoom de las cajas también viaja en la lectura completa, detrás de su propia clave. */
    public function test_la_lectura_completa_dice_si_las_cajas_tienen_zoom(): void
    {
        config(['mapared.caja_zoom' => false]);
        $this->assertFalse($this->getJson("/mapa-red/api/cajas/{$this->l['a']}/completa")->json('caja_zoom'));
        config(['mapared.caja_zoom' => true]);
        $this->assertTrue($this->getJson("/mapa-red/api/cajas/{$this->l['a']}/completa")->json('caja_zoom'));
    }

    public function test_la_caja_del_final_va_a_la_vecina_y_la_de_paso_a_las_dos(): void
    {
        config(['mapared.ir_otro_extremo' => true]);
        $a = $this->extremos('a')[$this->e['a']];
        $this->assertSame($this->l['cable'], $a['cable_id']);
        $this->assertCount(1, $a['destinos'], 'al final del cable solo hay un vecino: la caja B, no el site del otro lado');
        $this->assertSame(['id' => $this->l['b'], 'nombre' => 'Caja B', 'es_caja' => true, 'sentido' => 'despues'],
            array_intersect_key($a['destinos'][0], array_flip(['id', 'nombre', 'es_caja', 'sentido'])));
        $this->assertEqualsWithDelta(100, $a['destinos'][0]['metros'], 3);

        $b = $this->extremos('b')[$this->e['b']]['destinos'];
        $this->assertSame([$this->l['a'], $this->l['c']], array_column($b, 'id'), 'caja de paso: antes y después');
        $this->assertSame(['antes', 'despues'], array_column($b, 'sentido'));

        $c = $this->extremos('c')[$this->e['c']]['destinos'];
        $this->assertSame([$this->l['b']], array_column($c, 'id'));
        $this->assertTrue($this->extremos('b')[$this->e['b']]['destinos'][1]['abrible'], 'el site también se abre');
        $this->assertFalse($this->extremos('b')[$this->e['b']]['destinos'][1]['es_caja'], 'el site no es caja');
    }

    public function test_un_cable_sin_otro_extremo_registrado_queda_sin_dato(): void
    {
        config(['mapared.ir_otro_extremo' => true]);
        $this->assertSame([], $this->extremos('sola')[$this->e['sola']]['destinos']);
        $this->assertSame([], $this->getJson('/mapa-red/api/cajas/'.$this->l['cable'].'/otros-extremos')->json('entradas'), 'capa sin entradas');
    }

    public function test_sin_trazo_del_cable_da_todas_las_demas_capas(): void
    {
        config(['mapared.ir_otro_extremo' => true]);
        DB::table('mapared_layers')->where('id', $this->l['cable'])->update(['coords' => '[]']);
        $this->assertEqualsCanonicalizing([$this->l['a'], $this->l['c']], array_column($this->extremos('b')[$this->e['b']]['destinos'], 'id'));
    }

    public function test_son_tres_consultas_sin_importar_las_entradas(): void
    {
        config(['mapared.ir_otro_extremo' => true]);
        DB::enableQueryLog();
        app(\App\Modules\Addons\MapaRed\Support\OtrosExtremosCaja::class)->deCaja($this->l['b']);
        $this->assertCount(3, DB::getQueryLog());
    }

    /** #2498 — un site ligado al cable derivado pero fuera de su trazo no es vecino; el mismo cable por dos entradas no repite «antes». */
    public function test_capa_fuera_del_trazo_no_es_vecina_y_el_mismo_cable_no_repite_sentido(): void
    {
        $now = now()->toDateTimeString();
        // Derivado que arranca en Caja B y baja hacia el sur (lejos del site C); trae una caja D sobre su trazo.
        $linea = json_encode([['lat' => 19.0009, 'lng' => -99.0], ['lat' => 18.9990, 'lng' => -99.0]]);
        $mk = fn (string $dialog, string $t, ?float $lat, string $tipo, string $coords) => DB::table('mapared_layers')->insertGetId([
            'type' => $tipo, 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'classification' => 'network',
            'coords' => $coords, 'data' => json_encode(['name' => $t]), 'text' => $t, 'lat' => $lat, 'lng' => $lat === null ? null : -99.0,
            'created_at' => $now, 'updated_at' => $now]);
        $deriv = $mk('route', 'Derivado', null, 'polyline', $linea);
        $d = $mk('junction_box', 'Caja D', 18.9995, 'marker', '[]');
        $site = $mk('site', 'Site lejano', 19.01, 'marker', '[]');
        $ent = fn (int $capa, int $cable, int $input) => DB::table('mapared_layers_routes')->insertGetId([
            'layer_id' => $capa, 'route_id' => $cable, 'input' => $input, 'direction' => 'right',
            'position_x' => 0, 'position_y' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $segunda = $ent($this->l['b'], $this->l['cable'], 2);   // mismo cable, segunda entrada
        $tercera = $ent($this->l['b'], $deriv, 3);
        $ent($d, $deriv, 1);
        $ent($site, $deriv, 5);                                 // ligado al derivado pero a >1 km de su trazo

        $r = $this->extremos('b');
        $this->assertSame([$this->l['a'], $this->l['c']], array_column($r[$this->e['b']]['destinos'], 'id'));
        $this->assertSame([$this->l['c']], array_column($r[$segunda]['destinos'], 'id'));
        $this->assertSame([$d], array_column($r[$tercera]['destinos'], 'id'));
    }
}
