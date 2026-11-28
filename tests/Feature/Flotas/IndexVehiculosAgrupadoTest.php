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
 * #1497: /flotas/api/vehiculos calcula en consultas agrupadas lo mismo que los accesores del modelo
 * (próximo servicio del mantenimiento MÁS RECIENTE, no la fecha más antigua; documentos por vencer/vencidos).
 */
class IndexVehiculosAgrupadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function vehiculo(string $placas): FleetVehicle
    {
        return FleetVehicle::create([
            'client_id' => null, 'plates' => $placas, 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);
    }

    private function mantenimiento(FleetVehicle $v, string $servicio, ?string $proximo): void
    {
        FleetMaintenance::forceCreate([
            'vehicle_id' => $v->id, 'type' => 'preventive', 'service_date' => $servicio,
            'next_service_date' => $proximo, 'labor_cost' => 0, 'parts_cost' => 0, 'other_cost' => 0,
        ]);
    }

    public function test_index_coincide_con_los_accesores_del_modelo(): void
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

        $a = $this->vehiculo('T1497A');
        $this->mantenimiento($a, now()->subYear()->toDateString(), now()->subDays(500)->toDateString());
        $this->mantenimiento($a, now()->subDays(10)->toDateString(), now()->addDays(300)->toDateString());
        $b = $this->vehiculo('T1497B');
        $c = $this->vehiculo('T1497C');
        foreach ([now()->subDays(5), now()->addDays(10), now()->addDays(20), now()->addDays(90)] as $i => $fecha) {
            FleetDocument::forceCreate([
                'vehicle_id' => $c->id, 'document_type' => 'other', 'expiration_date' => $fecha->toDateString(),
            ]);
        }

        DB::enableQueryLog();
        $resp = $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)->actingAs($user)->getJson('/flotas/api/vehiculos')->assertOk();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        $filas = collect($resp->json('vehicles'))->keyBy('id');
        foreach ([$a, $b, $c] as $v) {
            $v = FleetVehicle::find($v->id);
            $this->assertSame($v->next_service_days, $filas[$v->id]['next_service_days'], "next_service_days {$v->plates}");
            $this->assertSame($v->expiring_documents_count, $filas[$v->id]['expiring_documents_count'], "por vencer {$v->plates}");
            $this->assertSame($v->expired_documents_count, $filas[$v->id]['expired_documents_count'], "vencidos {$v->plates}");
        }
        $this->assertGreaterThan(0, $filas[$a->id]['next_service_days'], 'toma el mantenimiento reciente, no el viejo');
        $this->assertNull($filas[$b->id]['next_service_days']);
        $this->assertSame(1, $filas[$c->id]['expired_documents_count']);
        $this->assertSame(2, $filas[$c->id]['expiring_documents_count']);
        $this->assertLessThan(20, $consultas, 'sin N+1');
    }
}
