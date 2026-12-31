<?php

namespace Tests\Feature\Clientes;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3724: «Datos de red» de un servicio de internet dedicado (ServicioDatosRedController).
 * Todo inventado y creado aquí (TEST-NET-1/2/3); la lectura va por el driver simulado, ningún router real.
 * Ejecutar: php artisan test tests/Feature/Clientes/DatosRedServicioTest.php
 */
class DatosRedServicioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $servicio;

    private int $router;

    protected function setUp(): void
    {
        parent::setUp();
        config(['metricas.driver' => 'simulado', 'metricas.probar.muestra_segundos' => 0.01, 'red.solo_lectura' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::create(['name' => 'Prueba 3724', 'login_user' => 'prueba_3724_' . uniqid()])->fresh();
        $admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($admin->fresh());

        $this->router = DB::table('routers')->insertGetId(['title' => 'Router prueba 3724', 'ip_host' => '192.0.2.1']);
        DB::table('mikrotiks')->insert(['router_id' => $this->router, 'login_api' => 'api', 'password_api' => 'x', 'port_api' => 8728]);
        $u = $admin->id;
        $cliente = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_main_information')->insert(['client_id' => $cliente, 'name' => 'Cliente Inventado 3724', 'estado' => 'Activo', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_additional_information')->insert(['client_id' => $cliente, 'tipo_cliente' => 'dedicado', 'is_dedicated' => true]);
        $this->servicio = DB::table('client_internet_services')->insertGetId([
            'client_id' => $cliente, 'estado' => 'Activo', 'router_id' => $this->router, 'pay_period' => 'Mensual',
        ]);
    }

    private function url(string $sufijo = ''): string
    {
        return "/cliente/servicio-internet/{$this->servicio}/datos-red{$sufijo}";
    }

    public function test_show_devuelve_lo_propuesto_del_servicio(): void
    {
        $r = $this->getJson($this->url())->assertOk();

        $r->assertJsonPath('servicio.id', $this->servicio)
            ->assertJsonPath('servicio.dedicado', true)
            ->assertJsonPath('propuesto', true)
            ->assertJsonPath('datos.router_id', $this->router)
            ->assertJsonPath('puede_editar', true);
    }

    public function test_show_de_servicio_inexistente_da_404(): void
    {
        $this->getJson('/cliente/servicio-internet/999999999/datos-red')->assertStatus(404);
    }

    public function test_guardar_con_ip_invalida_da_422_y_no_persiste(): void
    {
        $this->postJson($this->url(), [
            'router_id' => $this->router, 'bloque_cidr' => '203.0.113.8/29', 'ip_router' => 'no-es-una-ip',
        ])->assertStatus(422)->assertJsonValidationErrors(['ip_router']);

        $this->assertDatabaseMissing('servicio_monitoreo', ['servicio_id' => $this->servicio]);
    }

    public function test_guardar_con_ip_valida_persiste(): void
    {
        $this->postJson($this->url(), [
            'router_id' => $this->router, 'bloque_cidr' => '203.0.113.8/29', 'ip_router' => '203.0.113.9',
            'ips' => [['ip' => '203.0.113.10', 'etiqueta' => 'Equipo prueba', 'monitorear' => true]],
        ])->assertOk()
            ->assertJsonPath('propuesto', false)
            ->assertJsonPath('datos.ip_router', '203.0.113.9')
            ->assertJsonPath('datos.ips.0.ip', '203.0.113.10');

        $this->assertDatabaseHas('servicio_monitoreo', [
            'servicio_id' => $this->servicio, 'router_id' => $this->router, 'ip_router' => '203.0.113.9', 'automatica' => 0,
        ]);
    }

    public function test_guardar_rechaza_ip_fuera_del_bloque(): void
    {
        $this->postJson($this->url(), [
            'router_id' => $this->router, 'bloque_cidr' => '203.0.113.8/29',
            'ips' => [['ip' => '198.51.100.5', 'monitorear' => true]],
        ])->assertStatus(422)->assertJsonValidationErrors(['ips.0.ip']);
    }

    public function test_probar_usa_el_driver_simulado_y_no_toca_la_red_real(): void
    {
        $this->postJson($this->url(), ['router_id' => $this->router, 'bloque_cidr' => '203.0.113.8/29', 'ips' => [['ip' => '203.0.113.10', 'monitorear' => true]]])->assertOk();

        $this->postJson($this->url('/probar'))->assertOk()
            ->assertJsonPath('simulado', true)
            ->assertJsonPath('router.host_real', 'simulado');
    }

    public function test_probar_se_limita_a_10_por_minuto_y_la_11_da_429(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->postJson($this->url('/probar'))->assertOk();
        }
        $this->postJson($this->url('/probar'))->assertStatus(429);
    }

    public function test_confirmar_identidad_sin_prueba_previa_da_422(): void
    {
        $this->postJson($this->url('/identidad'))->assertStatus(422);
    }

    public function test_sin_permiso_no_puede_guardar_ni_probar(): void
    {
        $u = User::create(['name' => 'Sin permiso 3724', 'login_user' => 'sinperm_3724_' . uniqid()])->fresh();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($u);

        foreach (['', '/probar', '/identidad'] as $sufijo) {
            $this->assertContains($this->postJson($this->url($sufijo))->getStatusCode(), [403]);
        }
    }
}
