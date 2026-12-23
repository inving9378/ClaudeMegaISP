<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 7-dic-2026, pedidos del jefe de planta externa (decisiones de David):
 * - sube fotos de la galería y cierra órdenes de su gente a nombre de ella: la orden sigue siendo del técnico y al jefe
 *   no le corre el reloj;
 * - elimina desde la app una orden abierta (la que quedó duplicada en el mismo punto);
 * - ve sus horas en órdenes y en traslados (hoy y la semana) y las de su gente con eficiencia y calidad.
 * Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class PlantaExternaJefeAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    private TalentoArea $area;

    private TalentoColaborador $tecnico;

    private TalentoColaborador $jefe;

    private int $tipoFoto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config(['unificacion.interruptores.participantes_d8' => true, 'unificacion.interruptores.ordenes_equipo' => true]);
        DB::table('settings')->updateOrInsert(['key' => 'talento_fotos_rechazar_malas'], ['value' => '0']);
        Storage::fake('local');
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}

            public function eliminada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio): void {}
        });
        $this->area = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii($a->nombre)) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => TalentoWorkOrderType::AREA_PLANTA_EXTERNA,
            'talento_area_id' => $this->area->id, 'familia' => 'Familia sintética ' . Str::random(6),
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->tipoFoto = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Evidencia sintética ' . Str::random(6), 'es_firma' => false,
            'permite_varias' => true, 'requiere_justificacion' => false, 'es_lectura_dbm' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tecnico = $this->colaborador('Tecnico');
        $this->jefe = $this->colaborador('Jefe');
        $this->area->forceFill(['supervisor_colaborador_id' => $this->jefe->id])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function colaborador(string $nombre): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa']);
    }

    private function orden(string $estado = 'ToDo', ?int $creadaPor = null): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => $estado, 'tipo' => 'campo', 'talento_type_id' => $this->tipo->id,
            'estimado_minutos' => 90, 'start_date' => now()->toDateString(), 'created_by' => $creadaPor,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $this->tecnico->user_id]);

        return $id;
    }

    private function foto(): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'gal') . '.jpg';
        $img = imagecreatetruecolor(1200, 1600);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagejpeg($img, $ruta, 95);
        imagedestroy($img);

        return new UploadedFile($ruta, 'whatsapp.jpg', 'image/jpeg', null, true);
    }

    private function como(TalentoColaborador $c, array $permisos = []): User
    {
        $u = User::find($c->user_id);
        if ($permisos) {
            $u->givePermissionTo($permisos);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_el_jefe_sube_de_la_galeria_y_cierra_a_nombre_del_tecnico(): void
    {
        $orden = $this->orden();
        $this->como($this->jefe);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', true);
        $this->getJson("/talento/api/ots/{$orden}")->assertOk()->assertJsonPath('ot.a_nombre_de', true);

        // Una foto que le mandaron hace 5 días por WhatsApp: se acepta, marcada de galería y con su fecha.
        $hace5 = now()->subDays(5)->startOfMinute();
        $media = $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$orden}/evidencia", [
            'foto' => $this->foto(), 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.73, 'lng' => -99.09,
            'origen_captura' => 'galeria', 'captured_at' => $hace5->toIso8601String(),
        ])->assertStatus(201)->json('media_id');
        $m = DB::table('talento_work_order_media')->find($media);
        $this->assertFalse((bool) $m->captured_in_app);
        $this->assertSame($hace5->format('Y-m-d H:i'), Carbon::parse($m->captured_at)->format('Y-m-d H:i'));

        // La orden empezó, pero sigue siendo del técnico y al jefe no le corre el reloj.
        $this->assertSame('InProgress', Task::find($orden)->status);
        $this->assertSame([(int) $this->tecnico->user_id], DB::table('task_user')->where('task_id', $orden)->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, DB::table('talento_orden_tiempos')->where('user_id', $this->jefe->user_id)->count());

        $this->postJson("/talento/api/ots/{$orden}/completar")->assertOk();
        $task = Task::find($orden);
        $this->assertSame('Done', $task->status);
        $this->assertSame((int) $this->jefe->user_id, (int) $task->completed_by);
        $this->assertSame([(int) $this->tecnico->user_id], DB::table('task_user')->where('task_id', $orden)->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertTrue(DB::table('activity_log')->where('subject_id', $orden)->where('description', 'like', '%a nombre de quien la tiene asignada')->exists());
    }

    public function test_el_tecnico_sin_permiso_no_sube_de_la_galeria(): void
    {
        $orden = $this->orden('InProgress');
        $this->como($this->tecnico);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', false);
        $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$orden}/evidencia", [
            'foto' => $this->foto(), 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.73, 'lng' => -99.09, 'origen_captura' => 'galeria',
        ])->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');
        $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$orden}/evidencia", [
            'foto' => $this->foto(), 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.73, 'lng' => -99.09, 'origen_captura' => 'camara',
        ])->assertStatus(201);

        // 9-dic-2026: ni con el permiso de la galería en su rol (así estaba el rol TECNICO en producción).
        $this->como($this->tecnico, ['talento.app.galeria']);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', false);
        $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$orden}/evidencia", [
            'foto' => $this->foto(), 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.73, 'lng' => -99.09, 'origen_captura' => 'galeria',
        ])->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');
    }

    public function test_el_jefe_elimina_desde_la_app_una_orden_abierta_y_el_tecnico_no(): void
    {
        $orden = $this->orden('ToDo', (int) $this->jefe->user_id);

        $this->como($this->tecnico);
        $this->getJson("/talento/api/ots/{$orden}")->assertOk()->assertJsonPath('ot.puede_eliminar', false);
        $this->deleteJson("/talento/api/ots/{$orden}", ['motivo' => 'duplicada'])->assertForbidden();

        $this->como($this->jefe, ['talento.ordenes.eliminar']);
        $ot = $this->getJson("/talento/api/ots/{$orden}")->assertOk()->json('ot');
        $this->assertTrue($ot['puede_eliminar']);
        $this->assertContains('duplicada', array_column($ot['motivos_eliminacion'], 'valor'));
        $this->deleteJson("/talento/api/ots/{$orden}", ['motivo' => 'otro'])->assertStatus(422);
        $this->deleteJson("/talento/api/ots/{$orden}", ['motivo' => 'duplicada'])->assertOk();
        $this->assertSoftDeleted('tasks', ['id' => $orden]);
        $this->assertSame('Duplicada', DB::table('tasks')->where('id', $orden)->value('motivo_eliminacion'));
    }

    public function test_horas_en_ordenes_y_traslados_del_dia_y_la_semana(): void
    {
        Carbon::setTestNow(today()->setTime(18, 0)); // la jornada abierta cuenta hasta «ahora»
        $orden = $this->orden('Done');
        DB::table('tasks')->where('id', $orden)->update(['minutos_reales' => 75, 'validated_at' => now()]);
        $tec = (int) $this->tecnico->user_id;
        $hoy = today()->setTime(9, 0);
        DB::table('talento_attendances')->insert([
            'colaborador_id' => $this->tecnico->id, 'check_in_at' => $hoy, 'check_in_location_source' => 'gps', 'check_out_at' => $hoy->copy()->addHours(8),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_orden_tiempos')->insert([
            'tarea_id' => $orden, 'user_id' => $tec, 'inicio_at' => $hoy->copy()->addMinutes(30), 'fin_at' => $hoy->copy()->addMinutes(105),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_trayectos')->insert([
            'user_id' => $tec, 'colaborador_id' => $this->tecnico->id, 'inicio_at' => $hoy->copy()->addMinutes(105), 'fin_at' => $hoy->copy()->addMinutes(145),
            'fin_motivo' => 'manual', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_calificaciones_trabajo')->insert([
            'tarea_id' => $orden, 'colaborador_id' => $this->tecnico->id, 'calificacion' => 4, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // El técnico ve lo suyo junto a «Iniciar mi día»; los tiempos de todos, no.
        $this->como($this->tecnico);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_tiempos', false);
        $mio = $this->getJson('/talento/api/tiempos/mio')->assertOk()->json();
        $this->assertSame([75, 40, 480], [$mio['hoy']['ordenes_min'], $mio['hoy']['trayectos_min'], $mio['hoy']['jornada_min']]);
        $this->assertSame(75, $mio['semana']['ordenes_min']);
        $this->getJson('/talento/api/tiempos/equipo')->assertForbidden();

        // El jefe: la semana de su gente con eficiencia (estimado contra real) y calidad (estrellas al validar).
        $this->como($this->jefe, ['talento.recorridos.manage']);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_tiempos', true);
        $personas = $this->getJson('/talento/api/tiempos/equipo?desde=' . today()->startOfWeek()->toDateString() . '&hasta=' . today()->toDateString())
            ->assertOk()->json('personas');
        $p = collect($personas)->firstWhere('colaborador_id', $this->tecnico->id);
        $this->assertSame([75, 40], [$p['ordenes_min'], $p['trayectos_min']]);
        $this->assertSame(['ordenes' => 1, 'estimado_min' => 90, 'real_min' => 75, 'reloj_dudoso' => 0], $p['eficiencia']);
        $this->assertEquals(4.0, $p['calidad']['promedio']);
        $this->getJson('/talento/api/tiempos/equipo?desde=2026-01-01&hasta=2026-03-01')->assertStatus(422);
    }

    /** 23-dic-2026: la eficiencia de la semana no cuenta las órdenes con reloj dudoso, con la misma regla que «Puntos». */
    public function test_la_eficiencia_de_la_semana_no_cuenta_el_reloj_dudoso(): void
    {
        Carbon::setTestNow(today()->setTime(18, 0));
        $tec = (int) $this->tecnico->user_id;
        $hoy = today()->setTime(9, 0);
        $bien = $this->orden('Done');
        $dudosa = $this->orden('Done');
        DB::table('tasks')->where('id', $bien)->update(['minutos_reales' => 75, 'validated_at' => now()]);
        // 8 h estimadas y el reloj iniciado 2 min antes de cerrar, como en la copia de prod del 17-dic.
        DB::table('tasks')->where('id', $dudosa)->update(['estimado_minutos' => 480, 'minutos_reales' => 2, 'validated_at' => now()]);
        DB::table('talento_orden_tiempos')->insert([
            ['tarea_id' => $bien, 'user_id' => $tec, 'inicio_at' => $hoy->copy()->addMinutes(30), 'fin_at' => $hoy->copy()->addMinutes(105),
                'created_at' => now(), 'updated_at' => now()],
            ['tarea_id' => $dudosa, 'user_id' => $tec, 'inicio_at' => $hoy->copy()->addMinutes(200), 'fin_at' => $hoy->copy()->addMinutes(202),
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->como($this->jefe, ['talento.recorridos.manage']);
        $personas = $this->getJson('/talento/api/tiempos/equipo?desde=' . today()->startOfWeek()->toDateString() . '&hasta=' . today()->toDateString())
            ->assertOk()->json('personas');
        $p = collect($personas)->firstWhere('colaborador_id', $this->tecnico->id);
        // Sin el filtro serían 2 órdenes, 570 min estimados contra 77 reales: «86 % más rápido».
        $this->assertSame(['ordenes' => 1, 'estimado_min' => 90, 'real_min' => 75, 'reloj_dudoso' => 1], $p['eficiencia']);
        // El tiempo en órdenes sí suma los dos minutos: la persona los trabajó.
        $this->assertSame(77, $p['ordenes_min']);
    }
}
