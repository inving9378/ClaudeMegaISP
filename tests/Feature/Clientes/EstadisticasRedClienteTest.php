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
 * Item #3721: ping, estadísticas de consumo y monitoreo de dedicados de la ficha del cliente.
 * Solo tablas locales (sin MikroTik ni SmartOLT); clientes y lecturas inventados, se revierten.
 * Ejecutar: php artisan test tests/Feature/Clientes/EstadisticasRedClienteTest.php
 */
class EstadisticasRedClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::create(['name' => 'Prueba 3721', 'login_user' => 'prueba_3721_' . uniqid()])->fresh();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->admin->fresh());
    }

    private function cliente(?string $tipo = null): int
    {
        $u = $this->admin->id;
        $id = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => 'Cliente Inventado 3721', 'estado' => 'Activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($tipo !== null) {
            DB::table('client_additional_information')->insert([
                'client_id' => $id, 'tipo_cliente' => $tipo, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    public function test_consumo_de_cliente_sin_datos_responde_vacio_con_200(): void
    {
        $id = $this->cliente();

        foreach (['get-consumption-summary', 'get-daily-usage', 'get-fup-stats', 'get-history', 'get-active-connections'] as $ruta) {
            $this->getJson("/cliente/statistics/{$ruta}/{$id}")
                ->assertOk()
                ->assertJsonPath('success', true);
        }

        $this->getJson("/cliente/statistics/get-daily-usage/{$id}")->assertJsonPath('labels', []);
        $this->getJson("/cliente/statistics/get-consumption-summary/{$id}")->assertJsonPath('data.sessions', 0);
    }

    public function test_cliente_inexistente_da_404_en_consumo(): void
    {
        $this->getJson('/cliente/statistics/get-daily-usage/999999999')->assertStatus(404);
    }

    public function test_ping_de_cliente_no_dedicado_responde_is_dedicated_false(): void
    {
        $id = $this->cliente();

        foreach (['get-ping-status', 'get-ping-history', 'get-ping-daily', 'get-ping-monthly-report'] as $ruta) {
            $this->getJson("/cliente/statistics/{$ruta}/{$id}")
                ->assertOk()
                ->assertExactJson(['is_dedicated' => false]);
        }
    }

    public function test_dedicado_sin_lecturas_responde_vacio(): void
    {
        $id = $this->cliente('dedicado');

        $this->getJson("/cliente/statistics/get-ping-status/{$id}")
            ->assertOk()->assertJsonPath('is_dedicated', true)
            ->assertJsonPath('latest', null)->assertJsonPath('today', null);
        $this->getJson("/cliente/statistics/get-ping-history/{$id}")
            ->assertOk()->assertJsonPath('total', 0)->assertJsonPath('data', []);
        $this->getJson("/cliente/statistics/get-ping-daily/{$id}")
            ->assertOk()->assertJsonPath('data', []);
    }

    public function test_tres_pings_cuadran_en_estado_historial_y_resumen_diario(): void
    {
        $id = $this->cliente('dedicado');
        $ahora = now();
        foreach ([[10.0, 'up'], [20.0, 'up'], [0.0, 'down']] as $i => [$ms, $estado]) {
            DB::table('ping_statistics')->insert([
                'client_id' => $id, 'ip_address' => '192.0.2.10', 'avg_ms' => $ms, 'min_ms' => $ms,
                'max_ms' => $ms, 'jitter_ms' => 0, 'packet_loss' => $estado === 'down' ? 100 : 0,
                'status' => $estado, 'recorded_at' => $ahora->copy()->subMinutes(30 - $i * 10),
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
        DB::table('daily_ping_statistics')->insert([
            'client_id' => $id, 'date' => $ahora->toDateString(), 'avg_ms' => 10, 'min_ms' => 0,
            'max_ms' => 20, 'uptime_percent' => 66.667, 'total_checks' => 3, 'down_checks' => 1,
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        $this->getJson("/cliente/statistics/get-ping-status/{$id}")
            ->assertOk()
            ->assertJsonPath('latest.status', 'down')
            ->assertJsonPath('today.total_checks', 3)
            ->assertJsonPath('today.down_checks', 1);

        $this->getJson("/cliente/statistics/get-ping-history/{$id}")
            ->assertOk()->assertJsonPath('total', 3)->assertJsonCount(3, 'data');

        $diario = $this->getJson("/cliente/statistics/get-ping-daily/{$id}")->assertOk()->json('data');
        $this->assertCount(1, $diario);
        $this->assertSame(3, $diario[0]['total_checks']);
        $this->assertSame(1, $diario[0]['down_checks']);
    }

    public function test_reporte_mensual_dedicado_responde_sin_datos_confiables_y_valida_el_mes(): void
    {
        $id = $this->cliente('dedicado');

        $this->getJson("/cliente/statistics/get-ping-monthly-report/{$id}?mes=" . now()->format('Y-m'))
            ->assertOk()
            ->assertJsonPath('is_dedicated', true)
            ->assertJsonPath('confiable', false)
            ->assertJsonPath('mes', now()->format('Y-m'));

        $this->getJson("/cliente/statistics/get-ping-monthly-report/{$id}?mes=no-es-mes")->assertStatus(422);
    }

    public function test_dedicado_resumen_de_cliente_sin_dedicado_es_vacio_no_500(): void
    {
        $id = $this->cliente();

        $this->getJson("/cliente/statistics/dedicado/{$id}")
            ->assertOk()
            ->assertJsonPath('is_dedicated', false)
            ->assertJsonPath('servicios', []);
    }

    public function test_dedicado_sin_servicios_responde_lista_vacia(): void
    {
        $id = $this->cliente('dedicado');

        $this->getJson("/cliente/statistics/dedicado/{$id}")
            ->assertOk()
            ->assertJsonPath('is_dedicated', true)
            ->assertJsonPath('servicios', []);
    }

    public function test_historico_con_periodo_invalido_da_422(): void
    {
        $this->getJson('/cliente/statistics/dedicado/servicio/999999999/historico?periodo=xx')->assertStatus(422);
    }
}
