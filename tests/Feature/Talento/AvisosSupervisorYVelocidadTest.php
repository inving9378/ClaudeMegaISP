<?php

namespace Tests\Feature\Talento;

use App\Models\ClientInternetService;
use App\Models\User;
use App\Modules\Addons\Talento\Services\EvidenciaRevisionService;
use App\Modules\Addons\Talento\Support\Velocidad\LectorTraficoCliente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 30-nov-2026 (David e Irving): el supervisor ve los avisos de la evidencia en su revisión, y la velocidad del
 * cliente se mide en su MikroTik (simulado aquí). Datos sintéticos; correr SOLO por nombre (megaisp_test).
 */
class AvisosSupervisorYVelocidadTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $supervisorId;
    private int $tecnicoId;
    private int $tipoOrden;
    private int $clienteId;

    /** Lo que «lee» el MikroTik simulado. */
    private ?bool $enLinea = true;
    private array $muestras = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        foreach (['talento.work_orders.validate', 'talento.work_orders.manage'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['unificacion.interruptores.validacion_separada' => true]);
        DB::table('settings')->where('key', 'talento_velocidad_umbral_pct')->delete();

        $this->tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'points' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->supervisorId = $this->usuario(['talento.work_orders.validate']);
        $colSup = $this->colaborador($this->supervisorId);
        $this->tecnicoId = $this->usuario();
        $this->colaborador($this->tecnicoId, $colSup);

        // Cliente con su servicio de internet de 100/50 Mbps en un router.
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

        $prueba = $this;
        $this->app->instance(LectorTraficoCliente::class, new class($prueba) implements LectorTraficoCliente {
            public function __construct(private $prueba) {}
            public function enLinea(ClientInternetService $servicio): ?bool { return $this->prueba->enLineaSimulado(); }
            public function muestras(ClientInternetService $servicio, string $fase, int $segundos): array { return $this->prueba->muestrasSimuladas(); }
        });
    }

    public function enLineaSimulado(): ?bool { return $this->enLinea; }
    public function muestrasSimuladas(): array { return $this->muestras; }

    private function usuario(array $permisos = []): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permisos && User::find($id)->givePermissionTo($permisos);

        return $id;
    }

    private function colaborador(int $userId, ?int $supervisorId = null): int
    {
        return DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'supervisor_id' => $supervisorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orden(string $status): int
    {
        $info = DB::table('client_main_information')->insertGetId([
            'client_id' => $this->clienteId, 'name' => 'Cliente sintético', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => $status, 'tipo' => 'campo', 'talento_type_id' => $this->tipoOrden, 'points' => 5,
            'start_date' => now()->toDateString(), 'finish_at' => $status === 'Done' ? now() : null,
            'client_main_information_id' => $info, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $this->tecnicoId]);

        return $id;
    }

    private function alerta(int $orden, string $regla, string $semaforo, string $estado = 'abierta'): void
    {
        DB::table('talento_evidencia_alertas')->insert([
            'origen' => 'task', 'orden_id' => $orden, 'regla' => $regla, 'semaforo' => $semaforo, 'mensaje' => 'Aviso sintético ' . $regla,
            'estado' => $estado, 'detectada_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function como(int $userId): static
    {
        Sanctum::actingAs(User::find($userId));

        return $this;
    }

    private function medir(int $orden, string $fase)
    {
        return $this->como($this->tecnicoId)->postJson("/talento/api/ots/{$orden}/velocidad", ['fase' => $fase]);
    }

    public function test_el_supervisor_ve_los_avisos_abiertos_rojo_primero_y_en_la_lista(): void
    {
        $orden = $this->orden('Done');
        $this->alerta($orden, 'ubicacion', 'amarillo');
        $this->alerta($orden, 'foto_calidad', 'rojo');
        $this->alerta($orden, 'origen_galeria', 'amarillo', 'descartada');

        $ot = $this->como($this->supervisorId)->getJson("/talento/api/revision/ordenes/{$orden}")->assertOk()->json('ot');
        $this->assertSame('rojo', $ot['avisos_evidencia']['semaforo']);
        $this->assertCount(2, $ot['avisos_evidencia']['abiertos']);
        $this->assertSame('Foto de mala calidad', $ot['avisos_evidencia']['abiertos'][0]['titulo']);
        $this->assertSame(1, $ot['avisos_evidencia']['resueltos']);

        $item = collect($this->getJson('/talento/api/revision/ordenes')->assertOk()->json('data'))->firstWhere('id', $orden);
        $this->assertSame(['n' => 2, 'semaforo' => 'rojo'], $item['avisos']);
    }

    public function test_la_revision_de_fotos_no_cierra_los_avisos_de_velocidad_ni_de_potencia(): void
    {
        $orden = $this->orden('Done');
        $this->alerta($orden, 'velocidad', 'amarillo');
        $this->alerta($orden, 'potencia_onu', 'amarillo');
        app(EvidenciaRevisionService::class)->revisar('task', $orden, 'cierre');

        $this->assertSame(2, DB::table('talento_evidencia_alertas')->where('orden_id', $orden)->where('origen', 'task')
            ->whereIn('regla', ['velocidad', 'potencia_onu'])->where('estado', 'abierta')->count());
    }

    public function test_mide_la_bajada_y_la_subida_contra_el_plan_y_el_supervisor_la_ve(): void
    {
        $orden = $this->orden('InProgress');
        $this->muestras = [12_000_000, 95_400_000, 98_100_000, 97_000_000];
        $this->medir($orden, 'bajada')->assertOk()->assertJson(['fase' => 'bajada', 'mbps' => 98.1, 'plan_mbps' => 100, 'porcentaje' => 98]);
        $this->muestras = [40_000_000, 47_600_000];
        $this->medir($orden, 'subida')->assertOk()->assertJson(['fase' => 'subida', 'mbps' => 47.6, 'plan_mbps' => 50, 'porcentaje' => 95]);
        $this->assertSame(0, DB::table('talento_evidencia_alertas')->where('orden_id', $orden)->where('regla', 'velocidad')->count());

        DB::table('tasks')->where('id', $orden)->update(['status' => 'Done', 'finish_at' => now()]);
        $ot = $this->como($this->supervisorId)->getJson("/talento/api/revision/ordenes/{$orden}")->assertOk()->json('ot');
        $this->assertEquals(98.1, $ot['velocidad']['bajada']['mbps']);
        $this->assertSame(95, $ot['velocidad']['subida']['porcentaje']);
    }

    public function test_por_debajo_del_umbral_avisa_al_supervisor_y_una_medicion_buena_lo_corrige(): void
    {
        $orden = $this->orden('InProgress');
        $this->muestras = [20_000_000, 31_000_000];
        $this->medir($orden, 'bajada')->assertOk()->assertJson(['porcentaje' => 31]);
        $aviso = DB::table('talento_evidencia_alertas')->where('orden_id', $orden)->where('regla', 'velocidad')->first();
        $this->assertSame('abierta', $aviso->estado);
        $this->assertStringContainsString('Bajada 31 Mbps de 100 (31 %)', $aviso->mensaje);

        $this->muestras = [92_000_000];
        $this->medir($orden, 'bajada')->assertOk();
        $this->assertSame('corregida', DB::table('talento_evidencia_alertas')->where('id', $aviso->id)->value('estado'));
    }

    public function test_sin_conexion_del_cliente_o_del_router_no_mide_y_dice_por_que(): void
    {
        $orden = $this->orden('InProgress');
        $this->enLinea = false;
        $this->medir($orden, 'bajada')->assertStatus(422)->assertJsonFragment(['message' => 'El módem del cliente no está conectado a internet. Revisa que tenga servicio y vuelve a medir.']);
        $this->enLinea = null;
        $this->medir($orden, 'bajada')->assertStatus(503);

        // Quien no tiene la orden no la mide.
        $otro = $this->usuario();
        $this->colaborador($otro);
        $this->como($otro)->postJson("/talento/api/ots/{$orden}/velocidad", ['fase' => 'bajada'])->assertNotFound();
    }
}
