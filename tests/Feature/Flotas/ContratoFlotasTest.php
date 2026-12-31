<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3541: prueba de contrato. Las pantallas de GPS y vehículos de Flotas leen solo la base local:
 * con Http::fake() que revienta ante cualquier petición, responden 200 con datos sembrados y no sale ninguna.
 * Solo datos inventados.
 */
class ContratoFlotasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuarioConPermisos(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Contrato', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'contrato_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole('super-administrator');
        $modulo = json_decode(file_get_contents(base_path('app/Modules/Addons/Flotas/module.json')), true);
        foreach (array_column($modulo['permissions'], 'name') as $nombre) {
            Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            $user->givePermissionTo($nombre);
        }
        return $user;
    }

    public function test_pantallas_de_gps_y_vehiculos_no_hacen_peticiones_externas(): void
    {
        foreach (['fleet_vehicles', 'fleet_positions', 'fleet_geofences', 'fleet_assignments'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                $this->markTestSkipped("megaisp_test no tiene la tabla $tabla (esquema atrasado).");
            }
        }
        Http::fake(function ($request) {
            $this->fail('Salió una petición HTTP externa: ' . $request->url());
        });

        $user = $this->usuarioConPermisos();
        $v = FleetVehicle::create([
            'client_id' => null, 'plates' => 'C3541', 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);

        $uris = [
            '/flotas', '/flotas/vehiculos', '/flotas/mapa', "/flotas/{$v->id}",
            '/flotas/api/vehiculos', "/flotas/api/vehiculos/{$v->id}",
            '/flotas/api/vehiculos/data/dashboard', '/flotas/api/vehiculos/data/alertas',
            "/flotas/api/vehiculos/{$v->id}/gps", "/flotas/api/vehiculos/{$v->id}/gps/history",
            "/flotas/api/vehiculos/{$v->id}/geofence-events", '/flotas/api/gps/flota',
        ];
        $fallas = [];
        foreach ($uris as $uri) {
            $status = $this->actingAs($user)->get($uri)->getStatusCode();
            if ($status !== 200) {
                $fallas[] = "$uri → $status";
            }
        }
        $this->assertSame([], $fallas, "Pantallas que no dieron 200:\n" . implode("\n", $fallas));
        Http::assertNothingSent();
    }
}
