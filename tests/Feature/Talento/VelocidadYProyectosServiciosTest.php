<?php

namespace Tests\Feature\Talento;

use App\Models\ClientInternetService;
use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Services\ProjectActivityService;
use App\Modules\Addons\Talento\Services\VelocidadClienteService;
use App\Modules\Addons\Talento\Support\Velocidad\LectorTraficoCliente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Pruebas directas (sin HTTP) de VelocidadClienteService y ProjectActivityService, solo lectura de lo existente:
 * aviso por velocidad bajo el plan, sin datos, y reporte de producción de una actividad de proyecto.
 * Datos inventados por la propia prueba; no toca los puntos de pago.
 */
class VelocidadYProyectosServiciosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ?bool $enLinea = true;
    private array $muestras = [];
    private int $clienteId;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->where('key', VelocidadClienteService::CLAVE_UMBRAL)->delete();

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
        $this->userId = $this->usuario();

        $prueba = $this;
        $this->app->instance(LectorTraficoCliente::class, new class($prueba) implements LectorTraficoCliente {
            public function __construct(private $prueba) {}
            public function enLinea(ClientInternetService $servicio): ?bool { return $this->prueba->enLineaSimulado(); }
            public function muestras(ClientInternetService $servicio, string $fase, int $segundos): array { return $this->prueba->muestrasSimuladas(); }
        });
    }

    public function enLineaSimulado(): ?bool { return $this->enLinea; }
    public function muestrasSimuladas(): array { return $this->muestras; }

    private function usuario(): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function colaborador(): int
    {
        return DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $this->usuario(), 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orden(): Task
    {
        $info = DB::table('client_main_information')->insertGetId([
            'client_id' => $this->clienteId, 'name' => 'Cliente sintético', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'points' => 5,
            'start_date' => now()->toDateString(), 'client_main_information_id' => $info, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Task::find($id);
    }

    private function avisos(int $ordenId)
    {
        return DB::table('talento_evidencia_alertas')->where('orden_id', $ordenId)->where('regla', 'velocidad');
    }

    // ── VelocidadClienteService ─────────────────────────────────────────────────

    public function test_umbral_usa_el_defecto_y_acota_el_valor_guardado(): void
    {
        $s = app(VelocidadClienteService::class);
        $this->assertSame(70, $s->umbral());
        DB::table('settings')->insert(['key' => VelocidadClienteService::CLAVE_UMBRAL, 'value' => '500', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(100, $s->umbral());
    }

    public function test_velocidad_por_debajo_del_plan_abre_aviso_y_una_buena_lo_corrige(): void
    {
        $s = app(VelocidadClienteService::class);
        $orden = $this->orden();

        $this->muestras = [20_000_000, 31_000_000];
        $r = $s->medir($orden, 'bajada', $this->userId);
        $this->assertTrue($r['success']);
        $this->assertSame(31, $r['porcentaje']);
        $aviso = $this->avisos($orden->id)->first();
        $this->assertSame('abierta', $aviso->estado);
        $this->assertStringContainsString('Bajada 31 Mbps de 100 (31 %)', $aviso->mensaje);

        $this->muestras = [95_000_000];
        $s->medir($orden, 'bajada', $this->userId);
        $this->assertSame('corregida', $this->avisos($orden->id)->value('estado'));
    }

    public function test_sin_datos_resumen_es_null_y_las_fases_invalidas_no_miden(): void
    {
        $s = app(VelocidadClienteService::class);
        $orden = $this->orden();

        $this->assertNull($s->resumen('task', $orden->id));
        $r = $s->medir($orden, 'lateral', $this->userId);
        $this->assertFalse($r['success']);
        $this->assertSame(422, $r['status_code']);
        $this->assertNull($s->resumen('task', $orden->id));
    }

    public function test_sin_conexion_o_sin_lecturas_no_abre_aviso(): void
    {
        $s = app(VelocidadClienteService::class);
        $orden = $this->orden();

        $this->enLinea = null;
        $this->assertSame(503, $s->medir($orden, 'bajada', $this->userId)['status_code']);

        $this->enLinea = false;
        $this->assertSame(422, $s->medir($orden, 'bajada', $this->userId)['status_code']);
        $r = $s->resumen('task', $orden->id);
        $this->assertFalse($r['bajada']['en_linea']);
        $this->assertNull($r['bajada']['porcentaje']);

        $this->enLinea = true;
        $this->muestras = [];
        $this->assertSame(503, $s->medir($orden, 'bajada', $this->userId)['status_code']);
        $this->assertSame(0, $this->avisos($orden->id)->count());
    }

    public function test_orden_de_cliente_sin_servicio_con_router_no_mide(): void
    {
        $info = DB::table('client_main_information')->insertGetId([
            'client_id' => $this->clienteId + 50000, 'name' => 'Cliente sin servicio', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sin servicio', 'status' => 'InProgress', 'tipo' => 'campo', 'points' => 5,
            'start_date' => now()->toDateString(), 'client_main_information_id' => $info, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $r = app(VelocidadClienteService::class)->medir(Task::find($id), 'bajada', $this->userId);
        $this->assertFalse($r['success']);
        $this->assertSame(422, $r['status_code']);
    }

    // ── ProjectActivityService ──────────────────────────────────────────────────

    private function actividad(float $planeado, float $puntosPorUnidad = 2): int
    {
        $tipo = DB::table('talento_activity_types')->insertGetId([
            'name' => 'Actividad sintética ' . Str::random(5), 'unit' => 'metro', 'points_per_unit' => $puntosPorUnidad,
            'active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $proyecto = DB::table('talento_projects')->insertGetId([
            'name' => 'Proyecto sintético ' . Str::random(5), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('talento_project_activities')->insertGetId([
            'project_id' => $proyecto, 'activity_type_id' => $tipo, 'planned_quantity' => $planeado, 'created_at' => now(),
        ]);
    }

    public function test_reporte_se_reparte_entre_participantes_y_da_puntos(): void
    {
        $this->actingAs(User::find($this->userId));
        $act = $this->actividad(100);
        [$a, $b] = [$this->colaborador(), $this->colaborador()];
        $svc = app(ProjectActivityService::class);

        $reporte = $svc->submitReport($act, 40, now()->toDateString(), [$a, $b]);
        $this->assertSame('approved', $reporte->status);
        $this->assertEquals(40, $reporte->approved_quantity);
        $this->assertCount(2, $reporte->participants);
        $this->assertEquals(20, $reporte->participants->first()->quantity_share);
        $this->assertEquals(40, $reporte->participants->first()->points_earned);
        $this->assertSame(40.0, $svc->pointsForColaborador($a));
        $this->assertSame(40.0, $svc->pointsForColaboradorInPeriod($b, now()->subDay()->toDateString(), now()->addDay()->toDateString()));
        $this->assertSame(0.0, $svc->pointsForColaboradorInPeriod($b, now()->subDays(10)->toDateString(), now()->subDays(5)->toDateString()));
    }

    public function test_el_excedente_se_recorta_y_sin_capacidad_se_rechaza(): void
    {
        $this->actingAs(User::find($this->userId));
        $act = $this->actividad(10);
        $col = $this->colaborador();
        $svc = app(ProjectActivityService::class);

        $r = $svc->submitReport($act, 15, now()->toDateString(), [$col]);
        $this->assertSame('capped', $r->status);
        $this->assertEquals(10, $r->approved_quantity);
        $this->assertStringContainsString('recortado', $r->notes);

        $this->expectException(\RuntimeException::class);
        $svc->submitReport($act, 1, now()->toDateString(), [$col]);
    }

    public function test_sin_participantes_falla_y_pendiente_se_aprueba_despues(): void
    {
        $this->actingAs(User::find($this->userId));
        $act = $this->actividad(10);
        $col = $this->colaborador();
        $svc = app(ProjectActivityService::class);

        try {
            $svc->submitReport($act, 1, now()->toDateString(), []);
            $this->fail('Debía exigir participantes.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('al menos un participante', $e->getMessage());
        }

        $r = $svc->submitReport($act, 4, now()->toDateString(), [$col], null, false);
        $this->assertSame('pending', $r->status);
        $this->assertSame(0.0, $svc->pointsForColaborador($col));

        $aprobado = $svc->approve($r->id);
        $this->assertSame('approved', $aprobado->status);
        $this->assertSame(8.0, $svc->pointsForColaborador($col));

        $this->expectException(\RuntimeException::class);
        $svc->approve($r->id);
    }
}
