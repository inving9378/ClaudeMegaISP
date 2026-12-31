<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetDevice;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3613: quitar el GPS de una unidad desde el panel de Flotas. Solo datos inventados. */
class QuitarGpsPanelTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['fleet_devices', 'fleet_vehicles'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("megaisp_test no tiene la tabla $t (esquema atrasado).");
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(bool $admin): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Gps', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'gps_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($admin) {
            Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
            $u->assignRole('super-administrator');
            $modulo = json_decode(file_get_contents(base_path('app/Modules/Addons/Flotas/module.json')), true);
            foreach (array_column($modulo['permissions'], 'name') as $n) {
                Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
                $u->givePermissionTo($n);
            }
        }

        return $u;
    }

    private function vehiculo(?int $clientId = null): FleetVehicle
    {
        $v = FleetVehicle::create([
            'client_id' => $clientId, 'plates' => 'Q' . strtoupper(Str::random(5)), 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);
        FleetDevice::create(['vehicle_id' => $v->id, 'imei' => (string) random_int(100000000000, 999999999999), 'brand' => 'ruptela', 'status' => 'active']);
        $v->update(['has_gps' => true, 'gps_brand' => 'ruptela']);

        return $v;
    }

    public function test_quita_el_gps_y_conserva_el_device(): void
    {
        $v = $this->vehiculo();
        $this->actingAs($this->usuario(true))->deleteJson("/flotas/api/vehiculos/{$v->id}/gps/device")->assertOk();

        $d = FleetDevice::whereNull('vehicle_id')->where('status', 'unregistered')->first();
        $this->assertNotNull($d);
        $this->assertSame(0, FleetDevice::where('vehicle_id', $v->id)->count());
        $this->assertFalse((bool) $v->fresh()->has_gps);
    }

    public function test_sin_permiso_da_403(): void
    {
        $v = $this->vehiculo();
        $this->actingAs($this->usuario(false))->deleteJson("/flotas/api/vehiculos/{$v->id}/gps/device")->assertStatus(403);
        $this->assertTrue((bool) $v->fresh()->has_gps);
    }

    public function test_unidad_de_cliente_da_404(): void
    {
        $v = $this->vehiculo(987654);
        $this->actingAs($this->usuario(true))->deleteJson("/flotas/api/vehiculos/{$v->id}/gps/device")->assertStatus(404);
        $this->assertTrue((bool) $v->fresh()->has_gps);
    }
}
