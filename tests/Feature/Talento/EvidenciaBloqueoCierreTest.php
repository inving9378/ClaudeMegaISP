<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\EvidenciaRevisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** #1713 (R4/F3): bloqueo de cierre por semáforo, con interruptor por tipo de orden. Datos ficticios. */
class EvidenciaBloqueoCierreTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tipoOrden;
    private int $tareaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $this->tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function alerta(string $semaforo): int
    {
        return DB::table('talento_evidencia_alertas')->insertGetId([
            'origen' => 'task', 'orden_id' => $this->tareaId, 'regla' => 'ubicacion', 'semaforo' => $semaforo,
            'mensaje' => 'Alerta sintética', 'estado' => 'abierta', 'detectada_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function encender(): void
    {
        DB::table('talento_evidencia_reglas')->insert([
            'ot_type_id' => $this->tipoOrden, 'regla' => 'bloqueo_cierre', 'activa' => true, 'severidad' => 'bloquea',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_apagado_por_default_no_bloquea_aunque_haya_rojo(): void
    {
        $this->alerta('rojo');
        $c = app(EvidenciaRevisionService::class)->evaluarCierre('task', $this->tareaId);
        $this->assertFalse($c['bloquea']);
    }

    public function test_encendido_rojo_bloquea_y_ambar_solo_avisa(): void
    {
        $this->encender();
        $this->alerta('amarillo');
        $svc = app(EvidenciaRevisionService::class);
        $c = $svc->evaluarCierre('task', $this->tareaId);
        $this->assertFalse($c['bloquea']);
        $this->assertCount(1, $c['avisos']);

        $this->alerta('rojo');
        $this->assertTrue($svc->evaluarCierre('task', $this->tareaId)['bloquea']);
    }

    public function test_autorizada_por_supervisor_deja_cerrar(): void
    {
        $this->encender();
        $id = $this->alerta('rojo');
        $svc = app(EvidenciaRevisionService::class);
        $this->assertTrue($svc->evaluarCierre('task', $this->tareaId)['bloquea']);
        $r = $svc->resolver($id, 'autorizada', 'Motivo sintético', 1);
        $this->assertTrue($r['success']);
        $this->assertFalse($svc->evaluarCierre('task', $this->tareaId)['bloquea']);
    }
}
