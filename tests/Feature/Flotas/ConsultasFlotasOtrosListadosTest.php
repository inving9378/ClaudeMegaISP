<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetDevice;
use App\Modules\Addons\Flotas\Models\FleetDocument;
use App\Modules\Addons\Flotas\Models\FleetFuelLog;
use App\Modules\Addons\Flotas\Models\FleetGeofence;
use App\Modules\Addons\Flotas\Models\FleetGeofenceEvent;
use App\Modules\Addons\Flotas\Models\FleetMaintenance;
use App\Modules\Addons\Flotas\Models\FleetNotificationLog;
use App\Modules\Addons\Flotas\Models\FleetPosition;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3626: los demás listados de Flotas (mapa, geocercas, documentos, mantenimientos, combustible,
 * alertas, costo por km y log de notificaciones) no deben hacer consultas por fila. Se mide con
 * 1 y luego con 20 filas: el número de consultas debe ser el mismo. Datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasFlotasOtrosListadosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function sembrar(int $cuantos, string $prefijo, int $userId): void
    {
        for ($i = 1; $i <= $cuantos; $i++) {
            $v = FleetVehicle::create([
                'client_id' => null, 'plates' => $prefijo . $i, 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
                'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
                'has_gps' => true,
            ]);
            FleetMaintenance::forceCreate([
                'vehicle_id' => $v->id, 'type' => 'preventive', 'service_date' => now()->subDays(10)->toDateString(),
                'next_service_date' => now()->addDays(100)->toDateString(), 'labor_cost' => 100, 'parts_cost' => 50, 'other_cost' => 0,
            ]);
            foreach ([now()->subDays(5), now()->addDays(10)] as $fecha) {
                FleetDocument::forceCreate([
                    'vehicle_id' => $v->id, 'document_type' => 'other', 'expiration_date' => $fecha->toDateString(),
                ]);
            }
            FleetFuelLog::forceCreate([
                'vehicle_id' => $v->id, 'refuel_date' => now()->subDays(3)->toDateString(),
                'liters' => 30, 'cost' => 600, 'km_at_refuel' => 1100,
            ]);
            $g = FleetGeofence::forceCreate([
                'client_id' => null, 'name' => $prefijo . 'G' . $i, 'type' => 'both', 'active' => true,
                'polygon' => [[19.0, -99.0], [19.0, -98.9], [19.1, -98.9]], 'color' => '#336699',
            ]);
            $g->vehicles()->attach($v->id);
            $d = FleetDevice::forceCreate([
                'vehicle_id' => $v->id, 'imei' => substr($prefijo, -3) . str_pad((string) $i, 12, '0', STR_PAD_LEFT),
                'brand' => 'mock', 'status' => 'active', 'last_seen_at' => now(),
            ]);
            $pos = FleetPosition::forceCreate([
                'vehicle_id' => $v->id, 'device_id' => $d->id, 'lat' => 19.4 + $i / 1000, 'lng' => -99.1, 'speed' => 10,
                'recorded_at' => now(), 'received_at' => now(),
            ]);
            $ev = FleetGeofenceEvent::forceCreate([
                'vehicle_id' => $v->id, 'geofence_id' => $g->id, 'event_type' => 'enter',
                'position_id' => $pos->id, 'occurred_at' => now(), 'created_at' => now(),
            ]);
            FleetNotificationLog::forceCreate([
                'event_id' => $ev->id, 'user_id' => $userId, 'channel' => 'email', 'destination' => 'x@example.test',
                'status' => 'sent', 'sent_at' => now(), 'created_at' => now(),
            ]);
        }
    }

    private function medir(User $user, string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)->getJson($url)->assertOk();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$consultas];
    }

    public static function listados(): array
    {
        return [
            'mapa' => ['/flotas/api/gps/flota'],
            'geocercas' => ['/flotas/api/geocercas'],
            'documentos' => ['/flotas/api/documentos'],
            'mantenimientos' => ['/flotas/api/mantenimientos'],
            'combustible' => ['/flotas/api/combustible'],
            'alertas' => ['/flotas/api/vehiculos/data/alertas'],
            'costo_km' => ['/flotas/api/vehiculos/data/costo-km'],
            'notificaciones' => ['/flotas/api/notificaciones-log'],
        ];
    }

    /** @dataProvider listados */
    public function test_listado_no_hace_consultas_por_fila(string $url): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Flotas', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole('super-administrator');
        foreach (['fleet.view', 'fleet.gps.view', 'fleet.geofences.view', 'fleet.notifications.view'] as $permiso) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $user->givePermissionTo($permiso);
        }

        $this->sembrar(1, 'Q3626A', $id);
        $this->medir($user, $url); // calienta cachés
        [$q1] = $this->medir($user, $url);
        $this->sembrar(19, 'Q3626B', $id);
        [$q20] = $this->medir($user, $url);

        fwrite(STDERR, "\n[#3626] $url consultas con 1: $q1; con 20: $q20\n");
        $this->assertLessThanOrEqual($q1 + 2, $q20, "$url hizo $q20 consultas con 20 filas y $q1 con 1: no deben crecer con las filas");
    }
}
