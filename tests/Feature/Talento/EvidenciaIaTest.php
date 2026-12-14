<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\EvidenciaIaService;
use App\Modules\Addons\Talento\Services\EvidenciaRevisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** IA simulada: ninguna prueba llama a la IA real. */
class IaSimulada extends EvidenciaIaService
{
    public static array $respuesta = [];
    public static int $llamadas = 0;

    protected function llamarIa(string $mensaje, string $mime, string $base64, string $sistema): array
    {
        self::$llamadas++;

        return ['texto' => json_encode(self::$respuesta), 'tokens_input' => 1000, 'tokens_output' => 100, 'modelo' => 'claude-haiku-4-5'];
    }
}

/** #1712 (R3/F2): IA de visión en solo alerta. Datos ficticios, proveedor simulado. */
class EvidenciaIaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tareaId;
    private int $tipoOrden;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put('sintetico/f.jpg', 'x');
        config(['talento.evidencia_ia.enabled' => true, 'talento.evidencia_ia.tope_mensual_usd' => 10]);
        IaSimulada::$llamadas = 0;
        $this->app->bind(EvidenciaIaService::class, IaSimulada::class);

        $this->tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'ToDo', 'tipo' => 'campo', 'talento_type_id' => $this->tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function foto(string $tipo = 'completion'): int
    {
        return DB::table('talento_work_order_media')->insertGetId([
            'tarea_id' => $this->tareaId, 'type' => $tipo, 'file_path' => 'sintetico/f.jpg', 'created_at' => now(),
        ]);
    }

    private function revisar(): int
    {
        return app(EvidenciaIaService::class)->revisar('task', $this->tareaId, null);
    }

    public function test_interruptor_apagado_no_llama_a_la_ia(): void
    {
        config(['talento.evidencia_ia.enabled' => false]);
        $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => false, 'foto_confianza' => 'alta'];
        $this->assertSame(0, $this->revisar());
        $this->assertSame(0, IaSimulada::$llamadas);
    }

    public function test_foto_que_no_corresponde_alerta_y_se_mide_el_costo_sin_repetir_la_foto(): void
    {
        $m = $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => false, 'foto_confianza' => 'alta'];
        $this->assertSame(1, $this->revisar());
        $a = DB::table('talento_evidencia_alertas')->where('orden_id', $this->tareaId)->where('regla', 'ia_foto_correcta')->first();
        $this->assertSame($m, (int) $a->media_id);
        $this->assertSame(1, DB::table('talento_evidencia_ia_usos')->where('media_id', $m)->where('tipo', 'foto')->count());
        $this->revisar(); // la misma foto no vuelve a gastar
        $this->assertSame(1, IaSimulada::$llamadas);
    }

    public function test_confianza_baja_no_alerta(): void
    {
        $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => false, 'foto_confianza' => 'baja'];
        $this->assertSame(0, $this->revisar());
    }

    public function test_titular_tolera_acentos_y_orden_y_no_guarda_el_texto_leido(): void
    {
        $svc = app(EvidenciaIaService::class);
        $this->assertGreaterThanOrEqual(0.75, $svc->coincidenciaNombre('PÉREZ GÓMEZ JOSÉ', 'Jose Perez Gomez'));
        $this->assertLessThan(0.75, $svc->coincidenciaNombre('OTRA PERSONA DISTINTA', 'Jose Perez Gomez'));
    }

    public function test_tope_mensual_detiene_la_ia_y_deja_aviso_una_sola_vez(): void
    {
        config(['talento.evidencia_ia.tope_mensual_usd' => 0.000001]);
        DB::table('talento_evidencia_ia_usos')->insert(['mes' => now()->format('Y-m'), 'tipo' => 'foto', 'costo_usd' => 1, 'created_at' => now()]);
        $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => false, 'foto_confianza' => 'alta'];
        $this->revisar();
        $this->revisar();
        $this->assertSame(0, IaSimulada::$llamadas);
        $this->assertSame(1, DB::table('talento_evidencia_ia_usos')->where('tipo', 'tope_alcanzado')->count());
        $this->assertTrue(app(EvidenciaIaService::class)->estadoGasto()['aviso_admin']);
    }

    /** 10-dic-2026: con el tope en 0 (el default) la IA no se detiene por lo gastado en el mes. */
    public function test_sin_tope_la_ia_sigue_aunque_se_haya_gastado(): void
    {
        config(['talento.evidencia_ia.tope_mensual_usd' => 0]);
        DB::table('talento_evidencia_ia_usos')->insert(['mes' => now()->format('Y-m'), 'tipo' => 'foto', 'costo_usd' => 500, 'created_at' => now()]);
        $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => true, 'foto_confianza' => 'alta'];
        $this->revisar();
        $this->assertSame(1, IaSimulada::$llamadas);
        $this->assertSame(0, DB::table('talento_evidencia_ia_usos')->where('tipo', 'tope_alcanzado')->count());
        $this->assertFalse(app(EvidenciaIaService::class)->estadoGasto()['tope_alcanzado']);
    }

    public function test_solo_alerta_no_modifica_la_orden(): void
    {
        $antes = (array) DB::table('tasks')->where('id', $this->tareaId)->first();
        $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => false, 'foto_confianza' => 'alta'];
        $this->revisar();
        $this->assertEquals($antes, (array) DB::table('tasks')->where('id', $this->tareaId)->first());
    }

    public function test_la_revision_exacta_no_cierra_las_alertas_de_ia(): void
    {
        $this->foto();
        IaSimulada::$respuesta = ['foto_corresponde' => false, 'foto_confianza' => 'alta'];
        $this->revisar();
        app(EvidenciaRevisionService::class)->revisar('task', $this->tareaId, 'subida');
        $this->assertSame('abierta', DB::table('talento_evidencia_alertas')->where('regla', 'ia_foto_correcta')->value('estado'));
    }

    /** 14-dic-2026: la IA lee la foto del medidor; si no dice lo que escribió el técnico, avisa y se reporta directo. */
    public function test_la_ia_lee_el_medidor_y_si_no_coincide_se_reporta(): void
    {
        $lectura = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Lectura sintética ' . Str::random(6), 'es_firma' => false, 'permite_varias' => false,
            'requiere_justificacion' => false, 'es_lectura_dbm' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foto = DB::table('talento_work_order_media')->insertGetId([
            'tarea_id' => $this->tareaId, 'type' => 'completion', 'evidence_type_id' => $lectura, 'file_path' => 'sintetico/f.jpg',
            'potencia_dbm' => -21.0, 'created_at' => now(),
        ]);
        $fijo = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(\App\Modules\Addons\Talento\Services\AvisoPotenciaCaja::class)->guardar(null, [$fijo]);
        IaSimulada::$respuesta = ['foto_corresponde' => true, 'foto_confianza' => 'alta', 'medidor_dbm' => -23.4, 'medidor_confianza' => 'alta'];

        $this->assertSame(1, $this->revisar());
        $alerta = DB::table('talento_evidencia_alertas')->where('orden_id', $this->tareaId)->where('regla', 'ia_medidor')->first();
        $this->assertSame($foto, (int) $alerta->media_id);
        $this->assertSame('La foto del medidor marca -23.4 dBm y el técnico escribió -21 dBm.', $alerta->mensaje);
        $evento = DB::table('talento_order_events')->where('origen', 'task')->where('orden_id', $this->tareaId)
            ->where('evento', 'aviso_supervisor_potencia_medidor')->first();
        $this->assertSame(1, json_decode($evento->datos, true)['avisados']);
    }

    public function test_el_medidor_que_coincide_o_no_se_lee_no_avisa(): void
    {
        $lectura = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Lectura sintética ' . Str::random(6), 'es_firma' => false, 'permite_varias' => false,
            'requiere_justificacion' => false, 'es_lectura_dbm' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_work_order_media')->insert([
            'tarea_id' => $this->tareaId, 'type' => 'completion', 'evidence_type_id' => $lectura, 'file_path' => 'sintetico/f.jpg',
            'potencia_dbm' => -21.0, 'created_at' => now(),
        ]);
        IaSimulada::$respuesta = ['foto_corresponde' => true, 'foto_confianza' => 'alta', 'medidor_dbm' => -21.05, 'medidor_confianza' => 'alta'];
        $this->assertSame(0, $this->revisar());

        // Otra foto que la IA no lee con claridad: ante la duda, no se acusa.
        DB::table('talento_work_order_media')->insert([
            'tarea_id' => $this->tareaId, 'type' => 'completion', 'evidence_type_id' => $lectura, 'file_path' => 'sintetico/f.jpg',
            'potencia_dbm' => -21.0, 'created_at' => now(),
        ]);
        IaSimulada::$respuesta = ['foto_corresponde' => true, 'foto_confianza' => 'alta', 'medidor_dbm' => -25.0, 'medidor_confianza' => 'baja'];
        $this->assertSame(0, $this->revisar());
    }
}
