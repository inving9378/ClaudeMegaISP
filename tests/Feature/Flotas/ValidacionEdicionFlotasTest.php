<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetDocument;
use App\Modules\Addons\Flotas\Models\FleetMaintenance;
use App\Modules\Addons\Flotas\Models\FleetProvider;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3617: la edición (PATCH) de vehículo, mantenimiento, documento y proveedor valida con las
 * reglas del alta (en parcial): dato inválido → 422 sin cambios; parcial válido → 200.
 */
class ValidacionEdicionFlotasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Flotas', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole('super-administrator');
        foreach (['fleet.manage', 'fleet.maintenance.manage', 'fleet.documents.manage', 'fleet.providers.manage', 'fleet.view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $user->givePermissionTo($p);
        }

        return $user;
    }

    private function editar(string $url, array $datos)
    {
        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($this->usuario())
            ->patchJson('/flotas/api/' . $url, $datos);
    }

    private function vehiculo(): FleetVehicle
    {
        return FleetVehicle::create(['brand' => 'MarcaPrueba', 'model' => 'ModeloPrueba', 'year' => 2020]);
    }

    public function test_vehiculo(): void
    {
        $v = $this->vehiculo();
        $this->editar("vehiculos/{$v->id}", ['year' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['year']);
        $this->editar("vehiculos/{$v->id}", ['vehicle_type' => 'submarino'])->assertStatus(422);
        $this->assertSame(2020, $v->fresh()->year);

        $this->editar("vehiculos/{$v->id}", ['color' => 'Azul'])->assertOk();
        $this->assertSame('Azul', $v->fresh()->color);

        // Objeto completo como lo manda FleetTabInfo (con relaciones y metadatos).
        $completo = $v->fresh()->toArray() + ['current_assignment' => null, 'maintenances' => [], 'documents' => [], 'photos' => []];
        $completo['notes'] = 'Nota';
        $this->editar("vehiculos/{$v->id}", $completo)->assertOk();
        $this->assertSame('Nota', $v->fresh()->notes);
    }

    public function test_mantenimiento(): void
    {
        $v = $this->vehiculo();
        $m = FleetMaintenance::create(['vehicle_id' => $v->id, 'type' => 'preventive', 'service_date' => '2026-01-10']);

        $this->editar("mantenimientos/{$m->id}", ['service_date' => 'no-fecha'])->assertStatus(422)->assertJsonValidationErrors(['service_date']);
        $this->editar("mantenimientos/{$m->id}", ['type' => 'inexistente'])->assertStatus(422);
        $this->assertSame('preventive', $m->fresh()->type);

        $this->editar("mantenimientos/{$m->id}", ['mechanic_name' => 'Pedro Prueba', 'vehicle_id' => 999999])->assertOk();
        $this->assertSame('Pedro Prueba', $m->fresh()->mechanic_name);
        $this->assertSame($v->id, $m->fresh()->vehicle_id);
    }

    public function test_documento(): void
    {
        $v = $this->vehiculo();
        $d = FleetDocument::create(['vehicle_id' => $v->id, 'document_type' => 'insurance_policy']);

        $this->editar("documentos/{$d->id}", ['expiration_date' => 'ayer'])->assertStatus(422)->assertJsonValidationErrors(['expiration_date']);
        $this->editar("documentos/{$d->id}", ['document_type' => 'otro_tipo'])->assertStatus(422);
        $this->assertSame('insurance_policy', $d->fresh()->document_type);

        $this->editar("documentos/{$d->id}", ['folio_number' => 'F-1', 'alert_channels' => ['email'], 'vehicle_id' => 999999])->assertOk();
        $this->assertSame('F-1', $d->fresh()->folio_number);
        $this->assertSame($v->id, $d->fresh()->vehicle_id);
    }

    public function test_proveedor(): void
    {
        $p = FleetProvider::create(['name' => 'Taller Prueba']);

        $this->editar("proveedores/{$p->id}", ['email' => 'no-es-correo'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->editar("proveedores/{$p->id}", ['type' => 'volador'])->assertStatus(422);
        $this->assertNull($p->fresh()->email);

        $this->editar("proveedores/{$p->id}", ['phone' => '5550000000'])->assertOk();
        $this->assertSame('5550000000', $p->fresh()->phone);
    }
}
