<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\EvidenciaRevisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** #1710 (R1/F1): motor de revisión de evidencia con reglas exactas, solo alerta. Datos ficticios. */
class EvidenciaRevisionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tipoOrden;
    private int $tipoEv;
    private int $tareaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tipoEv = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Evidencia sintética ' . Str::random(6), 'es_firma' => false,
            'permite_varias' => false, 'requiere_justificacion' => false, 'es_lectura_dbm' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_ot_type_evidence_requirements')->insert([
            'ot_type_id' => $this->tipoOrden, 'evidence_type_id' => $this->tipoEv, 'condition' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'ToDo', 'tipo' => 'campo', 'talento_type_id' => $this->tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function media(array $extra = []): int
    {
        return DB::table('talento_work_order_media')->insertGetId($extra + [
            'tarea_id' => $this->tareaId, 'type' => 'completion', 'file_path' => 'sintetico/x.jpg',
            'evidence_type_id' => $this->tipoEv, 'created_at' => now(),
        ]);
    }

    private function revisar(string $momento = 'subida'): array
    {
        return app(EvidenciaRevisionService::class)->revisar('task', $this->tareaId, $momento);
    }

    public function test_al_cerrar_sin_evidencia_pedida_hay_alerta_roja_y_al_subirla_queda_corregida(): void
    {
        $r = $this->revisar('cierre');
        $this->assertSame('rojo', $r['semaforo']);
        $this->assertSame('evidencia_completa', $r['alertas'][0]['regla']);

        $this->media();
        $r = $this->revisar('cierre');
        $this->assertSame('verde', $r['semaforo']);
        $this->assertSame('corregida', $r['alertas'][0]['estado']);
    }

    public function test_en_una_subida_no_se_evalua_evidencia_completa(): void
    {
        $this->assertSame([], $this->revisar('subida')['alertas']);
    }

    public function test_foto_de_galeria_da_alerta_ambar(): void
    {
        $this->media(['origen_captura' => 'galeria']);
        $r = $this->revisar();
        $this->assertSame('amarillo', $r['semaforo']);
        $this->assertSame('origen_galeria', $r['alertas'][0]['regla']);
    }

    public function test_gps_simulado_es_rojo(): void
    {
        $this->media(['is_mock_location' => 1]);
        $this->assertSame('rojo', $this->revisar()['semaforo']);
    }

    public function test_ubicacion_lejos_del_cliente_avisa_y_cerca_no(): void
    {
        $info = DB::table('client_main_information')->insertGetId(['name' => 'Cliente sintético', 'client_id' => 990000 + random_int(1, 9999), 'geo_data' => '19.4300,-99.1300', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tasks')->where('id', $this->tareaId)->update(['client_main_information_id' => $info]);

        $lejos = $this->media(['captured_lat' => 19.50, 'captured_lng' => -99.13]);
        $r = $this->revisar();
        $this->assertSame('ubicacion', $r['alertas'][0]['regla']);
        $this->assertSame($lejos, (int) $r['alertas'][0]['media_id']);

        DB::table('talento_work_order_media')->where('id', $lejos)->update(['captured_lat' => 19.4301]);
        $r = $this->revisar();
        $this->assertSame('verde', $r['semaforo']);
    }

    public function test_regla_desactivada_por_tipo_no_alerta(): void
    {
        DB::table('talento_evidencia_reglas')->insert([
            'ot_type_id' => $this->tipoOrden, 'regla' => 'origen_galeria', 'activa' => false, 'severidad' => 'aviso',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->media(['origen_captura' => 'galeria']);
        $this->assertSame([], $this->revisar()['alertas']);
    }

    public function test_autorizar_deja_bitacora_y_no_se_reabre_ni_toca_la_orden(): void
    {
        $this->media(['origen_captura' => 'galeria']);
        $id = $this->revisar()['alertas'][0]['id'];
        $antes = (array) DB::table('tasks')->where('id', $this->tareaId)->first();

        $r = app(EvidenciaRevisionService::class)->resolver($id, 'autorizada', 'Revisada por el supervisor', 1);
        $this->assertTrue($r['success']);
        $this->assertSame('verde', $r['semaforo']);

        $this->assertSame('verde', $this->revisar()['semaforo']);
        $this->assertSame(1, DB::table('talento_evidencia_alertas')->where('orden_id', $this->tareaId)->count());
        $this->assertSame($antes, (array) DB::table('tasks')->where('id', $this->tareaId)->first());
        $this->assertFalse(app(EvidenciaRevisionService::class)->resolver($id, 'descartada', 'otra vez', 1)['success']);
    }
}
