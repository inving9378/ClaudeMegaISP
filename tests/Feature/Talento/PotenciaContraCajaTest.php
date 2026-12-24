<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use App\Modules\Addons\Talento\Services\PotenciaOnuService;
use App\Modules\Addons\Talento\Support\OrdenReferencia;
use App\Modules\Addons\MapaRed\Services\PotenciaEsperadaCajaService;
use App\Services\OLTsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Modules\Addons\Talento\Services\AvisoPotenciaCaja;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppMessage;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppGateway;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 30-nov-2026 (David: «toma el valor de ahí»): al cerrar, la potencia de la ONU se compara contra su caja del Mapa de
 * Red: la esperada (desde la OLT y la ruta) o, si la caja no la tiene, lo que reciben los demás clientes de esa caja.
 * Más de 3 dB de diferencia = aviso al supervisor. Datos sintéticos; correr SOLO por nombre (megaisp_test).
 *
 * 14-dic-2026 (regla de Irving): se aceptan 0.3 dB (la fusión); también se compara lo que escribió el técnico y, si
 * se pasa, se le reporta directo al jefe del técnico y a la lista fija por la app y WhatsApp (simulado).
 *
 * 16-dic-2026 (David): sin área con supervisor (planta interna) le llega al supervisor de Mostrador, por rol; el
 * supervisor del área también se toma por el departamento de la ficha.
 */
class PotenciaContraCajaTest extends TestCase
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
    /** WhatsApp simulado: [teléfono, texto] de lo que se mandó. */
    private array $whatsapps = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        foreach (['talento.work_orders.validate', 'talento.work_orders.manage', 'talento.config.evidencias'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // 16-dic-2026: el supervisor de planta interna es por rol; sin nadie con ese rol, cada prueba pone el suyo.
        Role::firstOrCreate(['name' => AvisoPotenciaCaja::ROL_SUPERVISOR_INTERNA, 'guard_name' => 'web']);
        DB::table('model_has_roles')->whereIn('role_id', DB::table('roles')->where('name', AvisoPotenciaCaja::ROL_SUPERVISOR_INTERNA)->pluck('id'))->delete();
        config(['unificacion.interruptores.validacion_separada' => true]);
        config(['services.smartolt.domain' => 'sintetico', 'services.smartolt.token' => 'sintetico']); // SmartOLT va simulado
        DB::table('settings')->whereIn('key', [PotenciaOnuService::CLAVE_ACTIVA, PotenciaOnuService::CLAVE_LIMITE,
            AvisoPotenciaCaja::CLAVE_TOLERANCIA, AvisoPotenciaCaja::CLAVE_AVISAR_A])->delete();
        $this->mock(WhatsAppGateway::class, fn ($m) => $m->shouldReceive('sendText')->andReturnUsing(function ($linea, $to, $texto) {
            $this->whatsapps[] = [$to, $texto];

            return \Mockery::mock(WhatsAppMessage::class);
        }));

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

    private function lectura(string $dbm): array
    {
        return ['success' => true, 'status' => true, 'onu_signal' => 'Very good', 'onu_signal_1310' => '-24.10 dBm', 'onu_signal_1490' => $dbm . ' dBm'];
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

    /** La caja del Mapa de Red con el puerto del cliente de la orden; devuelve el id de la caja. */
    private function cajaConCliente(int $orden): int
    {
        $ficha = (int) DB::table('tasks')->where('id', $orden)->value('client_main_information_id');
        $caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'caja', 'coords' => '[]', 'data' => '{}', 'dialog' => '', 'icon' => '', 'label' => 'Caja sintética',
            'route' => '', 'text' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $equipo = DB::table('mapared_devices')->insertGetId([
            'layer_id' => $caja, 'name' => 'Splitter sintético', 'type' => 'splitter', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('mapared_devices_ports')->insert(['device_id' => $equipo, 'client_id' => $ficha, 'created_at' => now(), 'updated_at' => now()]);

        return $equipo;
    }

    /** Otro cliente en el mismo equipo de la caja, con su última lectura guardada. */
    private function vecino(int $equipo, float $dbm): void
    {
        $cliente = 980000 + random_int(1, 9999);
        $ficha = DB::table('client_main_information')->insertGetId(['client_id' => $cliente, 'name' => 'Vecino', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mapared_devices_ports')->insert(['device_id' => $equipo, 'client_id' => $ficha, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('olt_onus')->insert([
            'sn' => 'VEC' . Str::upper(Str::random(8)), 'olt_id' => $this->oltId, 'client_id' => $cliente, 'signal_1490' => $dbm,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function esperada(array $salidas): void
    {
        $this->mock(PotenciaEsperadaCajaService::class, fn ($m) => $m->shouldReceive('calcular')->andReturn([
            'entrada_dbm' => $salidas ? -10.0 : null, 'entrada' => null, 'hilos' => [],
            'salidas' => array_map(fn ($v) => ['esperado_dbm' => $v, 'ruta' => '1'], $salidas),
        ]));
    }

    private function aviso(): ?object
    {
        return DB::table('talento_evidencia_alertas')->where('origen', 'task')->where('orden_id', $this->orden)->where('regla', 'potencia_caja')->first();
    }

    public function test_contra_la_potencia_esperada_de_su_caja_avisa_si_pierde_de_mas(): void
    {
        $this->cajaConCliente($this->orden);
        $this->esperada([-21.0, -21.5]);
        $this->smartolt($this->lectura('-25.90'));

        $this->cerrar()->assertOk(); // dentro del límite de -26.7: cierra
        $aviso = $this->aviso();
        $this->assertSame('abierta', $aviso->estado);
        $this->assertStringContainsString('pierde 4.4 dB de más', $aviso->mensaje);
        $caja = app(PotenciaOnuService::class)->resumen('task', $this->orden)['caja'];
        $this->assertSame('esperada', $caja['fuente']);
        $this->assertEquals(4.4, $caja['dif_db']);
        $this->assertEquals(-21.5, $caja['ref_dbm']);
    }

    public function test_sin_esperada_compara_contra_los_demas_clientes_de_la_caja(): void
    {
        $equipo = $this->cajaConCliente($this->orden);
        $this->esperada([]);
        foreach ([-21.0, -22.0, -23.0] as $v) {
            $this->vecino($equipo, $v);
        }
        $this->smartolt($this->lectura('-22.20'));

        $this->cerrar()->assertOk();
        $this->assertNull($this->aviso(), '0.2 dB está dentro de lo aceptado (0.3, la fusión)');
        $caja = app(PotenciaOnuService::class)->resumen('task', $this->orden)['caja'];
        $this->assertSame('medida', $caja['fuente']);
        $this->assertEquals(-22.0, $caja['ref_dbm']);
        $this->assertEquals(0.2, $caja['dif_db']);
        $this->assertEquals(0.3, $caja['tolerancia_db']);
    }

    public function test_sin_caja_en_el_mapa_no_compara(): void
    {
        $this->smartolt($this->lectura('-25.90'));
        $this->cerrar()->assertOk();
        $this->assertNull(app(PotenciaOnuService::class)->resumen('task', $this->orden)['caja']);
        $this->assertNull($this->aviso());
    }

    /** Lo que escribió el técnico (la foto de la lectura) pasa a ser $dbm. */
    private function escrita(float $dbm): void
    {
        DB::table('talento_work_order_media')->where('tarea_id', $this->orden)->update(['potencia_dbm' => $dbm]);
    }

    private function avisoDe(string $regla): ?object
    {
        return DB::table('talento_evidencia_alertas')->where('origen', 'task')->where('orden_id', $this->orden)->where('regla', $regla)->first();
    }

    private function reportes(): int
    {
        return DB::table('talento_order_events')->where('origen', 'task')->where('orden_id', $this->orden)
            ->where('evento', 'aviso_supervisor_potencia_caja')->count();
    }

    /** 14-dic-2026: el técnico escribe 0.9 dB menos de lo que da su caja: se le reporta al jefe y a la lista fija. */
    public function test_lo_que_escribe_el_tecnico_lejos_de_la_caja_se_reporta_al_jefe_y_a_la_lista(): void
    {
        $this->cajaConCliente($this->orden);
        $this->esperada([-22.0]);
        $this->smartolt($this->lectura('-22.10')); // la ONU, dentro de los 0.3 dB
        $this->escrita(-22.9);
        DB::table('users')->where('id', $this->supervisorId)->update(['phone' => '5512345678']);
        $fijo = $this->usuario(['talento.work_orders.validate']);
        DB::table('users')->where('id', $fijo)->update(['phone' => '5587654321']);
        app(AvisoPotenciaCaja::class)->guardar(null, [$fijo]);

        $this->cerrar()->assertOk();

        $this->assertNull($this->avisoDe('potencia_caja'), 'la ONU está a 0.1 dB de su caja');
        $aviso = $this->avisoDe(PotenciaOnuService::REGLA_TECNICO_CAJA);
        $this->assertSame(['abierta', 'amarillo'], [$aviso->estado, $aviso->semaforo]);
        $this->assertStringContainsString('reportó -22.9 dBm', $aviso->mensaje);
        $this->assertStringContainsString('pierde 0.9 dB', $aviso->mensaje);

        // Directo al jefe del técnico y a la lista fija, una sola vez y por WhatsApp a los dos.
        $this->assertSame(['5215512345678', '5215587654321'], collect($this->whatsapps)->pluck(0)->sort()->values()->all());
        $this->assertStringContainsString('técnico reportó -22.9 dBm', $this->whatsapps[0][1]);
        $this->assertStringContainsString('Se aceptan hasta 0.3 dB', $this->whatsapps[0][1]);
        $this->assertSame(1, $this->reportes());
        $this->assertSame(0, app(AvisoPotenciaCaja::class)->avisar('task', $this->orden, AvisoPotenciaCaja::MOTIVO_CAJA, 'otra vez'));
    }

    public function test_dentro_de_la_diferencia_aceptada_no_se_reporta(): void
    {
        $this->cajaConCliente($this->orden);
        $this->esperada([-22.0]);
        $this->smartolt($this->lectura('-22.25'));
        $this->escrita(-22.2);

        $this->cerrar()->assertOk();
        $this->assertNull($this->avisoDe('potencia_caja'));
        $this->assertNull($this->avisoDe(PotenciaOnuService::REGLA_TECNICO_CAJA));
        $this->assertSame([], $this->whatsapps);
        $this->assertSame(0, $this->reportes());
    }

    /** Con la bajada fuera la orden no cierra: se reporta hasta que sí cierra, y una sola vez. */
    public function test_con_la_bajada_fuera_se_reporta_hasta_que_cierra(): void
    {
        $this->cajaConCliente($this->orden);
        $this->esperada([-22.0]);
        DB::table('users')->where('id', $this->supervisorId)->update(['phone' => '5512345678']);
        $this->smartolt($this->lectura('-27.00'));
        $this->cerrar()->assertStatus(422);
        $this->assertNotNull($this->avisoDe('potencia_caja'));
        $this->assertSame([], $this->whatsapps);

        $this->smartolt($this->lectura('-22.80'));
        $this->escrita(-22.8);
        $this->cerrar()->assertOk();
        $this->assertCount(1, $this->whatsapps);
        $this->assertStringContainsString('ONU recibe -22.8 dBm', $this->whatsapps[0][1]);
        $this->assertSame(1, $this->reportes());
    }

    /** 14-dic-2026: sin jefe directo, le llega al supervisor de su área (Planta externa) y a la lista fija. */
    public function test_sin_jefe_directo_le_llega_al_supervisor_de_su_area(): void
    {
        $jefeArea = $this->usuario(['talento.work_orders.validate']);
        DB::table('users')->where('id', $jefeArea)->update(['phone' => '5511112222']);
        $area = DB::table('talento_areas')->insertGetId([
            'nombre' => 'Área sintética ' . Str::random(5), 'supervisor_colaborador_id' => $this->colaborador($jefeArea),
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_colaboradores')->where('user_id', $this->tecnicoId)->update(['supervisor_id' => null, 'talento_area_id' => $area]);
        $this->cajaConCliente($this->orden);
        $this->esperada([-22.0]);
        $this->smartolt($this->lectura('-22.10'));
        $this->escrita(-23.0);

        $this->cerrar()->assertOk();
        $this->assertSame(['5215511112222'], collect($this->whatsapps)->pluck(0)->all());
        $this->assertSame(1, $this->reportes());
    }

    /** 16-dic-2026: planta interna (sin jefe ni área): al supervisor de Mostrador por rol, nunca a uno inactivo. */
    public function test_planta_interna_le_llega_al_supervisor_de_mostrador_por_rol(): void
    {
        $mostrador = $this->usuario();
        $inactivo = $this->usuario();
        DB::table('users')->where('id', $mostrador)->update(['phone' => '5533334444']);
        DB::table('users')->where('id', $inactivo)->update(['phone' => '5599990000', 'estado' => 'inactivo']);
        User::find($mostrador)->assignRole(AvisoPotenciaCaja::ROL_SUPERVISOR_INTERNA);
        User::find($inactivo)->assignRole(AvisoPotenciaCaja::ROL_SUPERVISOR_INTERNA);
        $fijo = $this->usuario(['talento.work_orders.validate']);
        DB::table('users')->where('id', $fijo)->update(['phone' => '5587654321']);
        app(AvisoPotenciaCaja::class)->guardar(null, [$fijo]);
        DB::table('talento_colaboradores')->where('user_id', $this->tecnicoId)->update(['supervisor_id' => null, 'talento_area_id' => null, 'department' => null]);
        $this->cajaConCliente($this->orden);
        $this->esperada([-22.0]);
        $this->smartolt($this->lectura('-22.10'));
        $this->escrita(-23.0);

        $this->cerrar()->assertOk();
        $this->assertSame(['5215533334444', '5215587654321'], collect($this->whatsapps)->pluck(0)->sort()->values()->all());
        $this->assertSame(1, $this->reportes());
    }

    /** 16-dic-2026: con área por departamento (sin área asignada) le llega a su supervisor, no al de Mostrador. */
    public function test_el_area_por_departamento_le_llega_a_su_supervisor_y_no_al_de_mostrador(): void
    {
        $mostrador = $this->usuario();
        DB::table('users')->where('id', $mostrador)->update(['phone' => '5533334444']);
        User::find($mostrador)->assignRole(AvisoPotenciaCaja::ROL_SUPERVISOR_INTERNA);
        $jefeArea = $this->usuario(['talento.work_orders.validate']);
        DB::table('users')->where('id', $jefeArea)->update(['phone' => '5511112222']);
        $nombre = 'Área sintética ' . Str::random(5);
        DB::table('talento_areas')->insert([
            'nombre' => $nombre, 'supervisor_colaborador_id' => $this->colaborador($jefeArea),
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_colaboradores')->where('user_id', $this->tecnicoId)->update(['supervisor_id' => null, 'talento_area_id' => null, 'department' => $nombre]);
        $this->cajaConCliente($this->orden);
        $this->esperada([-22.0]);
        $this->smartolt($this->lectura('-22.10'));
        $this->escrita(-23.0);

        $this->cerrar()->assertOk();
        $this->assertSame(['5215511112222'], collect($this->whatsapps)->pluck(0)->all());
    }
}
