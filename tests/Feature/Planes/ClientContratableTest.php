<?php

namespace Tests\Feature\Planes;

use App\Models\Contratable\ClientContratableSubscription;
use App\Models\Contratable\ContratablePackage;
use App\Models\Contratable\ContratableService;
use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #3685: pestaña «Servicios contratados» de la ficha del cliente (ClientContratableController).
 * data, activar, suspender, reactivar, prueba gratuita y precio por rango. No factura.
 * Solo datos inventados, dentro de una transacción que se deshace.
 */
class ClientContratableTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $cliente;
    private int $otro;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['contratable_services', 'contratable_packages', 'client_contratable_subscriptions', 'fleet_vehicles'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("megaisp_test no tiene la tabla $t (esquema atrasado).");
            }
        }
        $autor = $this->admin()->id;
        $this->cliente = DB::table('clients')->insertGetId(['created_by' => $autor, 'updated_by' => $autor]);
        $this->otro    = DB::table('clients')->insertGetId(['created_by' => $autor, 'updated_by' => $autor]);
        // Catálogo limpio dentro de la transacción: la prueba controla qué servicios hay.
        ContratableService::query()->update(['activo' => false]);
    }

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Contratable', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'contratable_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole('super-administrator');

        return $u;
    }

    private function servicio(string $metrica = 'vehiculos', int $mesesPrueba = 0): ContratableService
    {
        $s = ContratableService::create([
            'module_key' => 'prueba_' . Str::random(6), 'nombre' => 'Servicio prueba ' . Str::random(4),
            'metrica' => $metrica, 'activo' => true, 'meses_prueba' => $mesesPrueba, 'aplica_iva' => true, 'iva_porcentaje' => 16,
        ]);
        ContratablePackage::create(['contratable_service_id' => $s->id, 'nombre' => 'Chico', 'rango_min' => 1, 'rango_max' => 3, 'precio' => 100, 'orden' => 1]);
        ContratablePackage::create(['contratable_service_id' => $s->id, 'nombre' => 'Grande', 'rango_min' => 4, 'rango_max' => null, 'precio' => 250, 'orden' => 2]);

        return $s;
    }

    private function vehiculos(int $clientId, int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            FleetVehicle::create([
                'client_id' => $clientId, 'plates' => 'T' . Str::upper(Str::random(6)), 'brand' => 'Marca', 'model' => 'M',
                'year' => 2020, 'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1, 'status' => 'active',
            ]);
        }
    }

    private function fila(array $json, int $serviceId): array
    {
        return collect($json['rows'])->firstWhere('service_id', $serviceId);
    }

    public function test_data_lista_solo_servicios_activos_con_estado_inactivo_por_defecto(): void
    {
        $s = $this->servicio();
        $oculto = $this->servicio();
        $oculto->update(['activo' => false]);

        $json = $this->actingAs($this->admin())->getJson('/cliente/contratables/' . $this->cliente . '/data')
            ->assertOk()->json();

        $this->assertSame($this->cliente, $json['client_id']);
        $this->assertCount(1, $json['rows']);
        $fila = $this->fila($json, $s->id);
        $this->assertSame('inactivo', $fila['estado']);
        $this->assertSame(0, $fila['conteo']);
        $this->assertNull($fila['paquete']);
        $this->assertFalse($fila['en_prueba']);
    }

    public function test_precio_por_rango_segun_vehiculos_del_cliente_y_aislado_por_cliente(): void
    {
        $s = $this->servicio();
        $this->vehiculos($this->cliente, 2);
        $this->vehiculos($this->otro, 5);
        $u = $this->admin();

        $f = $this->fila($this->actingAs($u)->getJson('/cliente/contratables/' . $this->cliente . '/data')->json(), $s->id);
        $this->assertSame(2, $f['conteo']);
        $this->assertSame('Chico', $f['paquete']);
        $this->assertEquals(100.0, $f['precio']);

        $f = $this->fila($this->actingAs($u)->getJson('/cliente/contratables/' . $this->otro . '/data')->json(), $s->id);
        $this->assertSame(5, $f['conteo']);
        $this->assertSame('Grande', $f['paquete']);
        $this->assertEquals(250.0, $f['precio']);

        $this->vehiculos($this->cliente, 2); // 4 → cambia de rango
        $f = $this->fila($this->actingAs($u)->getJson('/cliente/contratables/' . $this->cliente . '/data')->json(), $s->id);
        $this->assertSame('Grande', $f['paquete']);
    }

    public function test_metrica_dispositivos_sin_dispositivos_da_conteo_cero(): void
    {
        $s = $this->servicio('dispositivos');

        $f = $this->fila($this->actingAs($this->admin())->getJson('/cliente/contratables/' . $this->cliente . '/data')->json(), $s->id);
        $this->assertSame(0, $f['conteo']);
        $this->assertNull($f['paquete']);
        $this->assertNull($f['precio']);
    }

    public function test_activar_suspender_y_reactivar(): void
    {
        $s = $this->servicio();
        $u = $this->admin();
        $base = '/cliente/contratables/' . $this->cliente;

        $this->actingAs($u)->postJson("$base/activar", ['service_id' => $s->id])->assertOk()->assertJson(['success' => true]);
        $sub = ClientContratableSubscription::where('client_id', $this->cliente)->where('contratable_service_id', $s->id)->firstOrFail();
        $this->assertSame('active', $sub->status);
        $this->assertSame('admin', $sub->activated_by);
        $this->assertNotNull($sub->activated_at);

        // Idempotente: activar de nuevo no duplica.
        $this->actingAs($u)->postJson("$base/activar", ['service_id' => $s->id])->assertOk();
        $this->assertSame(1, ClientContratableSubscription::where('client_id', $this->cliente)->count());

        $this->actingAs($u)->postJson("$base/suspender", ['service_id' => $s->id])->assertOk();
        $sub->refresh();
        $this->assertSame('suspended', $sub->status);
        $this->assertNotNull($sub->suspended_at);
        $f = $this->fila($this->actingAs($u)->getJson("$base/data")->json(), $s->id);
        $this->assertSame('suspended', $f['estado']);
        $this->assertFalse($f['en_prueba']);

        $this->actingAs($u)->postJson("$base/reactivar", ['service_id' => $s->id])->assertOk();
        $sub->refresh();
        $this->assertSame('active', $sub->status);
        $this->assertNull($sub->suspended_at);

        // No toca a otro cliente.
        $this->assertSame(0, ClientContratableSubscription::where('client_id', $this->otro)->count());
    }

    public function test_suspender_y_reactivar_sin_suscripcion_no_fallan_ni_crean_nada(): void
    {
        $s = $this->servicio();
        $u = $this->admin();
        $base = '/cliente/contratables/' . $this->cliente;

        $this->actingAs($u)->postJson("$base/suspender", ['service_id' => $s->id])->assertOk();
        $this->actingAs($u)->postJson("$base/reactivar", ['service_id' => $s->id])->assertOk();
        $this->assertSame(0, ClientContratableSubscription::where('client_id', $this->cliente)->count());
    }

    public function test_prueba_gratuita_se_ve_solo_con_meses_de_prueba_y_suscripcion_activa(): void
    {
        $conPrueba = $this->servicio('vehiculos', 2);
        $sinPrueba = $this->servicio('vehiculos', 0);
        $u = $this->admin();
        $base = '/cliente/contratables/' . $this->cliente;

        $this->actingAs($u)->postJson("$base/activar", ['service_id' => $conPrueba->id])->assertOk();
        $this->actingAs($u)->postJson("$base/activar", ['service_id' => $sinPrueba->id])->assertOk();

        $json = $this->actingAs($u)->getJson("$base/data")->json();
        $a = $this->fila($json, $conPrueba->id);
        $b = $this->fila($json, $sinPrueba->id);
        $this->assertTrue($a['en_prueba']);
        $this->assertSame(2, $a['meses_prueba']);
        $this->assertFalse($b['en_prueba']);

        $this->actingAs($u)->postJson("$base/suspender", ['service_id' => $conPrueba->id])->assertOk();
        $this->assertFalse($this->fila($this->actingAs($u)->getJson("$base/data")->json(), $conPrueba->id)['en_prueba']);
    }

    public function test_sin_sesion_no_se_puede_consultar_ni_activar(): void
    {
        $s = $this->servicio();

        $this->getJson('/cliente/contratables/' . $this->cliente . '/data')->assertStatus(401);
        $this->postJson('/cliente/contratables/' . $this->cliente . '/activar', ['service_id' => $s->id])->assertStatus(401);
        $this->assertSame(0, ClientContratableSubscription::where('client_id', $this->cliente)->count());
    }
}
