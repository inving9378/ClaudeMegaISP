<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Mail\EncuestaAtencionMail;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\EncuestaAtencionService;
use App\Modules\Addons\Talento\Services\LiquidationService;
use App\Modules\Addons\Talento\Support\PayWeek;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Encuesta de atención de Mostrador (23-nov-2026): sale al día siguiente del ticket por correo o a «Por llamar»;
 * el cliente contesta en la liga o quien llama captura; el promedio de la semana paga el bono del puesto.
 * Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class EncuestaAtencionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private Carbon $ayer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['talento.encuesta_atencion.correo' => true]);
        foreach (['Mostrador', 'Vendedor'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        Permission::findOrCreate('talento.encuestas.manage', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->ayer = now()->subDay()->setTime(11, 0);
    }

    private function usuario(?string $rol = null): User
    {
        $u = User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $rol && $u->assignRole($rol);

        return $u;
    }

    /** Persona con ficha activa; devuelve [user, colaborador_id]. */
    private function persona(string $rol): array
    {
        $u = $this->usuario($rol);

        return [$u, DB::table('talento_colaboradores')->insertGetId(['user_id' => $u->id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()])];
    }

    private function cliente(?string $correo): int
    {
        $id = $this->filaMinima('clients');
        $this->filaMinima('client_main_information', [
            'client_id' => $id, 'name' => 'Cliente sintético', 'email' => $correo, 'phone' => '5500000000',
        ]);

        return $id;
    }

    private function ticket(User $quien, int $clienteId, array $extra = []): int
    {
        return $this->filaMinima('tickets', $extra + [
            'topic' => 'Sin internet', 'customer_lead' => $clienteId, 'reporter_id' => $quien->id,
            'reporter_type' => $quien->getRoleNames()->join(', '), 'estado' => 'Nuevo',
            'created_at' => $this->ayer, 'updated_at' => $this->ayer,
        ]);
    }

    public function test_sale_por_correo_o_a_llamar_solo_para_tickets_de_mostrador(): void
    {
        [$mostrador] = $this->persona('Mostrador');
        [$vendedor] = $this->persona('Vendedor');
        $conCorreo = $this->cliente('cliente@example.test');
        $sinCorreo = $this->cliente(null);

        $t1 = $this->ticket($mostrador, $conCorreo);
        $t2 = $this->ticket($mostrador, $sinCorreo);
        $this->ticket($vendedor, $this->cliente('otro@example.test'));
        $this->ticket($mostrador, $this->cliente('portal@example.test'), ['reporter_type' => 'portal_client']);
        $this->ticket($mostrador, $conCorreo); // el mismo cliente otra vez: ya se le encuestó esta semana

        $cuenta = app(EncuestaAtencionService::class)->generar($this->ayer);

        $this->assertSame(['correo' => 1, 'llamada' => 1, 'no_es_mostrador' => 1, 'repetido' => 1], array_intersect_key($cuenta, array_flip(['correo', 'llamada', 'no_es_mostrador', 'repetido'])));
        $porCorreo = TalentoEncuestaAtencion::where('ticket_id', $t1)->firstOrFail();
        $this->assertSame('correo', $porCorreo->canal);
        $this->assertNotNull($porCorreo->enviada_at);
        Mail::assertSent(EncuestaAtencionMail::class, fn ($m) => $m->hasTo('cliente@example.test') && str_contains($m->liga, $porCorreo->token));
        $this->assertSame('llamada', TalentoEncuestaAtencion::where('ticket_id', $t2)->value('canal'));

        // Con el envío de correos apagado todo va a llamada.
        config(['talento.encuesta_atencion.correo' => false]);
        $t3 = $this->ticket($mostrador, $this->cliente('tercero@example.test'));
        app(EncuestaAtencionService::class)->generar($this->ayer);
        $this->assertSame('llamada', TalentoEncuestaAtencion::where('ticket_id', $t3)->value('canal'));
        Mail::assertSentCount(1);
    }

    public function test_el_cliente_contesta_en_la_liga_una_sola_vez(): void
    {
        [$mostrador] = $this->persona('Mostrador');
        $this->ticket($mostrador, $this->cliente('cliente@example.test'));
        app(EncuestaAtencionService::class)->generar($this->ayer);
        $encuesta = TalentoEncuestaAtencion::latest('id')->firstOrFail();
        $liga = '/encuesta/' . $encuesta->token;

        $this->get($liga)->assertOk()->assertSee('¿Qué tan bien te atendimos?')->assertSee('Sin internet');
        $this->get('/encuesta/' . Str::random(48))->assertNotFound();

        // Falta decir si se resolvió: no se guarda.
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->from($liga)->post($liga, ['calificacion' => 5])->assertRedirect($liga);
        $this->assertSame(TalentoEncuestaAtencion::PENDIENTE, $encuesta->fresh()->estado);

        $this->post($liga, ['calificacion' => 4, 'resuelto' => 'si', 'comentario' => 'Muy amables'])->assertRedirect($liga);
        $encuesta->refresh();
        $this->assertSame([TalentoEncuestaAtencion::RESPONDIDA, 4, 'si', 'Muy amables', null],
            [$encuesta->estado, $encuesta->calificacion, $encuesta->resuelto, $encuesta->comentario, $encuesta->capturada_por]);
        $this->get($liga)->assertOk()->assertSee('¡Gracias!')->assertDontSee('Enviar');

        // Una segunda respuesta no cambia la primera.
        $this->post($liga, ['calificacion' => 1, 'resuelto' => 'no'])->assertRedirect($liga);
        $this->assertSame(4, $encuesta->fresh()->calificacion);
    }

    public function test_quien_llama_captura_o_anota_que_no_contesto(): void
    {
        [$mostrador] = $this->persona('Mostrador');
        $this->ticket($mostrador, $this->cliente(null));
        $this->ticket($mostrador, $this->cliente(null));
        $correo = $this->ticket($mostrador, $this->cliente('cliente@example.test'));
        app(EncuestaAtencionService::class)->generar($this->ayer);
        [$llamada1, $llamada2] = TalentoEncuestaAtencion::where('canal', 'llamada')->orderBy('id')->get()->all();

        $quienLlama = $this->usuario();
        $quienLlama->givePermissionTo('talento.encuestas.manage');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $porLlamar = collect($this->actingAs($quienLlama)->getJson('/talento/api/encuestas')->assertOk()->json('por_llamar'))->pluck('ticket_id');
        $this->assertFalse($porLlamar->contains($correo), 'La de correo espera dos días antes de llamar.');
        TalentoEncuestaAtencion::where('ticket_id', $correo)->update(['enviada_at' => now()->subDays(3)]);
        $this->assertTrue(collect($this->getJson('/talento/api/encuestas')->json('por_llamar'))->pluck('ticket_id')->contains($correo));

        $this->postJson("/talento/api/encuestas/{$llamada1->id}/responder", ['calificacion' => 2, 'resuelto' => 'en_proceso', 'comentario' => 'Tardaron'])->assertOk();
        $this->assertSame($quienLlama->id, (int) $llamada1->fresh()->capturada_por);

        foreach ([1, 2, 3] as $intento) {
            $this->postJson("/talento/api/encuestas/{$llamada2->id}/no-contesto")->assertOk()->assertJsonPath('intentos', $intento);
        }
        $this->assertSame(TalentoEncuestaAtencion::SIN_RESPUESTA, $llamada2->fresh()->estado);
        $this->postJson("/talento/api/encuestas/{$llamada2->id}/responder", ['calificacion' => 5, 'resuelto' => 'si'])->assertStatus(422);

        $this->actingAs($this->usuario())->getJson('/talento/api/encuestas')->assertForbidden();
    }

    public function test_el_promedio_de_la_semana_paga_el_bono_del_puesto(): void
    {
        DB::table('talento_weekly_rules')->update(['active' => 0]);
        TalentoWeeklyRule::create([
            'name' => 'Mostrador', 'roles' => ['Mostrador'], 'metric_type' => 'mostrador', 'active' => true,
            'base_salary' => 1000, 'min_sales' => 0, 'bono_atencion' => 150, 'atencion_minima' => 4,
        ]);
        $semana = PayWeek::lastCompleted();
        [$mostrador, $colaboradorId] = $this->persona('Mostrador');
        $contesta = function (int $calificacion, Carbon $cuando) use ($colaboradorId) {
            TalentoEncuestaAtencion::create([
                'ticket_id' => random_int(900000000, 999999999), 'colaborador_id' => $colaboradorId, 'canal' => 'llamada',
                'token' => Str::random(48), 'estado' => TalentoEncuestaAtencion::RESPONDIDA, 'calificacion' => $calificacion,
                'resuelto' => 'si', 'respondida_at' => $cuando,
            ]);
        };
        $liquidar = fn () => app(LiquidationService::class)->calculate($colaboradorId, Carbon::parse($semana['period_start']), Carbon::parse($semana['period_end']));

        $contesta(5, $semana['start_instant']->copy()->addDays(1));
        $contesta(4, $semana['start_instant']->copy()->addDays(2));
        $contesta(1, $semana['start_instant']->copy()->subDays(2)); // de la semana anterior: no cuenta
        $this->assertSame(150.0, (float) $liquidar()->other_credits);
        $this->assertSame(150.0, (float) $liquidar()->other_credits, 'Recalcular no lo duplica.');

        $contesta(2, $semana['start_instant']->copy()->addDays(3)); // promedio 3.67
        $this->assertSame(0.0, (float) $liquidar()->other_credits);
    }

    /** Una fila con solo las columnas obligatorias (más lo que se le pase), para tablas de relleno. */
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
