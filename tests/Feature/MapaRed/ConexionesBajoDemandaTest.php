<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1338 — carga ligera del site y conexiones bajo demanda (al encender el ojo). Lo que se cuida: la
 * conexión que llega por equipo es IDÉNTICA a la de la carga completa, y la carga completa (las demás
 * pantallas) no cambia. Datos sintéticos en una transacción. Correr SOLO por nombre de archivo
 * (megaisp_test), nunca el directorio.
 */
class ConexionesBajoDemandaTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $caja = 0;
    private int $odf = 0;
    private int $olt = 0;
    private int $entrada = 0;
    private array $hilos = [];
    private int $corteMenor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-OJOS', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = fn (array $extra) => DB::table('mapared_layers')->insertGetId($extra + [
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = $capa(['dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE']);
        $this->caja = $capa(['dialog' => 'service_box', 'data' => json_encode(['name' => 'PRUEBA-CAJA']), 'text' => 'PRUEBA-CAJA']);
        $troncal = $capa(['type' => 'polyline', 'dialog' => 'route', 'data' => json_encode(['name' => 'PRUEBA-TRONCAL']), 'text' => 'PRUEBA-TRONCAL']);

        $equipo = fn (string $tipo, int $layer) => DB::table('mapared_devices')->insertGetId([
            'name' => "PRUEBA-{$tipo}", 'type' => $tipo, 'layer_id' => $layer, 'position_x' => 20, 'position_y' => 20,
            'data' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $puerto = fn (int $equipo, string $tipo) => DB::table('mapared_devices_ports')->insertGetId([
            'name' => '01', 'type' => $tipo, 'card' => null, 'device_id' => $equipo, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->odf = $equipo('organizer', $this->site);
        $this->olt = $equipo('olt', $this->site);
        $odfEntra = $puerto($this->odf, 'in');
        $odfSale = $puerto($this->odf, 'out');
        $oltSale = $puerto($this->olt, 'out');

        foreach ([1, 2] as $n) {
            $this->hilos[] = DB::table('mapared_fibers')->insertGetId([
                'parent_buffer' => 1, 'buffer' => 1, 'number' => $n, 'color' => 'blue-7', 'fiber_id' => $troncal, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $this->entrada = DB::table('mapared_layers_routes')->insertGetId([
            'route_id' => $troncal, 'layer_id' => $this->site, 'position_x' => 20, 'position_y' => 20, 'direction' => 'right', 'input' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        // Dos cortes del hilo 1 en la entrada 1 (gana el de id menor) y uno del hilo 2 en otra entrada.
        $corte = fn (int $hilo, int $input) => DB::table('mapared_fibers_cut')->insertGetId([
            'fiber_id' => $hilo, 'layer_id' => $this->site, 'current_input' => $input, 'state' => 'close', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->corteMenor = $corte($this->hilos[0], 1);
        $corte($this->hilos[0], 1);
        $corte($this->hilos[1], 2);

        $conexion = fn (array $c) => DB::table('mapared_devices_ports_connections')->insertGetId($c + [
            'layer_id' => $this->site, 'type' => 'default', 'width' => 4, 'animate' => 'default', 'from_input' => 0, 'to_input' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $P = MapaRedDevicePort::class;
        $conexion(['from_type' => $P, 'from_id' => $oltSale, 'to_type' => $P, 'to_id' => $odfEntra, 'connection_type' => 'port-to-port',
            'from_element' => "olt-port-out-{$oltSale}", 'to_element' => "organizer-port-in-{$odfEntra}"]);
        $conexion(['from_type' => MapaRedFiber::class, 'from_id' => $this->hilos[1], 'from_input' => 1, 'from_route_id' => $this->entrada,
            'to_type' => $P, 'to_id' => $odfSale, 'connection_type' => 'fiber-to-port',
            'from_element' => "polyline-port-{$this->hilos[1]}-{$this->entrada}", 'to_element' => "organizer-port-out-{$odfSale}"]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba ojos', 'login_user' => "prueba_ojos_{$n}", 'email' => "prueba_ojos_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function completa(): array
    {
        return $this->postJson("/mapa-red/api/layers/configuration/{$this->site}")->assertOk()->json();
    }

    private function conexiones(array $query): array
    {
        return $this->getJson("/mapa-red/api/layers/{$this->site}/conexiones?" . http_build_query($query))->assertOk()->json('connections');
    }

    public function test_la_carga_ligera_no_trae_conexiones_y_trae_conteos(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $completa = $this->completa();
        $ligera = $this->postJson("/mapa-red/api/layers/configuration/{$this->site}", ['ligero' => 1])->assertOk()->json();

        $this->assertArrayNotHasKey('connections', $ligera);
        $this->assertSame($completa['devices'], $ligera['devices']);
        $this->assertSame($completa['routes'], $ligera['routes']);
        $this->assertCount(2, $ligera['conexiones_ligeras']);
        foreach ($ligera['conexiones_ligeras'] as $c) {
            $llena = collect($completa['connections'])->firstWhere('id', $c['id']);
            $this->assertSame(array_intersect_key($llena, $c), $c);
        }
        $this->assertEquals([$this->odf => 2, $this->olt => 1], $ligera['conteo_conexiones']['equipos']);
        $this->assertSame([(string) $this->entrada => 1], $ligera['conteo_conexiones']['entradas']);
    }

    /** #3152 — el ODF marca el lado A/B con `data.dual`; la carga ligera solo suma eso y solo en esas filas. */
    public function test_la_carga_ligera_trae_el_par_dual_y_nada_mas_de_data(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $id = $this->completa()['connections'][0]['id'];
        \Illuminate\Support\Facades\DB::table('mapared_devices_ports_connections')->where('id', $id)
            ->update(['data' => json_encode(['dual' => ['par' => 'p1', 'lado' => 'A'], 'otro' => 1])]);

        $ligeras = collect($this->postJson("/mapa-red/api/layers/configuration/{$this->site}", ['ligero' => 1])->assertOk()->json('conexiones_ligeras'));

        $this->assertSame(['dual' => ['par' => 'p1', 'lado' => 'A']], $ligeras->firstWhere('id', $id)['data']);
        $this->assertArrayNotHasKey('data', $ligeras->firstWhere('id', '!=', $id));
    }

    public function test_cada_conexion_por_equipo_es_identica_a_la_de_la_carga_completa(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $porId = collect($this->completa()['connections'])->keyBy('id');

        $delOlt = $this->conexiones(['equipos' => [$this->olt]]);
        $this->assertCount(1, $delOlt);
        $this->assertSame($porId[$delOlt[0]['id']], $delOlt[0]);

        $deLaEntrada = $this->conexiones(['entradas' => [$this->entrada]]);
        $this->assertCount(1, $deLaEntrada);
        $this->assertSame($porId[$deLaEntrada[0]['id']], $deLaEntrada[0]);

        // «Mostrar todos»: un solo envío con todo.
        $todas = $this->conexiones(['equipos' => [$this->odf, $this->olt], 'entradas' => [$this->entrada]]);
        $this->assertSame($porId->sortKeys()->values()->all(), collect($todas)->sortBy('id')->values()->all());
    }

    public function test_el_corte_de_cada_hilo_sale_en_una_consulta_y_gana_el_de_id_menor(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        DB::enableQueryLog();
        $hilos = collect($this->completa()['routes'][0]['fibers'])->keyBy('id');
        $consultasDeCortes = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'mapared_fibers_cut'))->count();

        $this->assertSame($this->corteMenor, $hilos[$this->hilos[0]]['current_cut']['id']);
        $this->assertNull($hilos[$this->hilos[1]]['current_cut']); // su corte es de otra entrada
        $this->assertSame(1, $consultasDeCortes);
    }

    public function test_las_demas_pantallas_siguen_recibiendo_todo(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $caja = $this->postJson("/mapa-red/api/layers/configuration/{$this->caja}", ['ligero' => 1])->assertOk()->json();
        $this->assertArrayHasKey('connections', $caja);
        $this->assertArrayNotHasKey('conexiones_ligeras', $caja);
    }

    public function test_sin_permiso_del_mapa_no_ve_conexiones(): void
    {
        $this->actingAs($this->usuario([]));
        $this->getJson("/mapa-red/api/layers/{$this->site}/conexiones?equipos[]={$this->olt}")->assertForbidden();
    }
}
