<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoCourse;
use App\Modules\Addons\Talento\Models\TalentoExam;
use App\Modules\Addons\Talento\Models\TalentoExamQuestion;
use App\Modules\Addons\Talento\Services\CertificationService;
use App\Modules\Addons\Talento\Services\ExamService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Pruebas de ExamService (calificación) y CertificationService (certificación vigente / revocada).
 * Prueban el comportamiento actual, sin cambiarlo. Datos inventados; correr SOLO por nombre (megaisp_test).
 *
 * Nota: el código NO tiene límite de intentos ni vencimiento por fecha; "vigente" = status active y
 * "vencida" = status revoked. Las pruebas fijan ese comportamiento.
 */
class AcademiaServiciosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function colaborador(): TalentoColaborador
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::find(DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $uid, 'type' => 'interno', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /** Curso con examen de 2 preguntas (50 y 50 puntos), mínimo 60. Respuestas correctas: q1=[0], q2=[1,2]. */
    private function cursoConExamen(): array
    {
        $curso = TalentoCourse::create(['title' => 'Curso sintético ' . Str::random(5), 'active' => true]);
        $exam = TalentoExam::create(['course_id' => $curso->id, 'title' => 'Examen', 'passing_score' => 60, 'active' => true]);
        $q1 = TalentoExamQuestion::create([
            'exam_id' => $exam->id, 'question' => 'P1', 'type' => 'single', 'options' => ['a', 'b'],
            'correct_answer' => [0], 'points' => 50, 'order' => 1,
        ]);
        $q2 = TalentoExamQuestion::create([
            'exam_id' => $exam->id, 'question' => 'P2', 'type' => 'multiple', 'options' => ['a', 'b', 'c'],
            'correct_answer' => [1, 2], 'points' => 50, 'order' => 2,
        ]);

        return [$curso, $exam, $q1, $q2];
    }

    private function practica(TalentoCourse $curso, TalentoColaborador $c, string $result): int
    {
        $ev = $this->colaborador();

        return DB::table('talento_practical_evaluations')->insertGetId([
            'course_id' => $curso->id, 'colaborador_id' => $c->id, 'evaluator_id' => $ev->id,
            'result' => $result, 'created_at' => now(),
        ]);
    }

    public function test_examen_aprobado_con_todas_correctas(): void
    {
        [, $exam, $q1, $q2] = $this->cursoConExamen();
        $c = $this->colaborador();

        // El orden de las opciones elegidas no importa (se ordenan antes de comparar).
        $a = app(ExamService::class)->grade($exam->id, $c->id, [$q1->id => [0], $q2->id => [2, 1]]);

        $this->assertSame(100, $a->score);
        $this->assertTrue($a->passed);
        $this->assertNotNull($a->attempted_at);
    }

    public function test_examen_reprobado_por_debajo_del_minimo(): void
    {
        [, $exam, $q1, $q2] = $this->cursoConExamen();
        $c = $this->colaborador();

        // Solo q1 correcta = 50 < 60. q2 parcial (falta una opción) no da puntos.
        $a = app(ExamService::class)->grade($exam->id, $c->id, [$q1->id => [0], $q2->id => [1]]);

        $this->assertSame(50, $a->score);
        $this->assertFalse($a->passed);
    }

    public function test_examen_sin_respuestas_da_cero_y_el_minimo_exacto_aprueba(): void
    {
        [, $exam, $q1, $q2] = $this->cursoConExamen();
        $c = $this->colaborador();
        $svc = app(ExamService::class);

        $this->assertSame(0, $svc->grade($exam->id, $c->id, [])->score);

        $exam->update(['passing_score' => 50]);
        $a = $svc->grade($exam->id, $c->id, [$q1->id => [0]]);
        $this->assertSame(50, $a->score);
        $this->assertTrue($a->passed, 'score igual al mínimo aprueba');
    }

    public function test_no_hay_limite_de_intentos_y_best_passed_devuelve_el_mejor(): void
    {
        [, $exam, $q1, $q2] = $this->cursoConExamen();
        $c = $this->colaborador();
        $svc = app(ExamService::class);

        $this->assertNull($svc->bestPassed($exam->id, $c->id));

        // Cinco intentos reprobados seguidos: el servicio no los limita.
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($svc->grade($exam->id, $c->id, [$q1->id => [0]])->passed);
        }
        $this->assertSame(5, $exam->attempts()->where('colaborador_id', $c->id)->count());
        $this->assertNull($svc->bestPassed($exam->id, $c->id), 'reprobados no cuentan');

        $exam->update(['passing_score' => 50]);
        $svc->grade($exam->id, $c->id, [$q1->id => [0]]);                          // 50 aprobado
        $mejor = $svc->grade($exam->id, $c->id, [$q1->id => [0], $q2->id => [1, 2]]); // 100 aprobado

        $this->assertSame($mejor->id, $svc->bestPassed($exam->id, $c->id)->id);
        $this->assertSame(100, $svc->bestPassed($exam->id, $c->id)->score);
    }

    public function test_certificacion_vigente_requiere_examen_y_practica_aprobados(): void
    {
        [$curso, $exam, $q1, $q2] = $this->cursoConExamen();
        $c = $this->colaborador();
        $svc = app(CertificationService::class);

        $this->assertNull($svc->tryIssue($c->id, $curso->id), 'sin examen');

        $a = app(ExamService::class)->grade($exam->id, $c->id, [$q1->id => [0], $q2->id => [1, 2]]);
        $this->assertNull($svc->tryIssue($c->id, $curso->id), 'examen sin práctica');

        $this->practica($curso, $c, 'rejected');
        $this->assertNull($svc->tryIssue($c->id, $curso->id), 'práctica rechazada');

        $pid = $this->practica($curso, $c, 'approved');
        $cert = $svc->tryIssue($c->id, $curso->id);

        $this->assertNotNull($cert);
        $this->assertSame('active', $cert->status);
        $this->assertSame($a->id, $cert->exam_attempt_id);
        $this->assertSame($pid, $cert->practical_evaluation_id);
        $this->assertSame("Certificado: {$curso->title}", $cert->badge_label);

        // Idempotente: devuelve la misma vigente, no crea otra.
        $this->assertSame($cert->id, $svc->tryIssue($c->id, $curso->id)->id);
        $this->assertSame(1, DB::table('talento_certifications')->where('colaborador_id', $c->id)->count());
    }

    public function test_examen_reprobado_no_certifica_aunque_la_practica_este_aprobada(): void
    {
        [$curso, $exam, $q1] = $this->cursoConExamen();
        $c = $this->colaborador();

        app(ExamService::class)->grade($exam->id, $c->id, [$q1->id => [0]]);
        $this->practica($curso, $c, 'approved');

        $this->assertNull(app(CertificationService::class)->tryIssue($c->id, $curso->id));
    }

    public function test_certificacion_vencida_revocada_no_cuenta_y_no_se_reemite(): void
    {
        [$curso, $exam, $q1, $q2] = $this->cursoConExamen();
        $c = $this->colaborador();
        $svc = app(CertificationService::class);

        app(ExamService::class)->grade($exam->id, $c->id, [$q1->id => [0], $q2->id => [1, 2]]);
        $this->practica($curso, $c, 'approved');
        $cert = $svc->tryIssue($c->id, $curso->id);

        $this->assertSame(1, $svc->progressForColaborador($c->id)['certified_count']);

        $revocada = $svc->revoke($cert);
        $this->assertSame('revoked', $revocada->status);

        $p = $svc->progressForColaborador($c->id);
        $this->assertSame(0, $p['certified_count']);
        $fila = collect($p['courses'])->firstWhere('course_id', $curso->id);
        $this->assertFalse($fila['certified']);
        $this->assertTrue($fila['exam_passed']);
        $this->assertTrue($fila['practical_ok']);

        // La restricción única (colaborador, curso) impide reemitir sobre la revocada: hoy lanza error.
        $this->expectException(QueryException::class);
        $svc->tryIssue($c->id, $curso->id);
    }

    public function test_progreso_cuenta_cursos_vigentes_y_porcentaje(): void
    {
        [$curso] = $this->cursoConExamen();
        $c = $this->colaborador();

        $p = app(CertificationService::class)->progressForColaborador($c->id);

        $fila = collect($p['courses'])->firstWhere('course_id', $curso->id);
        $this->assertNotNull($fila, 'el curso general aparece');
        $this->assertFalse($fila['certified']);
        $this->assertGreaterThanOrEqual(1, $p['total_courses']);
        $this->assertSame(0, $p['certified_count']);
        $this->assertEquals(0, $p['completion_pct']);
    }
}
