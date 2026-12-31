<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoOrdenTiempo;
use App\Modules\Addons\Talento\Models\TalentoTrayecto;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\TiemposOrdenService;
use App\Modules\Addons\Talento\Services\TrayectosService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Pruebas directas de TrayectosService y TiemposOrdenService (trayecto del día, comida, estimado y orden sin hora).
 * Complementan TrayectosPlantaExternaTest (que va por la API) sin tocarlo. Datos sintéticos, reloj simulado.
 */
class TrayectosTiemposServiciosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private TrayectosService $trayectos;

    private TiemposOrdenService $tiempos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        Carbon::setTestNow(Carbon::parse('2026-12-02 07:30:00'));
        $area = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii($a->nombre)) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => TalentoWorkOrderType::AREA_PLANTA_EXTERNA,
            'talento_area_id' => $area->id, 'familia' => 'Familia sintética ' . Str::random(6),
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->tecnico = $this->colaborador('Tecnico');
        $this->trayectos = app(TrayectosService::class);
        $this->tiempos = app(TiemposOrdenService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function colaborador(string $nombre, string $depto = 'Planta externa'): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => $depto]);
    }

    private function orden(?int $estimado = null): Task
    {
        return Task::create([
            'title' => 'Orden sintética ' . Str::random(5), 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $this->tipo->id,
            'estimado_minutos' => $estimado,
        ]);
    }

    private function hora(string $h): Carbon
    {
        return Carbon::parse("2026-12-02 {$h}:00");
    }

    private function jornada(TalentoColaborador $c, string $entrada = '08:00', ?string $salida = null, array $extra = []): void
    {
        DB::table('talento_attendances')->insert($extra + [
            'colaborador_id' => $c->id, 'check_in_at' => "2026-12-02 {$entrada}:00", 'check_out_at' => $salida ? "2026-12-02 {$salida}:00" : null,
            'status' => $salida ? 'closed' : 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_al_iniciar_el_dia_empieza_el_trayecto_y_al_iniciar_orden_termina(): void
    {
        $this->jornada($this->tecnico);
        $t = $this->trayectos->alIniciarDia($this->tecnico, $this->hora('08:00'));
        $this->assertNotNull($t);
        $this->assertNull($t->fin_at);
        $this->assertSame($t->id, $this->trayectos->actual($this->tecnico->user_id)['id']);

        $orden = $this->orden();
        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('08:30'));
        $t->refresh();
        $this->assertSame('2026-12-02 08:30:00', $t->fin_at->toDateTimeString());
        $this->assertSame('orden', $t->fin_motivo);
        $this->assertSame($orden->id, (int) $t->hasta_tarea_id);
        $this->assertNull($this->trayectos->actual($this->tecnico->user_id));
    }

    public function test_sin_jornada_iniciada_no_hay_trayecto_del_dia(): void
    {
        $this->assertNull($this->trayectos->alIniciarDia($this->tecnico, $this->hora('08:00')));
        $this->assertSame(0, TalentoTrayecto::where('user_id', $this->tecnico->user_id)->count());
    }

    public function test_otra_area_no_cuenta_el_dia_completo(): void
    {
        $oficina = $this->colaborador('Oficina', 'Administración');
        $this->jornada($oficina);
        $this->assertFalse(TrayectosService::cuentaTodoElDia($oficina));
        $this->assertNull($this->trayectos->alIniciarDia($oficina, $this->hora('08:00')));
        $this->assertFalse(TrayectosService::cuentaTodoElDia(null));
    }

    public function test_la_comida_detiene_el_trayecto_y_regresar_lo_reanuda(): void
    {
        $this->jornada($this->tecnico);
        $t = $this->trayectos->alIniciarDia($this->tecnico, $this->hora('08:00'));

        $this->trayectos->alSalirAComer($this->tecnico, $this->hora('13:00'));
        $t->refresh();
        $this->assertSame('comida', $t->fin_motivo);
        $this->assertSame('2026-12-02 13:00:00', $t->fin_at->toDateTimeString());

        DB::table('talento_attendances')->where('colaborador_id', $this->tecnico->id)->update(['comida_inicio_at' => '2026-12-02 13:00:00']);
        $this->assertTrue($this->trayectos->comiendo($this->tecnico, $this->hora('13:20')));
        $this->assertFalse($this->trayectos->comiendo($this->tecnico, $this->hora('12:59')));
        // Durante la comida no corre ningún trayecto.
        $this->assertNull($this->trayectos->alRegresarDeComer($this->tecnico, $this->hora('13:20')));

        DB::table('talento_attendances')->where('colaborador_id', $this->tecnico->id)->update(['comida_fin_at' => '2026-12-02 13:45:00']);
        $this->assertFalse($this->trayectos->comiendo($this->tecnico, $this->hora('13:45')));
        $nuevo = $this->trayectos->alRegresarDeComer($this->tecnico, $this->hora('13:45'));
        $this->assertNotNull($nuevo);
        $this->assertNotSame($t->id, $nuevo->id);
        $this->assertNull($nuevo->fin_at);
    }

    public function test_cerrar_orden_de_planta_externa_empieza_trayecto_pero_otra_orden_no(): void
    {
        $this->jornada($this->tecnico);
        $orden = $this->orden();
        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('09:00'));
        $this->tiempos->detenerOrden($orden, 'cierre', $this->hora('10:00'));

        $this->assertSame([$this->tecnico->user_id], $this->trayectos->alCerrarOrden($orden, [$this->tecnico->user_id, null, $this->tecnico->user_id], $this->hora('10:00')));
        $this->assertSame($orden->id, (int) TalentoTrayecto::where('user_id', $this->tecnico->user_id)->value('desde_tarea_id'));

        $ajena = Task::create(['title' => 'Orden ajena', 'status' => 'InProgress']);
        $this->assertSame([], $this->trayectos->alCerrarOrden($ajena, [$this->tecnico->user_id], $this->hora('10:05')));
    }

    public function test_al_pausar_cuenta_trayecto_hasta_que_continua(): void
    {
        $this->jornada($this->tecnico);
        $orden = $this->orden();
        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('09:00'));
        $this->tiempos->pausar($orden, $this->tecnico->user_id, 'pausa', $this->hora('09:30'));
        $t = $this->trayectos->alPausar($orden, $this->tecnico->user_id, $this->hora('09:30'));
        $this->assertNotNull($t);
        $this->assertNull($t->fin_at);

        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('10:00'));
        $this->assertSame('2026-12-02 10:00:00', $t->refresh()->fin_at->toDateTimeString());
    }

    public function test_trayecto_manual_detiene_el_reloj_de_la_orden_y_sigue_el_abierto_si_se_repite(): void
    {
        $this->jornada($this->tecnico);
        $orden = $this->orden();
        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('09:00'));

        $t = $this->trayectos->iniciar($this->tecnico, null, 19.7, -99.1, $this->hora('10:00'));
        $this->assertSame(60, $this->tiempos->minutosReales($orden, $this->hora('12:00')));
        $this->assertSame('trayecto', TalentoOrdenTiempo::where('tarea_id', $orden->id)->first()->fin_motivo);

        $otra = $this->trayectos->iniciar($this->tecnico, null, null, null, $this->hora('10:10'));
        $this->assertSame($t->id, $otra->id);
        $this->assertSame(1, TalentoTrayecto::where('user_id', $this->tecnico->user_id)->count());
    }

    public function test_abrir_un_tramo_cierra_el_de_otra_orden_y_repetir_no_duplica(): void
    {
        $a = $this->orden(60);
        $b = $this->orden(60);
        $uid = $this->tecnico->user_id;
        $this->tiempos->abrir($a, $uid, $this->hora('09:00'));
        $this->tiempos->abrir($a, $uid, $this->hora('09:10'));
        $this->assertSame(1, TalentoOrdenTiempo::where('tarea_id', $a->id)->count());

        $this->tiempos->abrir($b, $uid, $this->hora('10:00'));
        $tramoA = TalentoOrdenTiempo::where('tarea_id', $a->id)->first();
        $this->assertSame('otra_orden', $tramoA->fin_motivo);
        $this->assertSame(60, $this->tiempos->minutosReales($a));
    }

    public function test_minutos_reales_une_los_tramos_de_varios(): void
    {
        $orden = $this->orden();
        $otro = $this->colaborador('Apoyo');
        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('09:00'));
        $this->tiempos->abrir($orden, $otro->user_id, $this->hora('09:30'));
        $this->tiempos->detenerOrden($orden, 'cierre', $this->hora('11:00'));
        $this->assertSame(120, $this->tiempos->minutosReales($orden));
        $this->assertSame(120, TiemposOrdenService::minutosUnion([
            [$this->hora('09:00'), $this->hora('10:00')], [$this->hora('09:30'), $this->hora('11:00')], [$this->hora('12:00'), $this->hora('12:00')],
        ]));
        $this->assertNull($this->tiempos->minutosReales($this->orden()));
    }

    public function test_recortar_al_cierre_corta_lo_que_subio_tarde(): void
    {
        $orden = $this->orden();
        $this->tiempos->abrir($orden, $this->tecnico->user_id, $this->hora('09:00'));
        $this->tiempos->detenerOrden($orden, 'cierre', $this->hora('12:00'));
        $this->assertSame([$this->tecnico->user_id], $this->tiempos->recortarAlCierre($orden, $this->hora('10:00')));
        $this->assertSame(60, $this->tiempos->minutosReales($orden));
        $this->assertSame(60, $this->tiempos->minutosReales($orden, $this->hora('10:00'), true));
    }

    public function test_excedido_y_resumen_con_estimado_y_sin_estimado(): void
    {
        $con = $this->orden(60);
        $sin = $this->orden(null);
        $uid = $this->tecnico->user_id;
        $this->assertTrue($this->tiempos->excedido($con, 61));
        $this->assertFalse($this->tiempos->excedido($con, 60));
        $this->assertFalse($this->tiempos->excedido($con, null));
        $this->assertFalse($this->tiempos->excedido($sin, 9999));

        $this->tiempos->abrir($con, $uid, $this->hora('09:00'));
        $r = $this->tiempos->resumen($con, $uid);
        $this->assertSame(60, $r['estimado_min']);
        $this->assertTrue($r['corriendo']);
        $this->assertFalse($r['pausada']);

        $this->tiempos->pausar($con, $uid, 'pausa', $this->hora('09:20'));
        $r = $this->tiempos->resumen($con->refresh(), $uid);
        $this->assertFalse($r['corriendo']);
        $this->assertTrue($r['pausada']);
        $this->assertSame(20, $r['real_min']);

        $s = $this->tiempos->resumen($sin, null);
        $this->assertNull($s['estimado_min']);
        $this->assertNull($s['real_min']);
        $this->assertFalse($s['pausada']);
    }
}
