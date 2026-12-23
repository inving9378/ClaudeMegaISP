<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\LlamadasAtendidasService;
use App\Modules\Addons\Talento\Services\TalentoWeeklyRuleEvaluationService;
use App\Modules\Addons\Talento\Support\PayWeek;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Talento › Rendimiento de Mostrador contra las reglas de desempeño (21-dic-2026): cada quien medido con la regla de su
 * puesto, contando igual que la regla, con su puntaje y sus estrellas. La central es de mentira (nunca se toca
 * Asterisk). Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class MostradorContraReglaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $penalizacion;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Mostrador', 'SUPERVISOR_MOSTRADOR'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        foreach (['talento.mostrador.view', 'talento.reglas_desempeno.view'] as $permiso) {
            Permission::findOrCreate($permiso, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Viernes. Semana en curso: sáb 5-dic 18:00 → sáb 12-dic 18:00; la pasada: sáb 28-nov 18:00 → sáb 5-dic 18:00.
        Carbon::setTestNow('2026-12-11 12:00:00');
        DB::table('module_registry')->updateOrInsert(['slug' => 'addon-voip'], ['active' => 1] + (DB::table('module_registry')->where('slug', 'addon-voip')->exists() ? [] : ['name' => 'VoIP', 'type' => 'addon']));
        $this->central([]);
        // Lo leído de la central se queda 60 s en memoria del proceso: sin esto, una prueba vería las llamadas de otra.
        (new \ReflectionProperty(LlamadasAtendidasService::class, 'memo'))->setValue(null, []);

        // Solo las reglas de esta prueba.
        TalentoWeeklyRule::query()->update(['active' => false]);
        $this->penalizacion = $this->filaMinima('talento_penalty_types', ['name' => 'Bajo rendimiento prueba', 'amount' => 150, 'active' => 1]);
        TalentoWeeklyRule::create([
            'name' => 'Mostrador llamadas prueba', 'roles' => ['Mostrador'], 'metric_type' => 'llamadas',
            'min_sales' => 3, 'bonus_sales_threshold' => 5, 'bonus_amount' => 300, 'penalty_type_id' => $this->penalizacion, 'active' => true,
        ]);
        TalentoWeeklyRule::create([
            'name' => 'Mostrador pagos prueba', 'roles' => ['Mostrador'], 'metric_type' => 'mostrador', 'base_salary' => 2000,
            'min_sales' => 2, 'bonus_sales_threshold' => 4, 'bonus_amount' => 500, 'penalty_type_id' => $this->penalizacion,
            'bono_atencion' => 250, 'atencion_minima' => 5, 'active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Andamios ─────────────────────────────────────────────────────────────

    /** @param array<int, array<string, mixed>>|null $llamadas null = la central no responde */
    private function central(?array $llamadas): void
    {
        $this->app->instance(HistorialLlamadasService::class, new class($llamadas) extends HistorialLlamadasService {
            public function __construct(private ?array $lista) {}

            public function centralDisponible(): bool
            {
                return $this->lista !== null;
            }

            public function llamadas(Carbon $desde, Carbon $hasta): Collection
            {
                return collect($this->lista)
                    ->filter(fn ($l) => $l['inicio'] >= $desde->toDateTimeString() && $l['inicio'] <= $hasta->toDateTimeString())
                    ->sortByDesc('inicio')->values();
            }
        });
    }

    /** Una llamada de cliente que entró por el grupo y contestó $quien (lo que cuenta la regla de llamadas). */
    private function llamada(User $quien, string $inicio, array $c = []): array
    {
        static $n = 0;

        return $c + [
            'id' => 'r' . ++$n, 'inicio' => $inicio, 'fin' => Carbon::parse($inicio)->addMinute()->toDateTimeString(),
            'direccion' => 'entrante', 'estado' => 'contestada', 'numero' => '5511112222', 'extension' => '1001',
            'segundos' => 60, 'espera' => 10, 'grabacion' => null, 'mensaje' => false, 'grupo_id' => 1,
            'trabajador_id' => $quien->id, 'trabajador' => null, 'timbro_a_ids' => [], 'cliente_id' => null, 'cliente' => null,
        ];
    }

    private function usuario(array $roles): User
    {
        $u = User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $roles && $u->assignRole($roles);

        return $u;
    }

    private function conFicha(array $roles): array
    {
        $u = $this->usuario($roles);
        $ficha = TalentoColaborador::find(DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $u->id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]));

        return [$u, $ficha];
    }

    private function pago(User $u, string $cuando): void
    {
        $this->filaMinima('payments', ['add_by' => $u->id, 'amount' => 100, 'created_at' => $cuando, 'updated_at' => $cuando]);
    }

    private function encuesta(TalentoColaborador $ficha, int $nota, string $cuando): void
    {
        TalentoEncuestaAtencion::create([
            'ticket_id' => random_int(900000000, 999999999), 'canal' => 'llamada', 'token' => Str::random(48),
            'colaborador_id' => $ficha->id, 'estado' => TalentoEncuestaAtencion::RESPONDIDA, 'calificacion' => $nota,
            'resuelto' => 'si', 'respondida_at' => $cuando,
        ]);
    }

    private function quienMira(array $permisos = ['talento.mostrador.view']): User
    {
        $u = $this->usuario([]);
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function reglaDe(string $consulta, User $u): ?array
    {
        return collect($this->getJson('/talento/api/mostrador?' . $consulta)->assertOk()->json('personas'))->firstWhere('user_id', $u->id)['regla'] ?? null;
    }

    private static function meta(array $regla, string $metrica): ?array
    {
        return collect($regla['metas'])->firstWhere('metrica', $metrica);
    }

    // ── Pruebas ──────────────────────────────────────────────────────────────

    public function test_la_semana_en_curso_cuenta_igual_que_la_regla_y_da_su_puntaje(): void
    {
        [$ana, $fichaAna] = $this->conFicha(['Mostrador']);
        [$beto] = $this->conFicha(['SUPERVISOR_MOSTRADOR']);   // sale en la lista, pero ninguna regla es de su puesto
        $this->central([
            $this->llamada($ana, '2026-12-05 18:00:00'),                       // el corte exacto: es de la semana pasada
            $this->llamada($ana, '2026-12-05 18:00:01'),
            $this->llamada($ana, '2026-12-08 10:00:00'),
            $this->llamada($ana, '2026-12-09 10:00:00'),
            $this->llamada($ana, '2026-12-10 10:00:00'),
            $this->llamada($ana, '2026-12-10 11:00:00', ['grupo_id' => null]),  // directa a su extensión: la regla no la cuenta
            $this->llamada($beto, '2026-12-09 10:00:00'),
        ]);
        $this->pago($ana, '2026-12-05 17:59:59');                               // semana pasada
        $this->pago($ana, '2026-12-09 10:00:00');
        $this->encuesta($fichaAna, 3, '2026-12-09 12:00:00');
        $this->encuesta($fichaAna, 3, '2026-12-10 12:00:00');

        $this->actingAs($this->quienMira());
        $regla = $this->reglaDe('periodo=semana', $ana);

        // Lo mismo que cuenta la regla para el aviso del jueves y el cierre del sábado.
        $avance = collect(app(TalentoWeeklyRuleEvaluationService::class)->avanceEnCurso($fichaAna))->keyBy('metrica');
        $llamadas = self::meta($regla, 'llamadas');
        $pagos    = self::meta($regla, 'mostrador');
        $this->assertSame([4, 1], [$llamadas['actual'], $pagos['actual']]);
        $this->assertSame([$avance['llamadas']['actual'], $avance['mostrador']['actual']], [$llamadas['actual'], $pagos['actual']]);

        $this->assertTrue($regla['tiene']);
        $this->assertSame(['Mostrador llamadas prueba', 'Mostrador pagos prueba'], $regla['nombres']);
        $this->assertSame(['cumple', 3, 3, 5], [$llamadas['estado'], $llamadas['minimo'], $llamadas['esperado'], $llamadas['bono_desde']]);
        $this->assertEquals([1, 300, 150], [$llamadas['pct'], $llamadas['bono'], $llamadas['penalizacion']['monto']]);
        $this->assertSame('debajo', $pagos['estado']);
        $this->assertEquals(0.5, $pagos['pct']);
        $this->assertNull($pagos['resultado'], 'La semana en curso todavía no se evalúa.');

        // Atención: el bono de la regla de su sueldo, con su mínimo.
        $this->assertSame('debajo', $regla['atencion']['estado']);
        $this->assertEquals([3, 5, 0.6, 250, 2], [$regla['atencion']['promedio'], $regla['atencion']['minimo'], $regla['atencion']['pct'], $regla['atencion']['bono'], $regla['atencion']['encuestas']]);

        // Puntaje: promedio de qué tanto llega a cada mínimo (1, 0.5 y 0.6) → 70 de 100, 3.5 estrellas.
        $this->assertSame(70, $regla['puntaje']);
        $this->assertEquals(3.5, $regla['estrellas']);

        // Quien no tiene regla no tiene puntaje ni estrellas.
        $this->assertSame(['tiene' => false, 'nombres' => [], 'metas' => [], 'atencion' => null, 'puntaje' => null, 'estrellas' => null], $this->reglaDe('periodo=semana', $beto));
    }

    public function test_al_llegar_al_bono_lo_dice_y_sin_central_no_inventa(): void
    {
        [$ana] = $this->conFicha(['Mostrador']);
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'] as $dia) {
            $this->pago($ana, "$dia 10:00:00");
        }
        $this->central(null);
        $this->actingAs($this->quienMira());
        $regla = $this->reglaDe('periodo=semana', $ana);

        $this->assertSame('bono', self::meta($regla, 'mostrador')['estado']);
        $llamadas = self::meta($regla, 'llamadas');
        $this->assertSame(['sin_dato', null, null], [$llamadas['estado'], $llamadas['actual'], $llamadas['pct']]);
        // Sin llamadas que medir ni encuestas, el puntaje sale solo de los pagos.
        $this->assertSame('sin_encuestas', $regla['atencion']['estado']);
        $this->assertSame(100, $regla['puntaje']);
        $this->assertEquals(5, $regla['estrellas']);
    }

    public function test_la_semana_pasada_trae_lo_que_decidio_el_cierre(): void
    {
        [$ana, $fichaAna] = $this->conFicha(['Mostrador']);
        $this->central(array_map(fn ($h) => $this->llamada($ana, "2026-12-02 $h:00:00"), ['09', '10', '11', '12', '13', '14']));
        $this->pago($ana, '2026-12-02 10:00:00');
        app(TalentoWeeklyRuleEvaluationService::class)->evaluateColaborador($fichaAna, PayWeek::lastCompleted());
        $this->pago($ana, '2026-12-03 10:00:00');   // capturado con fecha de esa semana después del cierre

        $this->actingAs($this->quienMira());
        $regla = $this->reglaDe('periodo=semana_anterior', $ana);
        $llamadas = self::meta($regla, 'llamadas');
        $pagos    = self::meta($regla, 'mostrador');

        $this->assertSame(['bonus', 6, 6], [$llamadas['resultado'], $llamadas['contadas'], $llamadas['actual']]);
        // El cierre contó 1 y hoy van 2: se ven los dos, manda lo que decidió el cierre.
        $this->assertSame(['penalty_pending', 1, 2], [$pagos['resultado'], $pagos['contadas'], $pagos['actual']]);
        // El dinero es el que dejó el cierre, aunque la regla cambie después.
        TalentoWeeklyRule::where('name', 'Mostrador llamadas prueba')->update(['bonus_amount' => 999]);
        $llamadas = self::meta($this->reglaDe('periodo=semana_anterior', $ana), 'llamadas');
        $this->assertEquals([300, null, 999], [$llamadas['cierre']['bono'], $llamadas['cierre']['descuento'], $llamadas['bono']]);
        $this->assertEquals(['bono' => null, 'descuento' => 150], $pagos['cierre']);

        // En el detalle de la persona, sus semanas con la regla.
        $semanas = $this->getJson("/talento/api/mostrador/{$ana->id}?periodo=semana_anterior")->assertOk()->json('semanas');
        $this->assertCount(1, $semanas);
        $this->assertSame(['2026-11-28', '2026-12-05'], [$semanas[0]['desde'], $semanas[0]['hasta']]);
        $porMetrica = collect($semanas[0]['resultados'])->keyBy('metrica');
        $this->assertSame(['bonus', 6], [$porMetrica['llamadas']['resultado'], $porMetrica['llamadas']['contadas']]);
        $this->assertEquals([300, 150], [$porMetrica['llamadas']['bono'], $porMetrica['mostrador']['descuento']]);
        $this->assertSame('penalty_pending', $porMetrica['mostrador']['resultado']);
    }

    public function test_un_rango_va_al_ritmo_del_minimo_y_resume_las_semanas_cerradas(): void
    {
        [$ana, $fichaAna] = $this->conFicha(['Mostrador']);
        $llamadas = array_map(fn ($h) => $this->llamada($ana, "2026-12-02 $h:00:00"), ['09', '10', '11', '12', '13', '14']);
        $llamadas[] = $this->llamada($ana, '2026-12-09 10:00:00');
        $this->central($llamadas);
        $this->pago($ana, '2026-12-09 10:00:00');
        $servicio = app(TalentoWeeklyRuleEvaluationService::class);
        $servicio->evaluateColaborador($fichaAna, PayWeek::boundsFor(\Carbon\Carbon::parse('2026-11-25 12:00:00')));   // nada: penalización
        $servicio->evaluateColaborador($fichaAna, PayWeek::lastCompleted());                                          // 6 llamadas: bono

        $this->actingAs($this->quienMira());
        // Del 28-nov a hoy (11-dic, 12:00): 13.5 días → 14 → al ritmo de 3 por semana le tocan 6, y de 2 pagos, 4.
        $regla = $this->reglaDe('periodo=rango&desde=2026-11-28&hasta=2026-12-11', $ana);
        $llamadasMeta = self::meta($regla, 'llamadas');
        $pagos        = self::meta($regla, 'mostrador');

        $this->assertSame([7, 6, 'cumple'], [$llamadasMeta['actual'], $llamadasMeta['esperado'], $llamadasMeta['estado']], 'En un rango no se habla de bono.');
        $this->assertSame([1, 4, 'debajo'], [$pagos['actual'], $pagos['esperado'], $pagos['estado']]);
        $this->assertEquals(0.25, $pagos['pct']);
        $this->assertSame(['evaluadas' => 2, 'cumplio' => 1, 'bono' => 1, 'penalizacion' => 1], $llamadasMeta['semanas']);
        $this->assertSame(['evaluadas' => 2, 'cumplio' => 0, 'bono' => 0, 'penalizacion' => 2], $pagos['semanas']);
        $this->assertNull($llamadasMeta['resultado']);
    }

    public function test_el_boton_a_reglas_solo_con_su_permiso(): void
    {
        $this->actingAs($this->quienMira());
        $this->getJson('/talento/api/mostrador')->assertOk()->assertJsonPath('puede_reglas', false);

        $this->actingAs($this->quienMira(['talento.mostrador.view', 'talento.reglas_desempeno.view']));
        $this->getJson('/talento/api/mostrador')->assertOk()->assertJsonPath('puede_reglas', true);
    }

    private function filaMinima(string $tabla, array $extra = []): int
    {
        $fila = [];
        foreach (Schema::getColumns($tabla) as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment']) {
                $t = $c['type_name'];
                $fila[$c['name']] = str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'double')
                    ? 0 : (in_array($t, ['datetime', 'timestamp', 'date'], true) ? now() : 'x');
            }
        }
        Schema::disableForeignKeyConstraints();
        $id = DB::table($tabla)->insertGetId($extra + $fila);
        Schema::enableForeignKeyConstraints();

        return $id;
    }
}
