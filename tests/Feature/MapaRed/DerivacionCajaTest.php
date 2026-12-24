<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2058 — la Derivación de una caja EXISTENTE sale de la lectura que ya usa el mapa (layers/configuration): entrada, splitter
 * con 16 puntas, tarjetas de cliente y drops, más lo de las tablas nuevas cuando existe. Datos genéricos. Correr SOLO por
 * nombre de archivo (megaisp_test).
 */
class DerivacionCajaTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja;
    private int $ruta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permisos = ['mapa_red_view', 'maps_service_box_edit', 'mapa_red.caja.view'];
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba derivacion', 'login_user' => 'prueba_derivacion_caja', 'email' => 'prueba_derivacion_caja@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo($permisos);
        $this->actingAs($u);
        $this->caja = $this->capa('service_box', 'Caja A');
        $this->ruta = $this->capa('route', 'Troncal A');
    }

    private function capa(string $dialog, string $t): int
    {
        $now = now();

        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name',
            'classification' => 'project', 'coords' => '[]', 'data' => json_encode(['name' => $t]), 'text' => $t, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function equipo(string $tipo, ?int $padre = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo === 'splitter' ? 'Caja A' : $tipo, 'type' => $tipo,
            'layer_id' => $this->caja, 'parent_id' => $padre, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function puerto(int $equipo, string $tipo, ?string $nombre = null, ?int $cliente = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['device_id' => $equipo, 'type' => $tipo, 'name' => $nombre,
            'client_id' => $cliente, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function conectar(string $deTipo, int $de, int $deEntrada, int $a, string $tipo): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['layer_id' => $this->caja, 'from_type' => $deTipo, 'from_id' => $de, 'from_input' => $deEntrada,
            'to_type' => MapaRedDevicePort::class, 'to_id' => $a, 'to_input' => 0, 'from_element' => "origen-{$de}", 'to_element' => "port-{$a}", 'connection_type' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Caja con modelo viejo: troncal de 12 hilos en la entrada 1, splitter 1:16 y $n clientes ocupando salidas y drop. */
    private function cajaOcupada(int $n): array
    {
        $now = now();
        DB::table('mapared_layers_routes')->insert(['route_id' => $this->ruta, 'layer_id' => $this->caja, 'input' => 1, 'position_x' => 20, 'position_y' => 20,
            'direction' => 'right', 'created_at' => $now, 'updated_at' => $now]);
        $hilos = [];
        for ($i = 1; $i <= 12; $i++) {
            $hilos[$i] = DB::table('mapared_fibers')->insertGetId(['fiber_id' => $this->ruta, 'buffer' => 1, 'number' => $i, 'color' => 'blue', 'created_at' => $now, 'updated_at' => $now]);
        }
        $charola = $this->equipo('charole');
        $splitter = $this->equipo('splitter', $charola);
        $in = $this->puerto($splitter, 'in', 'IN');
        $salidas = [];
        for ($i = 1; $i <= 16; $i++) {
            $salidas[$i] = $this->puerto($splitter, 'out', sprintf('%02d', $i));
        }
        $this->conectar(MapaRedFiber::class, $hilos[1], 1, $in, 'fiber-to-port');
        $drop = $this->equipo('drop');
        $clientes = [];
        for ($i = 1; $i <= $n; $i++) {
            $clientes[$i] = DB::table('client_main_information')->insertGetId(['client_id' => 900000 + $i, 'name' => 'Persona', 'father_last_name' => "Prueba {$i}",
                'estado' => $i === 2 ? 'Bloqueado' : 'Activo', 'address' => "Calle Ejemplo {$i}", 'password' => 'secreto-ficticio']);
            $p = $this->puerto($this->equipo('client', $charola), 'in', null, $clientes[$i]);
            $this->puerto($drop, 'drop_out', null, $clientes[$i]);
            $this->conectar(MapaRedDevicePort::class, $salidas[$i], 0, $p, 'port-to-port');
        }

        return $clientes;
    }

    private function config(): array
    {
        return $this->postJson("/mapa-red/api/layers/configuration/{$this->caja}")->assertOk()->json();
    }

    private function de(array $config, string $tipo): array
    {
        return array_values(array_filter($config['devices'], fn ($d) => $d['type'] === $tipo));
    }

    public function test_caja_ocupada_trae_entrada_16_puntas_tres_tarjetas_y_tres_drops(): void
    {
        $this->cajaOcupada(3);
        $c = $this->config();

        $this->assertCount(1, $c['routes']);
        $this->assertSame(1, $c['routes'][0]['current_input']);
        $this->assertCount(12, $c['routes'][0]['fibers']);
        $splitters = $this->de($c, 'splitter');
        $this->assertCount(1, $splitters);
        $salidas = array_values(array_filter($splitters[0]['ports'], fn ($p) => $p['type'] === 'out'));
        $this->assertSame(array_map(fn ($i) => sprintf('%02d', $i), range(1, 16)), array_column($salidas, 'name'));
        $this->assertCount(3, $this->de($c, 'client'));
        $this->assertCount(3, $this->de($c, 'drop')[0]['ports']);
        $this->assertCount(4, $c['connections']);
        $this->assertNotNull($c['connections'][0]['from']);
        $this->assertNotNull($c['connections'][0]['to']);
    }

    public function test_cada_cliente_trae_numero_nombre_color_y_direccion_pero_nunca_la_ficha_completa(): void
    {
        $this->cajaOcupada(2);
        $c = $this->config();
        $puerto = $this->de($c, 'client')[1]['ports'][0];

        // #2320: la caja también entrega el plan del cliente (solo su nombre); la ficha completa sigue sin viajar.
        // 16-dic (pedido de Irving, bff182345): y la velocidad del plan en Mbps, de la misma consulta.
        $this->assertSame(['id', 'client_id', 'client_name_with_fathers_names', 'estado', 'css_state', 'address', 'plan', 'velocidad'], array_keys($puerto['client']));
        $this->assertSame(900002, $puerto['client']['client_id']);
        $this->assertSame('Persona Prueba 2', $puerto['client']['client_name_with_fathers_names']);
        $this->assertSame('client-block', $puerto['client']['css_state']);
        $this->assertSame('Calle Ejemplo 2', $this->de($c, 'drop')[0]['ports'][1]['client']['address']);
        $this->assertStringNotContainsString('secreto-ficticio', json_encode($c));
    }

    public function test_sin_medicion_la_potencia_no_se_inventa(): void
    {
        $this->cajaOcupada(3);
        $p = $this->getJson("/mapa-red/api/service-box/{$this->caja}/potencia?sin_vivo=1")->assertOk()->json();

        // Una fila por puerto (tarjeta y drop); los totales cuentan clientes.
        $this->assertCount(3, array_unique(array_column($p['clientes'], 'client_id')));
        $this->assertSame(3, $p['total_clientes']);
        $this->assertSame(3, $p['sin_onu']);
        $this->assertNull($p['potencia_caja_dbm']);
        foreach ($p['clientes'] as $f) {
            $this->assertNull($f['actual_dbm']);
            $this->assertFalse($f['tiene_onu']);
        }
    }

    public function test_16_clientes_cuestan_las_mismas_consultas_que_3(): void
    {
        $medir = function (int $n): array {
            $this->caja = $this->capa('service_box', "Caja {$n}");
            $this->ruta = $this->capa('route', "Troncal {$n}");
            DB::table('client_main_information')->whereBetween('client_id', [900001, 900016])->delete();
            $this->cajaOcupada($n);
            $out = [];
            foreach (['config' => fn () => $this->config(), 'potencia' => fn () => $this->getJson("/mapa-red/api/service-box/{$this->caja}/potencia?sin_vivo=1")->assertOk()] as $k => $f) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $f();
                $out[$k] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            return $out;
        };
        $medir(1); // calienta la caché de permisos
        $tres = $medir(3);
        $lleno = $medir(16);

        $this->assertSame($tres, $lleno);
    }

    public function test_datos_nuevos_y_viejos_conviven_sin_duplicar(): void
    {
        $this->cajaOcupada(3);
        $this->postJson("/mapa-red/api/cajas/{$this->caja}/completa")->assertStatus(405);
        $dev = $this->equipo('splitter');
        DB::table('mapared_caja_splitters')->insert(['layer_id' => $this->caja, 'splitter_id' => $dev, 'ratio' => '1:8', 'estimado' => true, 'created_at' => now(), 'updated_at' => now()]);

        $nuevo = $this->getJson("/mapa-red/api/cajas/{$this->caja}/completa")->assertOk()->json();
        $viejo = $this->config();

        // El splitter nuevo vive en las tablas nuevas y no tiene puertos viejos: la pantalla lo reconoce por su id y no lo repite.
        $this->assertSame([$dev], array_column($nuevo['splitters'], 'splitter_id'));
        $conPuertos = array_values(array_filter($this->de($viejo, 'splitter'), fn ($d) => count($d['ports']) > 0));
        $this->assertCount(1, $conPuertos);
        $this->assertNotSame($dev, $conPuertos[0]['id']);
        $this->assertSame([], $nuevo['entradas']);
    }

    public function test_caja_de_empalme_trae_ficha_plan_y_ultima_potencia_sin_escribir(): void
    {
        $this->caja = $this->capa('junction_box', 'Empalme A');
        $this->cajaOcupada(2);
        $now = now();
        $plan = DB::table('internets')->insertGetId(['title' => 'Plan Prueba 100', 'service_name' => 'Plan Prueba 100', 'price' => 0, 'tax_include' => 0, 'tax' => 0,
            'download_speed' => 1, 'upload_speed' => 1, 'guaranteed_speed_limit' => 1, 'priority' => 1, 'aggregation' => 1, 'burst' => 0]);
        Schema::disableForeignKeyConstraints();
        DB::table('client_internet_services')->insert(['client_id' => 900001, 'internet_id' => $plan, 'pay_period' => 'x']);
        Schema::enableForeignKeyConstraints();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('olt_onus')->insert(['olt_id' => $olt, 'sn' => 'PRUEBA2320', 'client_id' => 900001, 'signal_1490' => -22.4, 'last_synced_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        $puertos = array_map(fn ($d) => $d['ports'][0], $this->de($this->config(), 'client'));

        $this->assertSame(900001, $puertos[0]['client']['client_id']);
        $this->assertSame('Plan Prueba 100', $puertos[0]['client']['plan']);
        $this->assertSame(-22.4, $puertos[0]['potencia']['actual_dbm']);
        $this->assertFalse($puertos[0]['potencia']['en_vivo']);
        $this->assertNotNull($puertos[0]['potencia']['leida_at']);
        $this->assertNull($puertos[1]['client']['plan']);
        $this->assertNull($puertos[1]['potencia']['actual_dbm']);
        // Es solo lectura: abrir la caja no captura la toma inicial.
        $this->assertSame(0, DB::table('mapared_devices_ports')->whereNotNull('potencia_inicial_dbm')->whereIn('id', array_column($puertos, 'id'))->count());
    }

    public function test_caja_vacia(): void
    {
        $c = $this->config();

        $this->assertSame([], $c['devices']);
        $this->assertSame([], $c['routes']);
        $n = $this->getJson("/mapa-red/api/cajas/{$this->caja}/completa")->assertOk()->json();
        $this->assertSame([[], [], []], [$n['entradas'], $n['splitters'], $n['empalmes']]);
    }
}
