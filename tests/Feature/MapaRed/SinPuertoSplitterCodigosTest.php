<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3557 — pruebas de #2910: el resumen de la caja dice CUÁL cliente no tiene puerto de splitter. Correr SOLO por nombre de archivo (megaisp_test). */
class SinPuertoSplitterCodigosTest extends TestCase
{
    use DatabaseTransactions;

    private function caja(): int
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-SINPUERTO', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $p,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba sin puerto', 'login_user' => 'prueba_sinpuerto_3557', 'email' => 'prueba_sinpuerto_3557@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);

        return $caja;
    }

    /** Cliente con tarjeta en la caja; $salida = puerto de splitter al que se une (null = sin unión). */
    private function cliente(int $caja, int $codigo, ?int $salida): void
    {
        $cid = DB::table('client_main_information')->insertGetId(['client_id' => $codigo, 'estado' => 'Activo', 'name' => 'PRUEBA ' . $codigo]);
        $equipo = DB::table('mapared_devices')->insertGetId(['name' => 'C', 'type' => 'client', 'layer_id' => $caja]);
        $puerto = DB::table('mapared_devices_ports')->insertGetId(['name' => 'P', 'type' => 'in', 'device_id' => $equipo, 'client_id' => $cid]);
        if ($salida) {
            DB::table('mapared_devices_ports_connections')->insert([
                'from_id' => $salida, 'from_type' => MapaRedDevicePort::class, 'to_id' => $puerto, 'to_type' => MapaRedDevicePort::class,
                'from_element' => 'p' . $salida, 'to_element' => 'p' . $puerto, 'layer_id' => $caja,
            ]);
        }
    }

    private function splitter(int $caja): array
    {
        $s = DB::table('mapared_devices')->insertGetId(['name' => 'S', 'type' => 'splitter', 'layer_id' => $caja]);

        return [
            DB::table('mapared_devices_ports')->insertGetId(['name' => '01', 'type' => 'out', 'device_id' => $s]),
            DB::table('mapared_devices_ports')->insertGetId(['name' => '02', 'type' => 'out', 'device_id' => $s]),
        ];
    }

    public function test_lista_los_codigos_de_los_clientes_sin_puerto_ordenados(): void
    {
        $caja = $this->caja();
        [$s1] = $this->splitter($caja);
        $this->cliente($caja, 9500003, null);
        $this->cliente($caja, 9500001, $s1);
        $this->cliente($caja, 9500002, null);

        $r = $this->getJson("/mapa-red/api/layers/{$caja}/resumen")->assertOk()
            ->assertJsonPath('clientes.total', 3)
            ->assertJsonPath('clientes.sin_puerto', 2);
        $this->assertEquals(['9500002', '9500003'], array_map('strval', $r->json('clientes.sin_puerto_clientes')));
    }

    public function test_si_todos_tienen_puerto_la_lista_va_vacia(): void
    {
        $caja = $this->caja();
        [$s1, $s2] = $this->splitter($caja);
        $this->cliente($caja, 9500011, $s1);
        $this->cliente($caja, 9500012, $s2);

        $this->getJson("/mapa-red/api/layers/{$caja}/resumen")->assertOk()
            ->assertJsonPath('clientes.sin_puerto', 0)
            ->assertJsonCount(0, 'clientes.sin_puerto_clientes');
    }

    public function test_cliente_unido_a_otro_puerto_que_no_es_salida_de_splitter_se_senala(): void
    {
        $caja = $this->caja();
        $this->splitter($caja);
        $otro = DB::table('mapared_devices')->insertGetId(['name' => 'X', 'type' => 'odf', 'layer_id' => $caja]);
        $puertoOtro = DB::table('mapared_devices_ports')->insertGetId(['name' => 'X1', 'type' => 'out', 'device_id' => $otro]);
        $this->cliente($caja, 9500021, $puertoOtro);

        $this->getJson("/mapa-red/api/layers/{$caja}/resumen")->assertOk()
            ->assertJsonPath('clientes.sin_puerto', 1);
    }
}
