<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Services\LlamadasAtendidasService;
use App\Modules\Addons\Talento\Services\RendimientoMostradorService;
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
 * Talento › Rendimiento de Mostrador (21-dic-2026): lo que hizo cada quien, con las mismas cuentas que VoIP, «Mi
 * dinero» y las encuestas. La central es de mentira (nunca se toca Asterisk). Datos sintéticos; correr SOLO por
 * nombre (megaisp_test, transacción que se deshace).
 */
class RendimientoMostradorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private Carbon $dia;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Mostrador', 'SUPERVISOR_MOSTRADOR', 'Vendedor'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        foreach (['talento.mostrador.view', 'voip.grabaciones.escuchar'] as $permiso) {
            Permission::findOrCreate($permiso, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->dia = Carbon::parse('2026-12-09 10:00:00');   // miércoles, lejos de los cortes de semana
        Carbon::setTestNow('2026-12-11 12:00:00');
        $this->central([]);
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

    private function llamada(array $c = []): array
    {
        static $n = 0;
        $inicio = $c['inicio'] ?? $this->dia->toDateTimeString();
        $seg    = $c['segundos'] ?? 60;

        return $c + [
            'id' => 'l' . ++$n, 'inicio' => $inicio, 'fin' => Carbon::parse($inicio)->addSeconds($seg)->toDateTimeString(),
            'direccion' => 'entrante', 'estado' => 'contestada', 'numero' => '5511112222', 'extension' => '1001',
            'segundos' => $seg, 'espera' => 10, 'grabacion' => '1700000000.' . $n, 'mensaje' => false, 'grupo_id' => 1,
            'trabajador_id' => null, 'trabajador' => null, 'timbro_a_ids' => [], 'cliente_id' => null, 'cliente' => null,
        ];
    }

    private function usuario(array $roles = [], array $extra = []): User
    {
        $u = User::find(DB::table('users')->insertGetId($extra + [
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $roles && $u->assignRole($roles);

        return $u;
    }

    private function ficha(User $u, string $status = 'active'): int
    {
        return DB::table('talento_colaboradores')->insertGetId(['user_id' => $u->id, 'type' => 'interno', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function deMostrador(array $extra = []): User
    {
        $u = $this->usuario(['Mostrador'], $extra);
        $this->ficha($u);

        return $u;
    }

    private function pago(User $u, float $monto, ?Carbon $cuando = null, array $extra = []): void
    {
        $this->filaMinima('payments', $extra + ['add_by' => $u->id, 'amount' => $monto, 'created_at' => $cuando ?? $this->dia, 'updated_at' => $this->dia]);
    }

    private function ticket(User $u, array $extra = []): void
    {
        $this->filaMinima('tickets', $extra + [
            'topic' => 'Sin internet', 'customer_lead' => 1, 'reporter_id' => $u->id, 'reporter_type' => 'Mostrador',
            'estado' => 'Nuevo', 'created_at' => $this->dia, 'updated_at' => $this->dia,
        ]);
    }

    private function resumen(string $desde = '2026-12-09', string $hasta = '2026-12-09'): array
    {
        return app(RendimientoMostradorService::class)->resumen(Carbon::parse($desde)->startOfDay(), Carbon::parse($hasta)->endOfDay());
    }

    private function fila(array $resumen, User $u): ?array
    {
        return collect($resumen['personas'])->firstWhere('user_id', $u->id);
    }

    private function quienMira(array $permisos = ['talento.mostrador.view']): User
    {
        $u = $this->usuario();
        $permisos && $u->givePermissionTo($permisos);

        return $u;
    }

    // ── Pruebas ──────────────────────────────────────────────────────────────

    public function test_cada_quien_con_sus_llamadas_pagos_tickets_y_calificacion(): void
    {
        $ana  = $this->deMostrador();
        $beto = $this->deMostrador();
        $this->central([
            $this->llamada(['trabajador_id' => $ana->id, 'segundos' => 60, 'espera' => 10]),
            $this->llamada(['trabajador_id' => $ana->id, 'segundos' => 120, 'espera' => 20]),
            $this->llamada(['trabajador_id' => $beto->id]),
            $this->llamada(['estado' => 'no_atendida', 'segundos' => 0, 'timbro_a_ids' => [$ana->id, $beto->id]]),
            $this->llamada(['direccion' => 'saliente', 'trabajador_id' => $ana->id, 'segundos' => 30, 'espera' => null]),
            $this->llamada(['direccion' => 'interna', 'trabajador_id' => $ana->id]),
            $this->llamada(['direccion' => 'campana', 'trabajador_id' => $ana->id]),
            $this->llamada(['estado' => 'asistente']),
            $this->llamada(['trabajador_id' => $ana->id, 'inicio' => '2026-12-08 23:59:59']),   // otro día
        ]);
        $this->pago($ana, 500);
        $this->pago($ana, 250.50);
        $this->pago($ana, 900, null, ['deleted_at' => now()]);                       // borrado
        $this->pago($ana, 100, Carbon::parse('2026-12-08 10:00:00'));                // otro día
        $this->ticket($beto);
        $this->ticket($beto, ['reporter_type' => 'portal_client']);                  // lo levantó el cliente
        $this->ticket($beto, ['estado' => 'Reciclado']);
        $this->ticket($beto, ['customer_lead' => null]);                             // no es de un cliente
        foreach ([5, 4] as $nota) {
            TalentoEncuestaAtencion::create([
                'ticket_id' => random_int(900000000, 999999999), 'canal' => 'llamada', 'token' => Str::random(48),
                'colaborador_id' => DB::table('talento_colaboradores')->where('user_id', $beto->id)->value('id'),
                'estado' => TalentoEncuestaAtencion::RESPONDIDA, 'calificacion' => $nota, 'resuelto' => 'si', 'respondida_at' => $this->dia,
            ]);
        }

        $r = $this->resumen();
        $a = $this->fila($r, $ana);
        $b = $this->fila($r, $beto);

        $this->assertSame([2, 1, 1, 210, 90, 15], [$a['contestadas'], $a['perdidas'], $a['salientes'], $a['segundos_total'], $a['segundos_prom'], $a['espera_prom']]);
        $this->assertSame([2, 750.5, 0, null], [$a['pagos'], $a['monto'], $a['tickets'], $a['calificacion']]);
        $this->assertSame([1, 1, 0, 1, 4.5, 2], [$b['contestadas'], $b['perdidas'], $b['pagos'], $b['tickets'], $b['calificacion'], $b['encuestas']]);
        $this->assertTrue($a['es_mostrador']);
        // Los totales de la central, y quien más contestó primero.
        $this->assertSame([5, 3, 1, 1], [$r['llamadas']['entrantes'], $r['llamadas']['contestadas'], $r['llamadas']['no_atendidas'], $r['llamadas']['asistente']]);
        $propias = array_values(array_filter(array_column($r['personas'], 'user_id'), fn ($id) => in_array($id, [$ana->id, $beto->id], true)));
        $this->assertSame([$ana->id, $beto->id], $propias);
    }

    public function test_los_puntos_son_los_mismos_que_paga_la_semana(): void
    {
        DB::table('module_registry')->updateOrInsert(['slug' => 'addon-voip'], ['active' => 1] + (DB::table('module_registry')->where('slug', 'addon-voip')->exists() ? [] : ['name' => 'VoIP', 'type' => 'addon']));
        DB::table('settings')->where('key', LlamadasAtendidasService::SETTING)->delete();
        app(LlamadasAtendidasService::class)->guardarPuntos(2.5, 'prueba');            // vale desde «ahora» (11-dic)
        $ana = $this->deMostrador();
        $this->central([
            $this->llamada(['trabajador_id' => $ana->id]),                              // 1 punto: antes del cambio
            $this->llamada(['trabajador_id' => $ana->id, 'inicio' => '2026-12-11 12:30:00']),   // 2.5
            $this->llamada(['trabajador_id' => $ana->id, 'grupo_id' => null]),          // directa a su extensión: no da puntos
        ]);
        $w = PayWeek::current(\Carbon\Carbon::parse('2026-12-11 13:00:00'));

        $fila = $this->fila(app(RendimientoMostradorService::class)->resumen(Carbon::parse($w['start_instant']), Carbon::parse($w['end_instant'])), $ana);
        $pago = app(LlamadasAtendidasService::class)->deColaborador($fila['colaborador_id'], $w);

        $this->assertSame([3, 3.5], [$fila['contestadas'], $fila['puntos']]);
        $this->assertSame($pago['puntos'], $fila['puntos']);
    }

    public function test_quienes_salen(): void
    {
        $sinNada    = $this->deMostrador();
        $supervisor = $this->usuario(['SUPERVISOR_MOSTRADOR']);
        $this->ficha($supervisor);
        $demo       = $this->deMostrador(['login_user' => 'demo_' . Str::random(6)]);
        $baja       = $this->usuario(['Mostrador']);
        $this->ficha($baja, 'inactive');
        $vendedor   = $this->usuario(['Vendedor']);
        $otro       = $this->usuario(['Vendedor']);
        $this->central([
            $this->llamada(['trabajador_id' => $vendedor->id]),
            $this->llamada(['trabajador_id' => null, 'extension' => '1002']),
        ]);

        $r = $this->resumen();

        $this->assertSame(0, $this->fila($r, $sinNada)['contestadas'], 'De Mostrador sale aunque no haya hecho nada.');
        $this->assertNotNull($this->fila($r, $supervisor));
        $this->assertNull($this->fila($r, $demo));
        $this->assertNull($this->fila($r, $baja));
        $this->assertNull($this->fila($r, $otro));
        $this->assertFalse($this->fila($r, $vendedor)['es_mostrador'], 'Contestó sin ser de Mostrador: aparte.');
        $this->assertSame(0, $r['equipo']['contestadas']);
        $this->assertSame(['llamadas' => 1, 'extensiones' => ['1002']], $r['sin_dueno']);
    }

    public function test_sin_central_no_dice_cero_llamadas(): void
    {
        $ana = $this->deMostrador();
        $this->pago($ana, 300);
        $this->central(null);

        $r = $this->resumen();
        $this->assertFalse($r['central']);
        $this->assertNull($r['llamadas']);
        $fila = $this->fila($r, $ana);
        $this->assertSame([null, null, null, 1, 300.0], [$fila['contestadas'], $fila['perdidas'], $fila['puntos'], $fila['pagos'], $fila['monto']]);

        $this->actingAs($this->quienMira())->getJson("/talento/api/mostrador/{$ana->id}?periodo=rango&desde=2026-12-09&hasta=2026-12-09")
            ->assertOk()->assertJsonPath('central', false)->assertJsonPath('dias.0.contestadas', null)->assertJsonPath('dias.0.pagos', 1);
    }

    public function test_el_detalle_cuadra_con_la_fila_y_se_filtra(): void
    {
        $ana  = $this->deMostrador();
        $beto = $this->deMostrador();
        $llamadas = [
            $this->llamada(['estado' => 'no_atendida', 'segundos' => 0, 'timbro_a_ids' => [$ana->id]]),
            $this->llamada(['direccion' => 'saliente', 'trabajador_id' => $ana->id, 'segundos' => 40]),
            $this->llamada(['trabajador_id' => $beto->id]),
            $this->llamada(['direccion' => 'interna', 'trabajador_id' => $ana->id]),
        ];
        for ($i = 0; $i < 30; $i++) {
            $llamadas[] = $this->llamada(['trabajador_id' => $ana->id, 'inicio' => $this->dia->copy()->addDay()->addMinutes($i)->toDateTimeString()]);
        }
        $this->central($llamadas);
        $this->pago($ana, 80);
        $this->ticket($ana);
        $rango = 'periodo=rango&desde=2026-12-08&hasta=2026-12-10';

        $this->actingAs($this->quienMira());
        $todas = $this->getJson("/talento/api/mostrador/{$ana->id}?{$rango}")->assertOk();
        $this->assertSame([32, 1, 2, 25], [$todas->json('total'), $todas->json('pagina'), $todas->json('paginas'), count($todas->json('llamadas'))]);
        $this->assertCount(7, $this->getJson("/talento/api/mostrador/{$ana->id}?{$rango}&pagina=2")->json('llamadas'));
        $this->assertSame(2, $this->getJson("/talento/api/mostrador/{$ana->id}?{$rango}&pagina=99")->json('pagina'), 'Una página que ya no existe lleva a la última.');
        $this->assertSame(1, $this->getJson("/talento/api/mostrador/{$ana->id}?{$rango}&pagina=")->json('pagina'));
        $this->assertSame(1, $this->getJson("/talento/api/mostrador/{$ana->id}?{$rango}&cuales=perdidas")->json('total'));

        // Quien no sale en la lista no tiene detalle, aunque tenga pagos.
        $ajeno = $this->usuario(['Vendedor']);
        $this->pago($ajeno, 999);
        $this->getJson("/talento/api/mostrador/{$ajeno->id}?{$rango}")->assertNotFound();

        $fila = $this->fila($this->resumen('2026-12-08', '2026-12-10'), $ana);
        $dias = collect($todas->json('dias'));
        $this->assertSame(['2026-12-08', '2026-12-09', '2026-12-10'], $dias->pluck('fecha')->all());
        foreach (['contestadas', 'perdidas', 'salientes', 'pagos', 'tickets'] as $campo) {
            $this->assertSame($fila[$campo], $dias->sum($campo), $campo);
        }
        $this->assertSame($fila['segundos_total'], $dias->sum('segundos'));
    }

    /** 28-dic: en su historial, cada llamada con lo que marcó el cliente en la campaña «Calificación de atención». */
    public function test_cada_llamada_con_la_calificacion_del_cliente(): void
    {
        $ana     = $this->deMostrador();
        $cliente = ['trabajador_id' => $ana->id, 'cliente_id' => 7, 'cliente' => 'Sintético'];
        $hora    = fn (int $h) => ['inicio' => $this->dia->copy()->setTime($h, 0)->toDateTimeString()];
        $this->central([
            $this->llamada(['id' => 'cal.1'] + $hora(9) + $cliente),
            $this->llamada(['id' => 'cal.2'] + $hora(10) + $cliente),
            $this->llamada(['id' => 'cal.3'] + $hora(11) + $cliente),
            $this->llamada(['id' => 'cal.4'] + $hora(12) + $cliente),
            $this->llamada(['id' => 'cal.5'] + $hora(13) + ['trabajador_id' => $ana->id]),                                             // no es cliente
            $this->llamada(['id' => 'cal.6', 'direccion' => 'saliente'] + $hora(14) + $cliente),
            $this->llamada(['id' => 'cal.7', 'estado' => 'no_atendida', 'segundos' => 0, 'timbro_a_ids' => [$ana->id], 'cliente_id' => 7] + $hora(15)),
            $this->llamada(['id' => 'cal.8', 'grupo_id' => null] + $hora(16) + $cliente),                                             // directo a su extensión
        ]);
        $ficha = DB::table('talento_colaboradores')->where('user_id', $ana->id)->value('id');
        foreach (['cal.1' => ['respondida', 4], 'cal.2' => ['sin_respuesta', null], 'cal.3' => ['pendiente', null]] as $id => [$estado, $valor]) {
            TalentoEncuestaAtencion::create([
                'llamada_id' => $id, 'atendida_at' => $this->dia, 'colaborador_id' => $ficha, 'canal' => TalentoEncuestaAtencion::AUTOMATICA,
                'telefono' => '5511112222', 'token' => Str::random(48), 'estado' => $estado, 'calificacion' => $valor,
                'respondida_at' => $valor ? $this->dia : null, 'intentos_llamada' => $estado === 'pendiente' ? 0 : 2,
            ]);
        }
        $url = "/talento/api/mostrador/{$ana->id}?periodo=rango&desde=2026-12-09&hasta=2026-12-09";

        $this->actingAs($this->quienMira());
        $r = $this->getJson($url)->assertOk();
        $notas = collect($r->json('llamadas'))->pluck('calificacion', 'id');
        $this->assertSame(['estado' => 'calificada', 'valor' => 4, 'intentos' => 2], $notas['cal.1']);
        $this->assertSame(['estado' => 'sin_respuesta', 'valor' => null, 'intentos' => 2], $notas['cal.2']);
        $this->assertSame('por_llamar', $notas['cal.3']['estado']);
        $this->assertSame('sin_calificar', $notas['cal.4']['estado']);
        foreach (['cal.5', 'cal.6', 'cal.7', 'cal.8'] as $id) {
            $this->assertSame(['estado' => 'no_aplica', 'valor' => null, 'intentos' => 0], $notas[$id], $id);
        }

        // «Calificadas»: solo las que tienen nota, y las páginas cuentan solo esas.
        $solo = $this->getJson("{$url}&cuales=calificadas")->assertOk();
        $this->assertSame([1, 1, ['cal.1']], [$solo->json('total'), $solo->json('paginas'), collect($solo->json('llamadas'))->pluck('id')->all()]);
        $this->getJson("{$url}&cuales=otra")->assertStatus(422);

        // La de una compañera no trae las notas de Ana, y sin central no truena.
        $beto = $this->deMostrador();
        $this->assertSame(0, $this->getJson(str_replace("/{$ana->id}?", "/{$beto->id}?", $url) . '&cuales=calificadas')->assertOk()->json('total'));
        $this->central(null);
        $this->assertSame(0, $this->getJson("{$url}&cuales=calificadas")->assertOk()->json('total'));
    }

    public function test_permisos_y_grabaciones(): void
    {
        $ana = $this->deMostrador();
        $this->central([$this->llamada(['trabajador_id' => $ana->id])]);
        $url = "/talento/api/mostrador/{$ana->id}?periodo=rango&desde=2026-12-09&hasta=2026-12-09";

        // Ni siquiera alguien de Mostrador ve lo de sus compañeros sin el permiso.
        $this->actingAs($ana);
        $this->getJson('/talento/api/mostrador')->assertForbidden();
        $this->getJson($url)->assertForbidden();
        // Una página sin permiso regresa al inicio (CheckRoutePermission), igual que las demás de Talento.
        $this->assertSame($this->get('/talento/encuestas')->headers->get('Location'), $this->get('/talento/mostrador')->assertRedirect()->headers->get('Location'));

        $this->actingAs($this->quienMira());
        $this->getJson('/talento/api/mostrador')->assertOk()->assertJsonPath('periodo.clave', 'semana');
        $this->getJson($url)->assertJsonPath('llamadas.0.grabada', true)->assertJsonPath('llamadas.0.grabacion', null);

        $this->actingAs($this->quienMira(['talento.mostrador.view', 'voip.grabaciones.escuchar']));
        $this->assertNotNull($this->getJson($url)->json('llamadas.0.grabacion'));
    }

    public function test_el_menu_de_talento_lleva_a_la_pantalla_solo_con_permiso(): void
    {
        // El lateral no sale de module.json: Talento tiene su propia plantilla con los enlaces a mano.
        $menu = fn (User $u) => $this->actingAs($u) ? view('module-sidebar.talento', ['item' => (object) ['sidebar_label' => 'Talento']])->render() : '';

        $this->assertStringContainsString('/talento/mostrador"', $menu($this->quienMira()));
        $this->assertStringNotContainsString('/talento/mostrador"', $menu($this->quienMira([])));
    }

    public function test_una_persona_que_no_existe_es_404(): void
    {
        $this->actingAs($this->quienMira());
        foreach (['999999999', '99999999999999999999999'] as $id) {
            $this->getJson("/talento/api/mostrador/{$id}")->assertNotFound();
        }
    }

    public function test_periodos(): void
    {
        $this->actingAs($this->quienMira());
        $w = PayWeek::current();
        $this->getJson('/talento/api/mostrador?periodo=semana')->assertOk()
            ->assertJsonPath('periodo.desde', $w['start_instant']->toDateTimeString())
            ->assertJsonPath('periodo.hasta', $w['end_instant']->toDateTimeString());
        $this->assertSame(PayWeek::lastCompleted()['end_instant']->toDateTimeString(), $this->getJson('/talento/api/mostrador?periodo=semana_anterior')->json('periodo.hasta'));
        // La semana en curso no pinta en cero los días que no han llegado (hoy es 11-dic).
        $this->assertSame('2026-12-11', collect($this->getJson('/talento/api/mostrador?periodo=semana')->json('por_dia'))->last()['fecha']);

        $this->getJson('/talento/api/mostrador?periodo=rango&desde=2026-09-09&hasta=2026-12-10')->assertOk();                  // 93 días
        $this->getJson('/talento/api/mostrador?periodo=rango&desde=2026-09-08&hasta=2026-12-10')->assertStatus(422);
        $this->getJson('/talento/api/mostrador?periodo=rango&desde=2026-12-10&hasta=2026-12-09')->assertStatus(422);
        $this->getJson('/talento/api/mostrador?periodo=rango')->assertStatus(422);
        $this->getJson('/talento/api/mostrador?periodo=rango&desde=ayer&hasta=hoy')->assertStatus(422);
    }

    public function test_compara_con_el_tramo_anterior_hasta_la_misma_hora(): void
    {
        $ana  = $this->deMostrador();
        $otro = $this->usuario(['Vendedor']);
        $de   = fn (string $cuando, User $u) => $this->llamada(['inicio' => $cuando, 'trabajador_id' => $u->id, 'segundos' => 30]);
        // Hoy es 11-dic a las 12:00. Ayer: una antes de esa hora (cuenta), una después (todavía no toca) y una de otra persona.
        $this->central([$de('2026-12-11 09:00:00', $ana), $de('2026-12-10 11:00:00', $ana), $de('2026-12-10 13:00:00', $ana), $de('2026-12-10 11:30:00', $otro)]);
        $this->pago($ana, 100, Carbon::parse('2026-12-10 11:00:00'));
        $this->pago($ana, 900, Carbon::parse('2026-12-10 13:00:00'));
        $this->actingAs($this->quienMira());

        $hoy = 'periodo=rango&desde=2026-12-11&hasta=2026-12-11';
        $this->getJson("/talento/api/mostrador?{$hoy}")->assertOk()
            ->assertJsonPath('por_dia.0.contestadas', 1)->assertJsonPath('por_dia.0.mostrador', 1);
        $this->getJson("/talento/api/mostrador?{$hoy}&comparar=1")->assertOk()
            ->assertJsonPath('desde', '2026-12-10 00:00:00')->assertJsonPath('hasta', '2026-12-10 12:00:00')
            ->assertJsonPath('llamadas.entrantes', 2)->assertJsonPath('equipo.contestadas', 1)
            ->assertJsonPath('equipo.segundos', 30)->assertJsonPath('equipo.monto', 100);
        // Un rango ya terminado se compara completo; la semana de pago, con la anterior.
        $this->getJson('/talento/api/mostrador?periodo=rango&desde=2026-12-07&hasta=2026-12-09&comparar=1')->assertOk()
            ->assertJsonPath('desde', '2026-12-04 00:00:00')->assertJsonPath('hasta', '2026-12-06 23:59:59');
        $w = PayWeek::lastCompleted();
        $this->getJson('/talento/api/mostrador?periodo=semana_anterior&comparar=1')->assertOk()
            ->assertJsonPath('desde', $w['start_instant']->copy()->subDays(7)->toDateTimeString())
            ->assertJsonPath('hasta', $w['end_instant']->copy()->subDays(7)->toDateTimeString());
        $this->actingAs($ana)->getJson("/talento/api/mostrador?{$hoy}&comparar=1")->assertForbidden();
    }

    public function test_por_hora_solo_cuenta_entrantes_con_resultado(): void
    {
        $horas = RendimientoMostradorService::porHora(collect([
            $this->llamada(['inicio' => '2026-12-09 09:59:59', 'trabajador_id' => 7]),
            $this->llamada(['inicio' => '2026-12-09 09:10:00', 'trabajador_id' => 8]),
            $this->llamada(['inicio' => '2026-12-09 10:00:00', 'estado' => 'no_atendida']),
            $this->llamada(['inicio' => '2026-12-09 10:30:00', 'estado' => 'asistente']),
        ]), [7]);
        $this->assertCount(24, $horas);
        $this->assertSame(['hora' => 9, 'contestadas' => 2, 'mostrador' => 1, 'asistente' => 0, 'no_atendidas' => 0], $horas[9]);
        $this->assertSame(['hora' => 10, 'contestadas' => 0, 'mostrador' => 0, 'asistente' => 1, 'no_atendidas' => 1], $horas[10]);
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
