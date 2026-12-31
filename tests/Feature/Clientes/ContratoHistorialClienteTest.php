<?php

namespace Tests\Feature\Clientes;

use App\Models\ClientHistorialCambio;
use App\Models\User;
use App\Support\PlazoContrato;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3704 — contrato de la ficha (show), autorrenovación e historial de cambios del cliente.
 * Datos inventados creados por la propia prueba; transacción revertida; sin tocar permisos ni rutas.
 */
class ContratoHistorialClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        PlazoContrato::olvidar();
        foreach (['client_view_client', 'client_edit_client'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $this->usuario = User::factory()->create();
        $this->usuario->givePermissionTo(['client_view_client', 'client_edit_client']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        PlazoContrato::olvidar();
        parent::tearDown();
    }

    private function cliente(bool $conPaquete, bool $auto = false): int
    {
        $u = (int) DB::table('users')->value('id');
        $id = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'fecha_pago' => '2026-11-11 00:00:00',
            'fecha_corte' => '2026-11-12 23:59:59', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(['client_id' => $id, 'name' => 'SINTÉTICO 3704', 'estado' => 'Activo',
            'type_of_billing_id' => 1, 'duration_contract_id' => (int) DB::table('duration_contracts')->where('duration', 6)->value('id'),
            'activation_date' => '2026-01-10', 'created_at' => now(), 'updated_at' => now()]);
        if ($conPaquete) {
            DB::table('client_bundle_services')->insert(['client_id' => $id, 'bundle_id' => DB::table('bundles')->insertGetId(['title' => 'PAQUETE SINTÉTICO 3704', 'created_at' => now(), 'updated_at' => now()]),
                'automatic_renewal' => $auto ? 1 : 0, 'estado' => 'Activo', 'price' => 349, 'contract_start_date' => '2026-01-10',
                'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_show_devuelve_las_llaves_que_lee_la_ficha(): void
    {
        $id = $this->cliente(true, true);
        $r = $this->actingAs($this->usuario)->getJson("/cliente/contrato/{$id}")->assertOk();
        $r->assertJsonStructure(['plazo', 'meses', 'inicio', 'fin', 'estado', 'plazo_numero', 'inicio_por_alta',
            'autorrenovacion', 'tiene_paquete', 'facturas_sin_pago', 'facturas_max_sin_pago', 'capa_encendida', 'reglas_desde']);
        $this->assertTrue($r->json('autorrenovacion'));
        $this->assertTrue($r->json('tiene_paquete'));
        $this->assertIsInt($r->json('meses'));
    }

    public function test_autorrenovacion_activa_desactiva_y_queda_en_historial(): void
    {
        $id = $this->cliente(true, false);

        $this->actingAs($this->usuario)->postJson("/cliente/contrato/{$id}/autorrenovacion", ['autorrenovacion' => true])
            ->assertOk()->assertJson(['autorrenovacion' => true]);
        $this->assertSame(1, (int) DB::table('client_bundle_services')->where('client_id', $id)->value('automatic_renewal'));

        $this->actingAs($this->usuario)->postJson("/cliente/contrato/{$id}/autorrenovacion", ['autorrenovacion' => false])
            ->assertOk()->assertJson(['autorrenovacion' => false]);
        $this->assertSame(0, (int) DB::table('client_bundle_services')->where('client_id', $id)->value('automatic_renewal'));

        $filas = ClientHistorialCambio::where('client_id', $id)->where('campo', 'autorrenovacion')->orderBy('id')->get();
        $this->assertCount(2, $filas);
        $this->assertSame(['No', 'Sí'], [$filas[0]->valor_anterior, $filas[0]->valor_nuevo]);
        $this->assertSame(['Sí', 'No'], [$filas[1]->valor_anterior, $filas[1]->valor_nuevo]);

        $h = $this->actingAs($this->usuario)->getJson("/cliente/historial-cambios/{$id}")->assertOk();
        $this->assertCount(2, $h->json('cambios'));
        $this->assertSame('autorrenovacion', $h->json('cambios.0.campo'));
    }

    public function test_autorrenovacion_sin_paquete_es_422(): void
    {
        $id = $this->cliente(false);
        $this->actingAs($this->usuario)->postJson("/cliente/contrato/{$id}/autorrenovacion", ['autorrenovacion' => true])
            ->assertStatus(422);
        $this->assertSame(0, ClientHistorialCambio::where('client_id', $id)->count());
    }

    public function test_historial_sin_cambios_devuelve_lista_vacia(): void
    {
        $id = $this->cliente(true);
        $this->actingAs($this->usuario)->getJson("/cliente/historial-cambios/{$id}")
            ->assertOk()->assertExactJson(['cambios' => []]);
    }

    public function test_id_inexistente_es_404_en_el_contrato(): void
    {
        $this->actingAs($this->usuario)->getJson('/cliente/contrato/999999999')->assertNotFound();
    }
}
