<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use App\Modules\Addons\Talento\Services\PotenciaOnuService;
use App\Modules\Addons\Talento\Support\OrdenReferencia;
use App\Services\OLTsService;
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
 * 30-nov-2026 (Irving): al cerrar una orden que pide la potencia, se lee la ONU del cliente en SmartOLT.
 * Fuera del límite no cierra y al técnico no se le dicen números; sin lectura cierra «sin verificar» para el
 * supervisor. SmartOLT va simulado. Datos sintéticos; correr SOLO por nombre (megaisp_test).
 */
class PotenciaOnuCierreTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $supervisorId;
    private int $tecnicoId;
    private int $tipoOrden;
    private int $tipoLectura;
    private int $clienteId;
    private int $onuId;
    private int $orden;
    private int $llamadas = 0;
    private int $oltId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        foreach (['talento.work_orders.validate', 'talento.work_orders.manage', 'talento.config.evidencias'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['unificacion.interruptores.validacion_separada' => true]);
        config(['services.smartolt.domain' => 'sintetico', 'services.smartolt.token' => 'sintetico']); // SmartOLT va simulado
        DB::table('settings')->whereIn('key', [PotenciaOnuService::CLAVE_ACTIVA, PotenciaOnuService::CLAVE_LIMITE])->delete();

        $this->tipoLectura = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Lectura sintética ' . Str::random(6), 'es_firma' => false, 'permite_varias' => false,
            'requiere_justificacion' => false, 'es_lectura_dbm' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tipoOrden = $this->tipo(true);

        $this->supervisorId = $this->usuario(['talento.work_orders.validate']);
        $colSupervisor = $this->colaborador($this->supervisorId);
        $this->tecnicoId = $this->usuario();
        $this->colaborador($this->tecnicoId, $colSupervisor);

        $this->oltId = DB::table('olts')->insertGetId(['name' => 'OLT sintética ' . Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        $this->clienteId = 990000 + random_int(1, 9999);
        $this->onuId = $this->onu($this->clienteId);
        $this->orden = $this->orden($this->tipoOrden, $this->clienteId);
    }

    private function tipo(bool $pidePotencia): int
    {
        $id = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'points' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($pidePotencia) {
            DB::table('talento_ot_type_evidence_requirements')->insert([
                'ot_type_id' => $id, 'evidence_type_id' => $this->tipoLectura, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function usuario(array $permisos = []): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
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

    private function onu(int $clienteId): int
    {
        return DB::table('olt_onus')->insertGetId([
            'sn' => 'SINT' . Str::upper(Str::random(8)), 'olt_id' => $this->oltId, 'client_id' => $clienteId,
            'unique_external_id' => 'sint-' . Str::random(10), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** En curso, del técnico, con la foto de la lectura ya subida (la lectura escrita, dentro de rango). */
    private function orden(int $tipo, ?int $clienteId): int
    {
        $infoId = $clienteId ? DB::table('client_main_information')->insertGetId([
            'client_id' => $clienteId, 'name' => 'Cliente sintético', 'created_at' => now(), 'updated_at' => now(),
        ]) : null;
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $tipo,
            'points' => 5, 'start_date' => now()->toDateString(), 'client_main_information_id' => $infoId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $this->tecnicoId]);
        DB::table('talento_work_order_media')->insert([
            'tarea_id' => $id, 'evidence_type_id' => $this->tipoLectura, 'type' => 'completion',
            'file_path' => 'sintetico/lectura.jpg', 'potencia_dbm' => -20.0, 'created_at' => now(),
        ]);

        return $id;
    }

    /** SmartOLT simulado: lo que contesta al pedir la potencia de la ONU. */
    private function smartolt(?array $respuesta): void
    {
        $this->mock(OLTsService::class, function ($m) use ($respuesta) {
            $m->shouldReceive('getSignalByExternalId')->andReturnUsing(function () use ($respuesta) {
                $this->llamadas++;

                return $respuesta ?? ['success' => false, 'message' => 'cURL error 28: Operation timed out'];
            });
        });
    }

    /** $dbm = bajada (lo que recibe la ONU, 1490 nm); $subida = lo que recibe la OLT (1310 nm). */
    private function lectura(string $dbm, string $subida = '-24.10'): array
    {
        return ['success' => true, 'status' => true, 'onu_signal' => 'Very good', 'onu_signal_1310' => $subida . ' dBm', 'onu_signal_1490' => $dbm . ' dBm'];
    }

    private function como(int $userId): static
    {
        Sanctum::actingAs(User::find($userId));

        return $this;
    }

    private function cerrar(?int $orden = null)
    {
        return $this->como($this->tecnicoId)->postJson('/talento/api/ots/' . ($orden ?? $this->orden) . '/completar');
    }

    private function intentos(?int $orden = null): array
    {
        return DB::table('talento_orden_potencia_onu')->where('origen', 'task')->where('orden_id', $orden ?? $this->orden)
            ->orderBy('id')->pluck('resultado')->all();
    }

    public function test_dentro_del_limite_cierra_y_solo_el_supervisor_ve_la_potencia(): void
    {
        $this->smartolt($this->lectura('-21.55'));

        $r = $this->cerrar()->assertOk();
        $this->assertStringNotContainsString('21.55', $r->getContent());
        $this->assertSame('Done', DB::table('tasks')->where('id', $this->orden)->value('status'));
        $this->assertSame(['ok'], $this->intentos());

        // El técnico, en su orden: nada de la potencia leída.
        $propia = $this->como($this->tecnicoId)->getJson("/talento/api/ots/{$this->orden}")->assertOk()->json('ot');
        $this->assertArrayNotHasKey('potencia_onu', $propia);

        // El supervisor, en su revisión: la lectura y el límite.
        $ot = $this->como($this->supervisorId)->getJson("/talento/api/revision/ordenes/{$this->orden}")->assertOk()->json('ot');
        $this->assertSame('ok', $ot['potencia_onu']['resultado']);
        $this->assertEquals(-21.55, $ot['potencia_onu']['dbm']);
        $this->assertEquals(-26.7, $ot['potencia_onu']['limite_dbm']);
        $lista = collect($this->como($this->supervisorId)->getJson('/talento/api/revision/ordenes')->assertOk()->json('data'))
            ->firstWhere('id', $this->orden);
        $this->assertSame('ok', $lista['potencia_onu']);

        // El administrador, en el detalle web de la orden.
        $web = app(OrdenTrabajoUnifiedService::class)->showForAdmin($this->orden, OrdenReferencia::ORIGEN_TAREA);
        $this->assertEquals(-21.55, $web['potencia_onu']['dbm']);
    }

    public function test_fuera_del_limite_no_cierra_y_al_tecnico_no_le_dice_numeros(): void
    {
        $this->smartolt($this->lectura('-26.80'));

        $r = $this->cerrar()->assertStatus(422)->assertJson(['code' => 'POTENCIA_ONU_FUERA']);
        $this->assertDoesNotMatchRegularExpression('/\d/', $r->json('message'));
        $this->assertStringNotContainsString('26', $r->getContent());
        $this->assertSame('InProgress', DB::table('tasks')->where('id', $this->orden)->value('status'));

        // Vuelve a ponchar: ya da -25.9 y cierra. Quedan los dos intentos para el supervisor.
        $this->smartolt($this->lectura('-25.90'));
        $this->cerrar()->assertOk();
        $this->assertSame(['fuera', 'ok'], $this->intentos());
        $resumen = app(PotenciaOnuService::class)->resumen('task', $this->orden);
        $this->assertSame(2, $resumen['intentos']);
        $this->assertSame(1, $resumen['intentos_fuera']);
    }

    public function test_sobrepotencia_tampoco_cierra(): void
    {
        $this->smartolt($this->lectura('-7.50'));
        $this->cerrar()->assertStatus(422)->assertJson(['code' => 'POTENCIA_ONU_FUERA']);
    }

    /** 2-dic-2026 (David): la subida también, con su propio límite (-28 por defecto). */
    public function test_la_subida_peor_que_su_limite_tampoco_cierra(): void
    {
        // Bajada buena, subida peor que -28: no cierra y al técnico no le dice números.
        $this->smartolt($this->lectura('-25.20', '-28.40'));
        $r = $this->cerrar()->assertStatus(422)->assertJson(['code' => 'POTENCIA_ONU_FUERA']);
        $this->assertDoesNotMatchRegularExpression('/\d/', $r->json('message'));
        $this->assertStringNotContainsString('28', $r->getContent());

        // Vuelve a ponchar: -25.2 / -27.6 (el ejemplo de la OLT) ya cierra.
        $this->smartolt($this->lectura('-25.20', '-27.60'));
        $this->cerrar()->assertOk();
        $this->assertSame(['fuera', 'ok'], $this->intentos());

        $primero = DB::table('talento_orden_potencia_onu')->where('origen', 'task')->where('orden_id', $this->orden)->orderBy('id')->first();
        $this->assertSame(['-28.40', '-28.00', 'La subida está fuera de lo permitido.'], [(string) $primero->dbm_subida, (string) $primero->limite_subida_dbm, $primero->motivo]);

        // El supervisor ve las dos lecturas y los dos límites.
        $ot = $this->como($this->supervisorId)->getJson("/talento/api/revision/ordenes/{$this->orden}")->assertOk()->json('ot');
        $this->assertEquals([-25.2, -27.6, -26.7, -28.0], [
            $ot['potencia_onu']['dbm'], $ot['potencia_onu']['dbm_subida'], $ot['potencia_onu']['limite_dbm'], $ot['potencia_onu']['limite_subida_dbm'],
        ]);
    }

    public function test_sin_la_subida_decide_la_bajada_y_la_toma_del_par_si_no_viene_sola(): void
    {
        // SmartOLT sin «onu_signal_1310»: la subida sale del segundo número del par.
        $this->smartolt(['success' => true, 'status' => true, 'onu_signal' => 'Warning', 'onu_signal_1490' => '-',
            'onu_signal_value' => '-25.20 dBm / -29.10 dBm']);
        $this->cerrar()->assertStatus(422);
        $this->assertEquals(-29.1, app(PotenciaOnuService::class)->resumen('task', $this->orden)['dbm_subida']);

        // Sin subida en ningún lado: decide solo la bajada.
        $this->smartolt(['success' => true, 'status' => true, 'onu_signal' => 'Very good', 'onu_signal_1310' => '-', 'onu_signal_1490' => '-25.20 dBm']);
        $this->cerrar()->assertOk();
        $this->assertNull(app(PotenciaOnuService::class)->resumen('task', $this->orden)['dbm_subida']);
    }

    public function test_si_smartolt_no_contesta_cierra_sin_verificar_y_no_se_valida_sola(): void
    {
        config(['unificacion.interruptores.validacion_separada' => false]); // así antes se validaba al terminarla
        $this->smartolt(null);

        $this->cerrar()->assertOk();
        $tarea = DB::table('tasks')->where('id', $this->orden)->first();
        $this->assertSame('Done', $tarea->status);
        $this->assertNull($tarea->validated_at, 'sin verificar espera al supervisor');
        $this->assertSame(['sin_verificar'], $this->intentos());
        $this->assertStringContainsString('SmartOLT', app(PotenciaOnuService::class)->resumen('task', $this->orden)['motivo']);
    }

    public function test_la_onu_sin_lectura_cierra_sin_verificar(): void
    {
        $this->smartolt(['success' => true, 'status' => true, 'onu_signal' => '-', 'onu_signal_1310' => '-', 'onu_signal_1490' => '-']);
        $this->cerrar()->assertOk();
        $this->assertSame(['sin_verificar'], $this->intentos());
    }

    public function test_cliente_sin_onu_o_con_varias_cierra_sin_verificar(): void
    {
        $this->smartolt($this->lectura('-21.00'));
        $sinOnu = $this->orden($this->tipoOrden, 990000 + random_int(10000, 19999));
        $this->cerrar($sinOnu)->assertOk();
        $this->assertSame(['sin_verificar'], $this->intentos($sinOnu));

        $this->onu($this->clienteId); // ahora el cliente tiene dos
        $this->cerrar()->assertOk();
        $this->assertSame(['sin_verificar'], $this->intentos());
        $this->assertSame(0, $this->llamadas, 'sin una sola ONU no se le pregunta a SmartOLT');
    }

    public function test_sin_smartolt_configurado_cierra_sin_verificar_sin_llamarlo(): void
    {
        config(['services.smartolt.domain' => null]);
        $this->smartolt($this->lectura('-21.00'));

        $this->cerrar()->assertOk();
        $this->assertSame(0, $this->llamadas);
        $this->assertSame('SmartOLT no está configurado en este sistema.', app(PotenciaOnuService::class)->resumen('task', $this->orden)['motivo']);
    }

    public function test_tipo_que_no_pide_potencia_no_lee_la_onu(): void
    {
        $this->smartolt($this->lectura('-30.00'));
        $orden = $this->orden($this->tipo(false), $this->clienteId);

        $this->cerrar($orden)->assertOk();
        $this->assertSame(0, $this->llamadas);
        $this->assertSame([], $this->intentos($orden));
    }

    public function test_el_limite_se_cambia_y_se_puede_apagar(): void
    {
        $admin = $this->usuario(['talento.config.evidencias']);
        $this->como($admin)->putJson('/talento/api/config/potencia-onu', ['activa' => true, 'limite_dbm' => -5])->assertStatus(422);
        $this->como($admin)->putJson('/talento/api/config/potencia-onu', ['activa' => true, 'limite_dbm' => -28, 'limite_subida_dbm' => -4])->assertStatus(422);
        $this->como($admin)->putJson('/talento/api/config/potencia-onu', ['activa' => true, 'limite_dbm' => -28, 'limite_subida_dbm' => -29.5])
            ->assertOk()->assertJson(['activa' => true, 'limite_dbm' => -28, 'limite_subida_dbm' => -29.5]);

        $this->smartolt($this->lectura('-27.50', '-29.00'));
        $this->cerrar()->assertOk(); // con -28 y -29.5 ya entra

        $otra = $this->orden($this->tipoOrden, null);
        $this->como($admin)->putJson('/talento/api/config/potencia-onu', ['activa' => false, 'limite_dbm' => -28])->assertOk();
        $antes = $this->llamadas;
        $this->cerrar($otra)->assertOk();
        $this->assertSame($antes, $this->llamadas);
        $this->assertSame([], $this->intentos($otra));
        $this->como($admin)->getJson('/talento/api/config/potencia-onu')->assertOk()->assertJson(['activa' => false]);
    }
}
