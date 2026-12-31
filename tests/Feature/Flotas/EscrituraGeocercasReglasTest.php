<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetGeofence;
use App\Modules\Addons\Flotas\Models\FleetGeofenceRule;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3622: alta, edición y baja de geocercas y reglas del panel de Flotas. Solo datos inventados. */
class EscrituraGeocercasReglasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['fleet_geofences', 'fleet_geofence_rules', 'fleet_vehicles'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("megaisp_test no tiene la tabla $t (esquema atrasado).");
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Escritura', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'esc_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->user = User::find($id);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $this->user->assignRole('super-administrator');
        $modulo = json_decode(file_get_contents(base_path('app/Modules/Addons/Flotas/module.json')), true);
        foreach (array_column($modulo['permissions'], 'name') as $n) {
            Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
            $this->user->givePermissionTo($n);
        }
    }

    private function vehiculo(string $placas): FleetVehicle
    {
        return FleetVehicle::create([
            'client_id' => null, 'plates' => $placas, 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);
    }

    private function geo(array $extra = []): array
    {
        return array_merge([
            'name' => 'Zona prueba', 'type' => 'both',
            'polygon' => [[19.0, -99.0], [19.1, -99.0], [19.1, -99.1]],
        ], $extra);
    }

    public function test_geocerca_invalida_da_422(): void
    {
        $this->actingAs($this->user)->postJson('/flotas/api/geocercas', $this->geo(['polygon' => [[19, -99], [19.1, -99]]]))->assertStatus(422);
        $this->actingAs($this->user)->postJson('/flotas/api/geocercas', $this->geo(['polygon' => [[200, -99], [19.1, -99], [19.1, -99.1]]]))->assertStatus(422);
        $this->actingAs($this->user)->postJson('/flotas/api/geocercas', $this->geo(['polygon' => [[19, -199], [19.1, -99], [19.1, -99.1]]]))->assertStatus(422);
        $muchos = array_fill(0, 201, [19.0, -99.0]);
        $this->actingAs($this->user)->postJson('/flotas/api/geocercas', $this->geo(['polygon' => $muchos]))->assertStatus(422);
    }

    public function test_ciclo_de_geocerca(): void
    {
        $v1 = $this->vehiculo('E3622A');
        $v2 = $this->vehiculo('E3622B');

        $r = $this->actingAs($this->user)->postJson('/flotas/api/geocercas', $this->geo(['vehicle_ids' => [$v1->id]]))->assertStatus(201);
        $id = $r->json('geofence.id');
        $this->assertSame(1, $r->json('geofence.vehicles_count'));

        $this->actingAs($this->user)->putJson("/flotas/api/geocercas/$id", $this->geo(['name' => 'Renombrada']))->assertStatus(200);
        $this->assertSame('Renombrada', FleetGeofence::find($id)->name);

        $this->actingAs($this->user)->postJson("/flotas/api/geocercas/$id/vehiculos", ['vehicle_ids' => [$v1->id, $v2->id]])->assertOk();
        $this->assertSame(2, FleetGeofence::find($id)->vehicles()->count());

        $this->actingAs($this->user)->deleteJson("/flotas/api/geocercas/$id")->assertOk();
        $this->assertNull(FleetGeofence::find($id));
        $this->assertNotNull(FleetGeofence::withTrashed()->find($id));
    }

    private function regla(array $extra = []): array
    {
        return array_merge(['name' => 'Regla prueba', 'event_types' => ['enter'], 'channels' => ['email']], $extra);
    }

    public function test_reglas_validacion_y_ciclo(): void
    {
        $this->actingAs($this->user)->postJson('/flotas/api/reglas', $this->regla(['channels' => []]))->assertStatus(422);
        $this->actingAs($this->user)->postJson('/flotas/api/reglas', $this->regla(['time_from' => '08:00']))->assertStatus(422);

        $r = $this->actingAs($this->user)->postJson('/flotas/api/reglas', $this->regla(['active' => true]))->assertStatus(201);
        $id = $r->json('rule.id');

        $t = $this->actingAs($this->user)->postJson("/flotas/api/reglas/$id/toggle")->assertOk();
        $this->assertFalse($t->json('active'));
        $t = $this->actingAs($this->user)->postJson("/flotas/api/reglas/$id/toggle")->assertOk();
        $this->assertTrue($t->json('active'));

        $this->actingAs($this->user)->deleteJson("/flotas/api/reglas/$id")->assertOk();
        $this->assertNull(FleetGeofenceRule::find($id));
        $this->assertNotNull(FleetGeofenceRule::withTrashed()->find($id));
    }
}
