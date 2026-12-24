<?php

namespace Tests\Feature\Red;

use App\Models\ClientInternetService;
use App\Models\User;
use App\Modules\Addons\Talento\Support\Velocidad\LectorTraficoCliente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 16-dic-2026 (pedido de Irving): la velocidad del cliente en el detalle de la ONU (OLT) y en su caja (Mapa de Red):
 * la del plan sin preguntarle al router, y «Medir ahora» leyendo su MikroTik (simulado). Datos sintéticos; correr SOLO
 * por nombre de archivo contra la base de pruebas.
 */
class VelocidadClienteRedTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $clienteId;
    private int $onuId;
    private int $conPermiso;
    private ?bool $enLinea = true;
    /** bits por segundo que devuelve el router simulado, por sentido. */
    private array $muestras = ['bajada' => [20_000_000, 60_000_000], 'subida' => [5_000_000, 15_000_000]];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['olt_view', 'mapa_red_view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Cliente con su servicio de 100/50 Mbps en un router, y su ONU.
        $this->clienteId = 990000 + random_int(1, 9999);
        $plan = DB::table('internets')->insertGetId([
            'title' => 'Plan sintético', 'service_name' => 'Plan sintético', 'download_speed' => 100000, 'upload_speed' => 50000,
            'aggregation' => 1, 'burst' => 0, 'guaranteed_speed_limit' => 0, 'priority' => 'Normal', 'price' => 1, 'tax' => 0,
            'tax_include' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $router = DB::table('routers')->insertGetId(['title' => 'Router sintético', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_internet_services')->insert([
            'client_id' => $this->clienteId, 'internet_id' => $plan, 'router_id' => $router, 'pay_period' => 'mensual',
            'estado' => 'Activo', 'client_name' => 'sint_pppoe_' . Str::random(5), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT sintética ' . Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        $this->onuId = DB::table('olt_onus')->insertGetId([
            'sn' => 'SINT' . Str::upper(Str::random(8)), 'olt_id' => $olt, 'client_id' => $this->clienteId,
            'unique_external_id' => 'sint-' . Str::random(10), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->conPermiso = $this->usuario(['olt_view', 'mapa_red_view']);

        $prueba = $this;
        $this->app->instance(LectorTraficoCliente::class, new class($prueba) implements LectorTraficoCliente {
            public function __construct(private $prueba) {}
            public function enLinea(ClientInternetService $servicio): ?bool { return $this->prueba->enLineaSimulado(); }
            public function muestras(ClientInternetService $servicio, string $fase, int $segundos): array { return $this->prueba->muestrasSimuladas($fase); }
        });
    }

    public function enLineaSimulado(): ?bool { return $this->enLinea; }
    public function muestrasSimuladas(string $fase): array { return $this->muestras[$fase]; }

    private function usuario(array $permisos = []): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permisos && User::find($id)->givePermissionTo($permisos);

        return $id;
    }

    private function como(int $userId): static
    {
        $this->actingAs(User::find($userId));

        return $this;
    }

    public function test_la_onu_muestra_el_plan_y_mide_lo_que_pasa_por_la_linea(): void
    {
        $this->como($this->conPermiso)->getJson("/olts/onus/velocidad/{$this->onuId}")
            ->assertOk()
            ->assertJson(['success' => true, 'tiene_linea' => true, 'estado' => 'Activo',
                'plan' => ['nombre' => 'Plan sintético', 'bajada_mbps' => 100, 'subida_mbps' => 50]]);

        $r = $this->como($this->conPermiso)->postJson("/olts/onus/velocidad/{$this->onuId}/medir")->assertOk();
        $r->assertJson(['success' => true, 'en_linea' => true,
            'bajada' => ['mbps' => 40, 'pico_mbps' => 60, 'porcentaje' => 60],
            'subida' => ['mbps' => 10, 'pico_mbps' => 15, 'porcentaje' => 30]]);
        $this->assertArrayNotHasKey('status_code', $r->json());
    }

    public function test_sin_sesion_pppoe_lo_dice_y_sin_router_responde_503(): void
    {
        $this->enLinea = false;
        $this->como($this->conPermiso)->postJson("/olts/onus/velocidad/{$this->onuId}/medir")
            ->assertOk()->assertJson(['success' => true, 'en_linea' => false])
            ->assertJsonPath('message', 'El módem del cliente no está conectado a internet (sin sesión PPPoE).');

        $this->enLinea = null;
        $this->como($this->conPermiso)->postJson("/olts/onus/velocidad/{$this->onuId}/medir")
            ->assertStatus(503)->assertJson(['success' => false]);
    }

    public function test_el_mapa_de_red_usa_el_numero_de_cliente(): void
    {
        $this->como($this->conPermiso)->getJson("/mapa-red/api/clientes/{$this->clienteId}/velocidad")
            ->assertOk()->assertJsonPath('plan.bajada_mbps', 100);
        $this->como($this->conPermiso)->postJson("/mapa-red/api/clientes/{$this->clienteId}/velocidad/medir")
            ->assertOk()->assertJsonPath('bajada.pico_mbps', 60);

        // Sin servicio con router no hay qué medir.
        $this->como($this->conPermiso)->getJson('/mapa-red/api/clientes/1/velocidad')->assertOk()->assertJson(['tiene_linea' => false]);
        $this->como($this->conPermiso)->postJson('/mapa-red/api/clientes/1/velocidad/medir')->assertStatus(422);
    }

    public function test_sin_permiso_no_entra_y_la_onu_sin_cliente_da_404(): void
    {
        $sinPermiso = $this->usuario();
        $this->como($sinPermiso)->getJson("/olts/onus/velocidad/{$this->onuId}")->assertForbidden();
        $this->como($sinPermiso)->postJson("/mapa-red/api/clientes/{$this->clienteId}/velocidad/medir")->assertForbidden();

        DB::table('olt_onus')->where('id', $this->onuId)->update(['client_id' => null]);
        $this->como($this->conPermiso)->getJson("/olts/onus/velocidad/{$this->onuId}")->assertNotFound();
    }
}
