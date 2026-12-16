<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2880 — GET /mapa-red/api/layers/{caja}/resumen. Correr SOLO por nombre de archivo (megaisp_test). */
class ResumenCajaConectadoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_cuenta_salidas_de_splitter_empalmes_y_cliente_sin_puerto(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-RESUMEN', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $p,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $splitter = DB::table('mapared_devices')->insertGetId(['name' => 'S', 'type' => 'splitter', 'layer_id' => $caja]);
        $entrada = DB::table('mapared_devices_ports')->insertGetId(['name' => 'IN', 'type' => 'in', 'device_id' => $splitter]);
        $salidas = [];
        for ($i = 1; $i <= 16; $i++) {
            $salidas[$i] = DB::table('mapared_devices_ports')->insertGetId(['name' => sprintf('%02d', $i), 'type' => 'out', 'device_id' => $splitter]);
        }
        $estados = ['Activo', 'Activo', 'Suspendido'];
        $clientes = [];
        for ($i = 0; $i < 10; $i++) {
            $clientes[$i] = DB::table('client_main_information')->insertGetId(['client_id' => 9400000 + $i, 'estado' => $estados[$i] ?? 'Baja', 'name' => 'PRUEBA ' . $i]);
        }
        $conn = fn ($fromId, $fromType, $toId, $toType) => DB::table('mapared_devices_ports_connections')->insert([
            'from_id' => $fromId, 'from_type' => $fromType, 'to_id' => $toId, 'to_type' => $toType, 'from_element' => 'p' . $fromId, 'to_element' => 'p' . $toId, 'layer_id' => $caja,
        ]);
        for ($i = 0; $i < 10; $i++) {
            $equipo = DB::table('mapared_devices')->insertGetId(['name' => 'C', 'type' => 'client', 'layer_id' => $caja]);
            $puerto = DB::table('mapared_devices_ports')->insertGetId(['name' => 'P', 'type' => 'in', 'device_id' => $equipo, 'client_id' => $clientes[$i]]);
            if ($i < 9) {
                $conn($salidas[$i + 1], MapaRedDevicePort::class, $puerto, MapaRedDevicePort::class);
            }
        }
        // 1 fibra → entrada del splitter
        $conn(999999, 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedFiber', $entrada, MapaRedDevicePort::class);

        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba resumen', 'login_user' => 'prueba_resumen_2880', 'email' => 'prueba_resumen_2880@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);

        $this->getJson("/mapa-red/api/layers/{$caja}/resumen")->assertOk()
            ->assertJsonPath('puertos.total', 16)->assertJsonPath('puertos.ocupados', 9)->assertJsonPath('puertos.libres', 7)
            ->assertJsonPath('empalmes.total', 1)
            ->assertJsonPath('clientes.total', 10)->assertJsonPath('clientes.activos', 2)->assertJsonPath('clientes.sin_puerto', 1)->assertJsonCount(1, 'clientes.sin_puerto_clientes');
    }
}
