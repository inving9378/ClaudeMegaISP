<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetDocument;
use App\Modules\Addons\Flotas\Models\FleetMaintenance;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3535: el listado de vehículos (/flotas/api/vehiculos) no debe hacer consultas por fila.
 * Se mide con 1 vehículo y luego con 30 (cada uno con mantenimiento y documentos) y el número
 * de consultas debe ser el mismo. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasFlotasListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function sembrar(int $cuantos, string $prefijo): void
    {
        for ($i = 1; $i <= $cuantos; $i++) {
            $v = FleetVehicle::create([
                'client_id' => null, 'plates' => $prefijo . $i, 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
                'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
            ]);
            FleetMaintenance::forceCreate([
                'vehicle_id' => $v->id, 'type' => 'preventive', 'service_date' => now()->subDays(10)->toDateString(),
                'next_service_date' => now()->addDays(100)->toDateString(), 'labor_cost' => 0, 'parts_cost' => 0, 'other_cost' => 0,
            ]);
            foreach ([now()->subDays(5), now()->addDays(10)] as $fecha) {
                FleetDocument::forceCreate([
                    'vehicle_id' => $v->id, 'document_type' => 'other', 'expiration_date' => $fecha->toDateString(),
                ]);
            }
        }
    }

    private function medir(User $user): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resp = $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)->getJson('/flotas/api/vehiculos')->assertOk();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [count($resp->json('vehicles')), $consultas];
    }

    public function test_listado_de_vehiculos_no_hace_consultas_por_fila(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Flotas', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole('super-administrator');
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'fleet.view', 'guard_name' => 'web']);
        $user->givePermissionTo('fleet.view');

        $base = FleetVehicle::count();
        $this->sembrar(1, 'Q3535A');
        $this->medir($user); // calienta cachés de permisos/config para que la comparación sea justa
        [$filas1, $q1] = $this->medir($user);
        $this->sembrar(29, 'Q3535B');
        [$filas30, $q30] = $this->medir($user);

        $this->assertSame($base + 1, $filas1);
        $this->assertSame($base + 30, $filas30);
        fwrite(STDERR, "\n[#3535] consultas con 1 vehículo: $q1; con 30: $q30\n");
        $this->assertLessThanOrEqual($q1 + 2, $q30, "Con 30 vehículos hizo $q30 consultas y con 1 hizo $q1: no deben crecer con las filas");
    }
}
