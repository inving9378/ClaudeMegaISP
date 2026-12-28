<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Models\User;
use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProcessCallResultJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\TableroCampanas;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\EncuestaAtencionService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;

/**
 * Campaña «Calificación de atención» (25-dic-2026, pedido de Romelio): a las horas elegidas de que un cliente habló con
 * Mostrador se le llama, se le dice con quién habló y su 1–5 cuenta en el bono de atención.
 * AMI, voz y plan de marcado de mentira; el CDR, una tabla temporal. Datos sintéticos. Correr SOLO por nombre.
 */
class CalificacionAtencionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    private CobranzaTtsService $tts;
    private DialplanGeneratorService $plan;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Mostrador', 'Vendedor'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        foreach (['cobranza.view', 'cobranza.manage', 'talento.reglas_desempeno.view', 'talento.encuestas.manage'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->prepararCampanas();
        DB::table('module_registry')->updateOrInsert(['slug' => 'addon-talento'], ['name' => 'Talento', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        CobranzaCampana::where('estado', 'activa')->update(['estado' => 'pausada']);

        $this->tts = new class extends CobranzaTtsService {
            public array $textos = [];
            public bool $falla = false;
            public function __construct() {}
            public function limpiarAudiosViejos(int $dias = 3): void {}
            public function generateAudioCached(string $cacheKey, string $texto, array $voz = []): string
            {
                $this->textos[] = $texto;

                return $this->falla ? '' : '/tmp/' . md5($texto) . '.wav';
            }
        };
        $this->app->instance(CobranzaTtsService::class, $this->tts);
        // La tabla temporal del CDR no sale en el catálogo de MySQL (hasTable): hay central si se puede consultar.
        $this->app->bind(HistorialLlamadasService::class, fn () => new class extends HistorialLlamadasService {
            public function centralDisponible(): bool
            {
                try {
                    DB::connection('asterisk_rt')->table('voip_llamadas')->limit(1)->get();

                    return true;
                } catch (\Throwable) {
                    return false;
                }
            }
        });
        $this->plan = new class extends DialplanGeneratorService {
            public bool $listo = true;
            public function __construct() {}
            public function planCampanasAlDia(): bool { return $this->listo; }
        };
        $this->app->instance(DialplanGeneratorService::class, $this->plan);
    }

    // ── Apoyo ───────────────────────────────────────────────────────────────

    /** Persona con ficha activa y extensión: [user_id, colaborador_id]. */
    private function persona(string $rol, string $extension, string $nombre = 'ANA', string $apellido = 'LÓPEZ'): array
    {
        $u = $this->usuario([]);
        DB::table('users')->where('id', $u->id)->update(['name' => $nombre, 'father_last_name' => $apellido]);
        $u->assignRole($rol);
        $ficha = DB::table('talento_colaboradores')->insertGetId(['user_id' => $u->id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('voip_extensiones')->where('numero', $extension)->delete();
        DB::table('voip_extensiones')->insert(['numero' => $extension, 'nombre' => 'Prueba', 'secret' => 'x', 'user_id' => $u->id, 'activo' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return [$u->id, $ficha];
    }

    /** Una llamada que entró a un grupo y contestó esa extensión. */
    private function entrante(string $id, string $numero, string $extension, Carbon $fin, int $segundos = 60): array
    {
        return [
            'uniqueid' => $id, 'linkedid' => $id, 'src' => $numero, 'dst' => 's', 'dcontext' => 'grupo-3',
            'channel' => 'PJSIP/trunk_9-0000001a', 'dstchannel' => "PJSIP/{$extension}-0000001b", 'lastapp' => 'Queue',
            'disposition' => 'ANSWERED', 'duration' => $segundos, 'billsec' => $segundos,
            'start' => $fin->copy()->subSeconds($segundos)->toDateTimeString(), 'answer' => $fin->copy()->subSeconds($segundos)->toDateTimeString(),
            'end' => $fin->toDateTimeString(),
        ];
    }

    private function deCalificacion(array $cambios = []): int
    {
        return $this->campana($cambios + [
            'nombre' => 'Calificación', 'tipo' => 'calificacion', 'clase' => 'fija', 'repetir' => 'una_vez',
            'notas' => CalificacionAtencion::PLANTILLA, 'audio_mensaje' => null, 'voz' => 'nova',
            'calificacion' => json_encode(['horas' => 2, 'dias_sin_repetir' => 7, 'segundos_minimos' => 10]),
            'calificacion_hasta' => now()->subHours(10),
        ]);
    }

    private function pasada(int $campana): void
    {
        (new BlastCampanaJob($campana))->handle($this->amiDelContenedor, $this->tts);
    }

    private function cuelga(int $llamada, ?string $marca): string
    {
        $uid = DB::table('cobranza_llamadas')->where('id', $llamada)->value('ami_uniqueid');
        DB::connection('asterisk_rt')->table('voip_llamadas')->insert([
            'uniqueid' => $uid, 'linkedid' => $uid, 'dcontext' => 'cobranza-blaster', 'disposition' => 'ANSWERED', 'billsec' => 20, 'duration' => 25,
            'userfield' => $marca, 'start' => now()->subSeconds(25)->toDateTimeString(), 'end' => now()->toDateTimeString(),
        ]);

        return $uid;
    }

    // ── A quién se le llama ─────────────────────────────────────────────────

    public function test_le_llama_a_quien_hablo_con_mostrador_y_dice_su_nombre(): void
    {
        [, $ficha] = $this->persona('Mostrador', '8801');
        $this->persona('Vendedor', '8802', 'BETO', 'RUIZ');
        $a = $this->cliente('0000000101');
        $this->cliente('0000000102');
        $this->cliente('0000000103');
        $this->cliente('0000000104');
        $this->cdrDePrueba([
            $this->entrante('q.1', '0000000101', '8801', now()->subHours(3)),             // sí
            $this->entrante('q.2', '0000000102', '8802', now()->subHours(3)),             // la contestó un vendedor
            $this->entrante('q.3', '0000000103', '8801', now()->subHours(1)),             // todavía no cumple 2 horas
            $this->entrante('q.4', '0000000104', '8801', now()->subHours(3), 4),          // muy corta
            $this->entrante('q.5', '0000000199', '8801', now()->subHours(3)),             // no es cliente
            $this->entrante('q.6', '0000000101', '8801', now()->subHours(20)),            // antes de activarla
        ]);
        $id = $this->deCalificacion();

        $this->pasada($id);

        $llamadas = DB::table('cobranza_llamadas')->where('campana_id', $id)->get();
        $this->assertCount(1, $llamadas);
        $this->assertSame([$a, '0000000101', 'marcando'], [(int) $llamadas[0]->client_id, $llamadas[0]->telefono, $llamadas[0]->estado]);
        $e = TalentoEncuestaAtencion::findOrFail($llamadas[0]->encuesta_id);
        $this->assertSame([$ficha, 'automatica', 'pendiente', 'q.1', null], [$e->colaborador_id, $e->canal, $e->estado, $e->llamada_id, $e->ticket_id]);
        $texto = collect($this->tts->textos)->first(fn ($t) => str_contains($t, 'Ana López'));
        $this->assertNotNull($texto, 'dice nombre y apellido: ' . implode(' | ', $this->tts->textos));
        $v = $this->amiDelContenedor->ordenes[0]['variables'];
        $this->assertSame(array_fill(0, 5, 'calificar'), [$v['COB_OP_1'], $v['COB_OP_2'], $v['COB_OP_3'], $v['COB_OP_4'], $v['COB_OP_5']]);
        $this->assertNotEmpty($v['COB_MENU']);
        $this->assertNotEmpty($v['COB_GRACIAS']);
        $this->assertArrayNotHasKey('COB_OP_0', $v);

        // Otra pasada: la misma llamada no se vuelve a preguntar.
        $this->pasada($id);
        $this->assertSame(1, DB::table('cobranza_llamadas')->where('campana_id', $id)->count());
    }

    public function test_al_mismo_cliente_no_se_le_pregunta_dos_veces_y_cuenta_la_ultima(): void
    {
        [, $ana] = $this->persona('Mostrador', '8801');
        [, $eva] = $this->persona('Mostrador', '8803', 'EVA', 'SOSA');
        $a = $this->cliente('0000000101');
        $b = $this->cliente('0000000102');
        $this->cdrDePrueba([
            $this->entrante('q.1', '0000000101', '8801', now()->subHours(5)),
            $this->entrante('q.2', '0000000101', '8803', now()->subHours(3)),
            $this->entrante('q.3', '0000000102', '8801', now()->subHours(3)),
        ]);
        // El cliente B ya contestó la encuesta de un ticket esta semana.
        TalentoEncuestaAtencion::create(['ticket_id' => 990000001, 'colaborador_id' => $ana, 'client_id' => $b, 'canal' => 'llamada', 'token' => str_repeat('a', 48), 'estado' => 'respondida', 'calificacion' => 5, 'respondida_at' => now()]);
        // El A tiene una de ticket que nadie le ha hecho: no estorba.
        TalentoEncuestaAtencion::create(['ticket_id' => 990000002, 'colaborador_id' => $ana, 'client_id' => $a, 'canal' => 'llamada', 'token' => str_repeat('b', 48), 'estado' => 'pendiente']);
        $id = $this->deCalificacion();

        $this->pasada($id);

        $e = TalentoEncuestaAtencion::where('canal', 'automatica')->whereIn('client_id', [$a, $b])->get();
        $this->assertSame([[$a, $eva, 'q.2']], $e->map(fn ($x) => [$x->client_id, $x->colaborador_id, $x->llamada_id])->all());
    }

    public function test_sin_dias_de_descanso_se_pregunta_por_cada_llamada(): void
    {
        $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $this->cdrDePrueba([
            $this->entrante('q.1', '0000000101', '8801', now()->subHours(5)),
            $this->entrante('q.2', '0000000101', '8801', now()->subHours(3)),
        ]);
        $id = $this->deCalificacion(['calificacion' => json_encode(['horas' => 2, 'dias_sin_repetir' => 0])]);

        app(CalificacionAtencion::class)->cargar(CobranzaCampana::find($id));

        $this->assertSame(['q.1', 'q.2'], TalentoEncuestaAtencion::whereIn('id', DB::table('cobranza_llamadas')->where('campana_id', $id)->pluck('encuesta_id'))->orderBy('id')->pluck('llamada_id')->all());
    }

    public function test_si_la_central_no_se_lee_no_se_pierden(): void
    {
        $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $id = $this->deCalificacion();
        $antes = DB::table('cobranza_campanas')->where('id', $id)->value('calificacion_hasta');

        $this->pasada($id);   // asterisk_rt apunta a nada

        $this->assertSame($antes, DB::table('cobranza_campanas')->where('id', $id)->value('calificacion_hasta'), 'se vuelve a revisar ese rato');
        $this->assertSame('activa', DB::table('cobranza_campanas')->where('id', $id)->value('estado'), 'sin llamadas no termina: espera la siguiente');
        $this->cdrDePrueba([$this->entrante('q.1', '0000000101', '8801', now()->subHours(3))]);
        $this->pasada($id);
        $this->assertCount(1, $this->amiDelContenedor->marcadas);
    }

    public function test_sin_plan_o_sin_voz_no_llama(): void
    {
        $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $this->cdrDePrueba([$this->entrante('q.1', '0000000101', '8801', now()->subHours(3))]);
        $id = $this->deCalificacion();

        $this->plan->listo = false;
        $this->pasada($id);
        $this->plan->listo = true;
        $this->tts->falla = true;
        $this->pasada($id);
        $this->assertSame([], $this->amiDelContenedor->marcadas, 'el cliente marcaría y su nota no quedaría en ningún lado');

        $this->tts->falla = false;
        $this->pasada($id);
        $this->assertCount(1, $this->amiDelContenedor->marcadas, 'sale en cuanto se puede');
    }

    public function test_con_talento_apagado_no_llama(): void
    {
        $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $this->cdrDePrueba([$this->entrante('q.1', '0000000101', '8801', now()->subHours(3))]);
        $id = $this->deCalificacion();
        DB::table('module_registry')->where('slug', 'addon-talento')->update(['active' => false]);

        $this->pasada($id);

        $this->assertSame([], $this->amiDelContenedor->marcadas);
        $this->assertSame(0, DB::table('cobranza_llamadas')->where('campana_id', $id)->count());
    }

    public function test_lo_que_estuvo_parado_mas_de_un_dia_ya_no_se_pregunta(): void
    {
        [, $ficha] = $this->persona('Mostrador', '8801');
        $c = $this->cliente('0000000101');
        $this->cdrDePrueba([]);
        $id = $this->deCalificacion();
        $vieja = TalentoEncuestaAtencion::create(['llamada_id' => 'q.9', 'atendida_at' => now()->subDays(3), 'colaborador_id' => $ficha, 'client_id' => $c, 'canal' => 'automatica', 'token' => str_repeat('c', 48), 'estado' => 'pendiente']);
        $l = $this->llamada($id, $c, '0000000101', ['encuesta_id' => $vieja->id]);

        $this->pasada($id);
        $this->assertSame(['excluida'], $this->estados([$l]));
        app(CalificacionAtencion::class)->recoger();
        $this->assertSame('sin_respuesta', $vieja->fresh()->estado);
    }

    // ── La calificación ─────────────────────────────────────────────────────

    public function test_lo_que_marca_el_cliente_cuenta_en_el_bono(): void
    {
        [$user, $ficha] = $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $this->cliente('0000000102');
        $this->cdrDePrueba([
            $this->entrante('q.1', '0000000101', '8801', now()->subHours(4)),
            $this->entrante('q.2', '0000000102', '8801', now()->subHours(3)),
        ]);
        $id = $this->deCalificacion();
        $this->pasada($id);
        [$l1, $l2] = DB::table('cobranza_llamadas')->where('campana_id', $id)->orderBy('id')->pluck('id')->all();
        foreach ([$l1, $l2] as $l) {
            (new ProcessCallResultJob('ANSWER', DB::table('cobranza_llamadas')->where('id', $l)->value('ami_uniqueid'), []))->handle();
        }

        // Siguen en la línea: todavía no hay nada que guardar.
        $this->assertSame(0, app(CalificacionAtencion::class)->recoger());
        $this->assertSame(2, TalentoEncuestaAtencion::where('colaborador_id', $ficha)->where('estado', 'pendiente')->count());

        $uid = $this->cuelga($l1, 'calificacion-1');
        $this->cuelga($l2, null);
        (new ProcessCallResultJob('DTMF', $uid, []))->handle();
        $this->assertSame(1, app(CalificacionAtencion::class)->recoger());

        $una = TalentoEncuestaAtencion::where('llamada_id', 'q.1')->first();
        $this->assertSame(['respondida', 1, null, null], [$una->estado, $una->calificacion, $una->resuelto, $una->capturada_por]);
        $this->assertSame('sin_respuesta', TalentoEncuestaAtencion::where('llamada_id', 'q.2')->value('estado'), 'contestó y no marcó: no cuenta');
        $this->assertSame(0, DB::table('cobranza_llamada_eventos')->where('llamada_id', $l1)->where('evento', 'DTMF')->count(), 'el 1 es una mala nota, no «quiero que me atiendan»');
        $this->assertSame(0, app(CalificacionAtencion::class)->recoger(), 'una sola vez');

        // En la página de la campaña: la nota junto al cliente que marcó, y nada en el que no.
        $clientes = collect(app(TableroCampanas::class)->clientes(now()->subDay()->startOfDay(), now()->endOfDay(), [$id], '', null, 1, 25)['clientes'])->keyBy('telefono');
        $this->assertSame(1, $clientes['0000000101']['calificacion']);
        $this->assertArrayNotHasKey('calificacion', $clientes['0000000102']);

        // Se promedia con las de los tickets: (1 + 5) / 2 = 3.
        TalentoEncuestaAtencion::create(['ticket_id' => 990000003, 'colaborador_id' => $ficha, 'client_id' => 1, 'canal' => 'llamada', 'token' => str_repeat('d', 48), 'estado' => 'respondida', 'calificacion' => 5, 'respondida_at' => now()]);
        $this->assertSame(['n' => 1, 'promedio' => 1.0], CalificacionAtencion::resumenPorCampana([$id])[$id]);
        $this->assertEqualsWithDelta(3.0, TalentoEncuestaAtencion::where('colaborador_id', $ficha)->where('estado', 'respondida')->avg('calificacion'), 0.001);
    }

    public function test_si_no_contesta_reintenta_y_al_final_se_cierra(): void
    {
        $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $this->cdrDePrueba([$this->entrante('q.1', '0000000101', '8801', now()->subHours(3))]);
        $id = $this->deCalificacion(['max_intentos' => 2]);

        $this->pasada($id);
        $l = DB::table('cobranza_llamadas')->where('campana_id', $id)->first();
        (new ProcessCallResultJob('NOANSWER', $l->ami_uniqueid, []))->handle();
        app(CalificacionAtencion::class)->recoger();
        $this->assertSame('pendiente', TalentoEncuestaAtencion::find($l->encuesta_id)->estado, 'le queda un intento');

        DB::table('cobranza_llamadas')->where('id', $l->id)->update(['proximo_intento_at' => now()->subMinute()]);
        $this->pasada($id);
        (new ProcessCallResultJob('NOANSWER', DB::table('cobranza_llamadas')->where('id', $l->id)->value('ami_uniqueid'), []))->handle();
        app(CalificacionAtencion::class)->recoger();
        $e = TalentoEncuestaAtencion::find($l->encuesta_id);
        $this->assertSame(['sin_respuesta', 2], [$e->estado, $e->intentos_llamada]);
    }

    public function test_al_eliminar_la_campana_se_cierran_las_que_no_salieron(): void
    {
        $this->persona('Mostrador', '8801');
        $this->cliente('0000000101');
        $this->cdrDePrueba([$this->entrante('q.1', '0000000101', '8801', now()->subHours(3))]);
        $id = $this->deCalificacion();
        app(CalificacionAtencion::class)->cargar(CobranzaCampana::find($id));
        DB::table('cobranza_campanas')->where('id', $id)->update(['estado' => 'pausada']);
        app(CalificacionAtencion::class)->recoger();
        $this->assertSame('pendiente', TalentoEncuestaAtencion::where('llamada_id', 'q.1')->value('estado'), 'en pausa, espera');

        CobranzaCampana::find($id)->delete();
        app(CalificacionAtencion::class)->recoger();
        $this->assertSame('sin_respuesta', TalentoEncuestaAtencion::where('llamada_id', 'q.1')->value('estado'));
    }

    public function test_nadie_captura_a_mano_una_automatica(): void
    {
        [, $ficha] = $this->persona('Mostrador', '8801');
        $e = TalentoEncuestaAtencion::create(['llamada_id' => 'q.8', 'atendida_at' => now(), 'colaborador_id' => $ficha, 'client_id' => 1, 'canal' => 'automatica', 'token' => str_repeat('e', 48), 'estado' => 'pendiente']);
        $this->actingAs($this->usuario(['talento.encuestas.manage']));

        $this->postJson("/talento/api/encuestas/{$e->id}/responder", ['calificacion' => 5, 'resuelto' => 'si'])->assertStatus(422);
        $this->postJson("/talento/api/encuestas/{$e->id}/no-contesto")->assertStatus(422);
        $this->assertSame('pendiente', $e->fresh()->estado);
        $r = $this->getJson('/talento/api/encuestas')->assertOk()->json();
        $this->assertNotContains($e->id, array_column($r['por_llamar'], 'id'), 'no se le pide a nadie que le llame');
    }

    // ── Las encuestas de los tickets siguen ─────────────────────────────────

    public function test_las_de_los_tickets_siguen_saliendo(): void
    {
        [$user, $ficha] = $this->persona('Mostrador', '8801');
        $a = $this->cliente('0000000101');
        $b = $this->cliente('0000000102');
        $c = $this->cliente('0000000103');
        $ayer = now()->subDay()->setTime(11, 0);
        $ticket = fn (int $cliente) => DB::table('tickets')->insertGetId(array_intersect_key([
            'topic' => 'Prueba', 'customer_lead' => $cliente, 'reporter_id' => $user, 'reporter_type' => 'Mostrador', 'estado' => 'Nuevo',
            'created_at' => $ayer, 'updated_at' => $ayer,
        ] + $this->obligatorias('tickets'), array_flip(Schema::getColumnListing('tickets'))));
        [$ta, $tb, $tc] = [$ticket($a), $ticket($b), $ticket($c)];
        $auto = fn (int $cliente, string $id, string $estado) => TalentoEncuestaAtencion::create(['llamada_id' => $id, 'atendida_at' => now(), 'colaborador_id' => $ficha, 'client_id' => $cliente, 'canal' => 'automatica', 'token' => str_pad($id, 48, 'z'), 'estado' => $estado]);
        $auto($b, 'q.b', 'sin_respuesta');   // no contestó la automática: la del ticket sí se hace
        $auto($c, 'q.c', 'respondida');      // ya calificó: no se le vuelve a preguntar

        app(EncuestaAtencionService::class)->generar($ayer);

        // Con una encuesta sin ticket en la tabla, «NOT IN (…, NULL)» dejaba de encontrar tickets.
        $this->assertSame([$ta, $tb], TalentoEncuestaAtencion::whereIn('ticket_id', [$ta, $tb, $tc])->orderBy('ticket_id')->pluck('ticket_id')->map(fn ($x) => (int) $x)->all());
    }

    private function obligatorias(string $tabla): array
    {
        return collect(DB::select("SHOW COLUMNS FROM {$tabla}"))->filter(fn ($c) => $c->Null === 'NO' && $c->Default === null && $c->Extra !== 'auto_increment')
            ->mapWithKeys(fn ($c) => [$c->Field => preg_match('/int|decimal|double/', $c->Type) ? 1 : (str_contains($c->Type, 'date') || str_contains($c->Type, 'time') ? now() : 'x')])->all();
    }

    // ── Desde la pantalla ───────────────────────────────────────────────────

    private function formulario(array $cambios = []): array
    {
        return $cambios + [
            'nombre' => 'Cómo atendió Mostrador', 'tipo' => 'calificacion', 'clase' => 'temporal', 'periodo' => 'diario', 'repetir' => 'cada_dia',
            'notas' => CalificacionAtencion::PLANTILLA, 'voz' => 'nova', 'solo_deudores' => true,
            'conmutador' => ['opciones' => [['tecla' => '1', 'accion' => 'colgar']]], 'clientes_fijos' => [1, 2],
            'calificacion' => ['horas' => 4, 'dias_sin_repetir' => 15, 'segundos_minimos' => 20],
            'hora_inicio' => '09:00', 'hora_fin' => '19:00',
        ];
    }

    public function test_se_crea_se_activa_y_solo_hay_una(): void
    {
        Queue::fake();
        $this->actingAs($this->usuario(['cobranza.view', 'cobranza.manage']));

        $c = $this->postJson('/cobranza/campanas', $this->formulario())->assertCreated()->json();
        $fila = CobranzaCampana::find($c['id']);
        $this->assertSame(['calificacion', 'fija', 'una_vez', false, null], [$fila->tipo, $fila->clase, $fila->repetir, $fila->solo_deudores, $fila->conmutador]);
        $this->assertEquals(['horas' => 4, 'dias_sin_repetir' => 15, 'segundos_minimos' => 20], $fila->calificacion);
        $this->assertSame([], $fila->idsFijos(), 'no lleva lista');

        $this->postJson("/cobranza/campanas/{$c['id']}/activar")->assertOk();
        $fila->refresh();
        $this->assertSame('activa', $fila->estado);
        $this->assertEqualsWithDelta(now()->timestamp, $fila->calificacion_hasta->timestamp, 5, 'solo cuentan las llamadas desde ahora');
        Queue::assertPushed(BlastCampanaJob::class);

        $otra = $this->postJson('/cobranza/campanas', $this->formulario(['nombre' => 'Otra']))->json();
        $this->postJson("/cobranza/campanas/{$otra['id']}/activar")->assertStatus(422)->assertJsonFragment(['message' => 'Ya hay una campaña de calificación activa: «Cómo atendió Mostrador». Ponla en pausa para usar esta.']);

        // Editarla activa: cambian las horas; lo demás del tipo se queda.
        $this->putJson("/cobranza/campanas/{$c['id']}", $this->formulario(['calificacion' => ['horas' => 6]]))->assertOk();
        $this->assertSame(['calificacion', 6], [$fila->fresh()->tipo, $fila->fresh()->calificacion['horas']]);

        // Pausa y reanuda sin pedir lista.
        $this->postJson("/cobranza/campanas/{$c['id']}/pausar")->assertOk();
        $this->postJson("/cobranza/campanas/{$otra['id']}/activar")->assertOk();
        $this->postJson("/cobranza/campanas/{$c['id']}/reanudar")->assertStatus(422);

        $lista = $this->getJson('/cobranza/campanas/data?tipo=calificacion')->assertOk()->json('data');
        $mia = collect($lista)->firstWhere('id', $c['id']);
        $this->assertSame(6, $mia['calificacion']['horas']);
        $this->assertSame(['n' => 0, 'promedio' => null], $mia['calificaciones']);
        $this->getJson("/cobranza/campanas/{$c['id']}/llamadas")->assertOk();
    }

    public function test_avisa_lo_que_esta_mal(): void
    {
        Queue::fake();
        $this->actingAs($this->usuario(['cobranza.view', 'cobranza.manage']));
        $this->postJson('/cobranza/campanas', $this->formulario(['notas' => 'Hola, ¿cómo lo atendimos?']))->assertStatus(422)->assertJsonValidationErrors('notas');
        $this->postJson('/cobranza/campanas', $this->formulario(['notas' => '{atendio} {saldo}']))->assertStatus(422)->assertJsonValidationErrors('notas');
        $this->postJson('/cobranza/campanas', $this->formulario(['calificacion' => ['horas' => 100]]))->assertStatus(422)->assertJsonValidationErrors(['calificacion.horas' => 'Las horas van de 1 a 72.']);

        $c = $this->postJson('/cobranza/campanas', $this->formulario())->json();
        $this->plan->listo = false;
        $this->postJson("/cobranza/campanas/{$c['id']}/activar")->assertStatus(422);
        $this->assertSame('borrador', CobranzaCampana::find($c['id'])->estado);
        Queue::assertNothingPushed();
    }

    public function test_un_borrador_puede_cambiar_de_motivo(): void
    {
        $this->actingAs($this->usuario(['cobranza.view', 'cobranza.manage']));
        $c = $this->postJson('/cobranza/campanas', $this->formulario())->json();
        $this->putJson("/cobranza/campanas/{$c['id']}", ['nombre' => 'Aviso', 'tipo' => 'aviso', 'notas' => 'Aviso general.', 'solo_deudores' => false,
            'clase' => 'temporal', 'periodo' => 'diario', 'audiencia' => ['estados' => ['Activo']]])->assertOk();
        $f = CobranzaCampana::find($c['id']);
        $this->assertSame(['aviso', null], [$f->tipo, $f->calificacion]);
        $this->assertNotNull($f->audiencia);
    }

    public function test_permisos(): void
    {
        $c = $this->deCalificacion(['estado' => 'borrador']);
        $this->actingAs($this->usuario(['cobranza.view']));
        $this->getJson('/cobranza/campanas/calificacion')->assertStatus(403);
        $this->postJson("/cobranza/campanas/{$c}/activar")->assertStatus(403);
        $this->getJson('/talento/api/reglas-desempeno/calificacion')->assertStatus(403);

        $this->cdrDePrueba([]);
        $this->persona('Mostrador', '8801');
        $this->actingAs($this->usuario(['cobranza.view', 'cobranza.manage', 'talento.reglas_desempeno.view']));
        $r = $this->getJson('/cobranza/campanas/calificacion?horas=2')->assertOk()->json();
        $this->assertTrue($r['disponible']);
        $this->assertContains(['nombre' => 'Ana López', 'extension' => true], $r['personas']);
        $this->assertSame(0, $r['vista']['entran']);
        $this->assertNull($r['activa']);
        $this->getJson('/talento/api/reglas-desempeno/calificacion')->assertOk()->assertJson(['disponible' => true, 'campana' => null, 'puede_crear' => true]);
        DB::table('cobranza_campanas')->where('id', $c)->update(['estado' => 'activa']);
        $this->getJson('/talento/api/reglas-desempeno/calificacion')->assertJson(['campana' => ['id' => $c, 'horas' => 2]]);
    }
}
