<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Addons\VoIP\Services\EstadoTroncales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 12-dic: quién puede recibir las llamadas de la calle.
 *  - Una troncal solo manda sus llamadas a un grupo activo (antes aceptaba uno apagado, que no está en
 *    el plan de marcado).
 *  - El grupo de la línea de Campañas (Config. VoIP) tampoco se borra ni se apaga, igual que el de una
 *    troncal (A4).
 * Base de pruebas recién migrada (RefreshDatabase); Asterisk simulado (ni plan, ni colas, ni estado real).
 */
class GrupoEntradaReglasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(DialplanGeneratorService::class, new class extends DialplanGeneratorService {
            public function regenerar(): void {}
        });
        $this->app->instance(AsteriskProvisioningService::class, new class extends AsteriskProvisioningService {
            public function provisionarCola(GrupoTimbrado $grupo): void {}

            public function desprovisionarCola(GrupoTimbrado $grupo): void {}

            public function provisionar(Troncal $troncal): array
            {
                return ['estado' => 'ok'];
            }

            public function desprovisionar(Troncal $troncal): array
            {
                return ['estado' => 'ok'];
            }
        });
        $this->app->instance(EstadoTroncales::class, new class extends EstadoTroncales {
            public function __construct() {}

            public function de(iterable $troncales): array
            {
                return collect($troncales)->mapWithKeys(fn (Troncal $t) => [$t->id => ['estado' => 'prueba', 'texto' => '', 'detalle' => null, 'vence_en' => null]])->all();
            }
        });

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\User::findOrFail($id));
    }

    private function grupo(bool $activo = true): GrupoTimbrado
    {
        return GrupoTimbrado::create(['nombre' => 'Prueba ' . Str::random(8), 'estrategia' => 'ringall', 'es_cola' => false,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => $activo]);
    }

    private function datosTroncal(array $mas = []): array
    {
        return $mas + ['nombre' => 'Proveedor de prueba ' . Str::random(4), 'tipo' => 'ip', 'direccion' => 'entrante',
            'host' => 'sip.proveedor.test', 'puerto' => 5060, 'activo' => false];
    }

    public function test_una_troncal_no_manda_sus_llamadas_a_un_grupo_apagado(): void
    {
        $apagado = $this->grupo(false);

        $r = $this->postJson('/voip/troncales', $this->datosTroncal(['grupo_entrante_id' => $apagado->id]))->assertStatus(422);
        $this->assertStringContainsString('Ese grupo está apagado', $r->json('errors.grupo_entrante_id.0'));
        $this->assertSame(0, Troncal::where('grupo_entrante_id', $apagado->id)->count());

        $activo = $this->grupo();
        $this->postJson('/voip/troncales', $this->datosTroncal(['grupo_entrante_id' => $activo->id]))->assertStatus(201);
        $this->postJson('/voip/troncales', $this->datosTroncal(['grupo_entrante_id' => null]))->assertStatus(201);
    }

    public function test_al_editar_tampoco_pero_se_respeta_el_que_ya_tenia(): void
    {
        $viejo = $this->grupo(false);   // de antes de la regla
        $t = Troncal::create($this->datosTroncal(['grupo_entrante_id' => $viejo->id]));

        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'grupo_entrante_id' => $viejo->id, 'host' => 'sip2.proveedor.test']))
            ->assertOk();
        $this->assertSame('sip2.proveedor.test', $t->fresh()->host, 'otro cambio urgente no se traba');

        $otroApagado = $this->grupo(false);
        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'grupo_entrante_id' => $otroApagado->id]))
            ->assertStatus(422)->assertJsonValidationErrors('grupo_entrante_id');
        $this->assertSame($viejo->id, (int) $t->fresh()->grupo_entrante_id);
    }

    /** Revisión del 12-dic: el contexto «grupo-N» se saltaba la regla del grupo activo. */
    public function test_el_contexto_grupo_n_tambien_tiene_que_ser_un_grupo_activo(): void
    {
        $apagado = $this->grupo(false);
        $activo  = $this->grupo();

        $r = $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => "grupo-{$apagado->id}"]))->assertStatus(422);
        $this->assertStringContainsString("«grupo-{$apagado->id}» no es un grupo activo", $r->json('errors.contexto.0'));
        $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => 'grupo-999999']))
            ->assertStatus(422)->assertJsonValidationErrors('contexto');
        $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => "grupo-{$activo->id}"]))->assertStatus(201);
        $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => 'from-trunk']))->assertStatus(201);

        // Al editar: sin grupo de entrada y a un grupo apagado, no; el que ya tenía, sí (datos de antes).
        $t = Troncal::create($this->datosTroncal(['contexto' => 'from-trunk']));
        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'grupo_entrante_id' => null, 'contexto' => "grupo-{$apagado->id}"]))
            ->assertStatus(422)->assertJsonValidationErrors('contexto');
        $this->assertSame('from-trunk', $t->fresh()->contexto);

        $viejo = Troncal::create($this->datosTroncal(['contexto' => "grupo-{$apagado->id}"]));
        $this->putJson("/voip/troncales/{$viejo->id}", $this->datosTroncal(['nombre' => $viejo->nombre, 'contexto' => "grupo-{$apagado->id}", 'host' => 'sip2.proveedor.test']))
            ->assertOk();
        $this->assertSame('sip2.proveedor.test', $viejo->fresh()->host, 'otro cambio urgente no se traba');
    }

    /** Revisión 2 del 12-dic: «grupo-07» pasaba y el plan solo define «grupo-7». */
    public function test_el_contexto_grupo_n_va_sin_ceros_a_la_izquierda(): void
    {
        $activo = $this->grupo();

        $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => "grupo-0{$activo->id}"]))
            ->assertStatus(422)->assertJsonValidationErrors('contexto');
        $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => 'grupo-0']))
            ->assertStatus(422)->assertJsonValidationErrors('contexto');
        $this->postJson('/voip/troncales', $this->datosTroncal(['contexto' => "grupo-{$activo->id}"]))->assertStatus(201);

        // Uno que ya estuviera guardado así no deja la troncal sin destino: va a from-trunk (primer grupo activo).
        $viejo = Troncal::create($this->datosTroncal(['contexto' => "grupo-0{$activo->id}"]));
        $this->assertSame('from-trunk', $viejo->contextoEntrante());
    }

    /** Revisión 2 del 12-dic: una troncal «Solo salientes» que pasa a recibir no se lleva su grupo apagado. */
    public function test_la_troncal_solo_salientes_que_pasa_a_recibir_necesita_un_grupo_activo(): void
    {
        $apagado = $this->grupo(false);   // se apagó mientras la troncal era «Solo salientes» (no estaba protegido)
        $t = Troncal::create($this->datosTroncal(['direccion' => 'saliente', 'grupo_entrante_id' => $apagado->id]));   // de antes

        // Pasa a recibir con ese grupo apagado: no.
        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'direccion' => 'ambas',
            'grupo_entrante_id' => $apagado->id]))->assertStatus(422)->assertJsonValidationErrors('grupo_entrante_id');
        $this->assertSame('saliente', $t->fresh()->direccion);

        // Lo mismo con el contexto «grupo-N».
        $c = Troncal::create($this->datosTroncal(['direccion' => 'saliente', 'contexto' => "grupo-{$apagado->id}"]));
        $this->putJson("/voip/troncales/{$c->id}", $this->datosTroncal(['nombre' => $c->nombre, 'direccion' => 'entrante',
            'contexto' => "grupo-{$apagado->id}"]))->assertStatus(422)->assertJsonValidationErrors('contexto');

        // Con un grupo activo, sí.
        $activo = $this->grupo();
        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'direccion' => 'ambas',
            'grupo_entrante_id' => $activo->id]))->assertOk();
    }

    /** 14-dic: una troncal «Solo salientes» no guarda grupo de entrada, aunque el formulario mande el escondido. */
    public function test_la_troncal_solo_salientes_no_guarda_grupo_de_entrada(): void
    {
        $activo = $this->grupo();
        $apagado = $this->grupo(false);

        $r = $this->postJson('/voip/troncales', $this->datosTroncal(['direccion' => 'saliente', 'grupo_entrante_id' => $apagado->id]))->assertStatus(201);
        $this->assertNull(Troncal::find($r->json('troncal.id') ?? $r->json('id'))?->grupo_entrante_id);

        // Una de antes con su grupo escondido: al guardarse lo pierde y otro cambio no se traba.
        $t = Troncal::create($this->datosTroncal(['direccion' => 'saliente', 'grupo_entrante_id' => $activo->id]));
        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'direccion' => 'saliente',
            'grupo_entrante_id' => $activo->id, 'host' => 'sip2.proveedor.test']))->assertOk();
        $this->assertNull($t->fresh()->grupo_entrante_id);
        $this->assertSame('sip2.proveedor.test', $t->fresh()->host);

        // Su grupo escondido se borró y el formulario abierto todavía manda su id: antes fallaba en un campo que no se ve.
        $borrado = $this->grupo();
        $b = Troncal::create($this->datosTroncal(['direccion' => 'saliente', 'grupo_entrante_id' => $borrado->id]));
        $id = $borrado->id;
        $borrado->delete();
        $this->putJson("/voip/troncales/{$b->id}", $this->datosTroncal(['nombre' => $b->nombre, 'direccion' => 'saliente',
            'grupo_entrante_id' => $id, 'host' => 'sip3.proveedor.test']))->assertOk();
        $this->assertSame('sip3.proveedor.test', $b->fresh()->host);

        // Para volver a recibir se elige un grupo activo.
        $this->putJson("/voip/troncales/{$t->id}", $this->datosTroncal(['nombre' => $t->nombre, 'direccion' => 'ambas',
            'grupo_entrante_id' => $activo->id]))->assertOk();
        $this->assertSame($activo->id, (int) $t->fresh()->grupo_entrante_id);

        // Revisión: una de antes que pasa a recibir sin mandar el campo (JARVIS) no se queda con el escondido apagado.
        $sinCampo = Troncal::create($this->datosTroncal(['direccion' => 'saliente', 'grupo_entrante_id' => $apagado->id]));
        $this->putJson("/voip/troncales/{$sinCampo->id}", $this->datosTroncal(['nombre' => $sinCampo->nombre, 'direccion' => 'ambas']))->assertOk();
        $this->assertNull($sinCampo->fresh()->grupo_entrante_id);
        $this->assertSame('from-trunk', $sinCampo->fresh()->contextoEntrante(), 'va al primer grupo activo');
        // Una que ya recibía y no manda el campo conserva su grupo (no cambia nada para ella).
        $recibe = Troncal::create($this->datosTroncal(['direccion' => 'entrante', 'grupo_entrante_id' => $activo->id]));
        $this->putJson("/voip/troncales/{$recibe->id}", $this->datosTroncal(['nombre' => $recibe->nombre, 'host' => 'sip4.proveedor.test']))->assertOk();
        $this->assertSame($activo->id, (int) $recibe->fresh()->grupo_entrante_id);
    }

    private function grupoDeCampanas(int $grupoId): void
    {
        $fila = DB::table('voip_configuracion')->orderBy('id')->value('id');
        $fila
            ? DB::table('voip_configuracion')->where('id', $fila)->update(['grupo_entrante_id' => $grupoId])
            : DB::table('voip_configuracion')->insert(['sip_host' => 'sip.proveedor.test', 'sip_username' => 'cuenta-prueba',
                'sip_secret' => '', 'grupo_entrante_id' => $grupoId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_el_grupo_de_la_linea_de_campanas_no_se_borra_ni_se_apaga(): void
    {
        $g = $this->grupo();
        $this->grupoDeCampanas($g->id);
        $aviso = 'Este grupo recibe las llamadas de la línea de Campañas. Cambia primero su grupo en Campañas/Blaster → Config. VoIP («Llamadas que entran»).';

        $this->assertSame($aviso, $this->deleteJson("/voip/grupos-timbrado/{$g->id}")->assertStatus(422)->json('error'));
        $this->assertNotNull(GrupoTimbrado::find($g->id));

        $r = $this->putJson("/voip/grupos-timbrado/{$g->id}", ['nombre' => $g->nombre, 'activo' => false, 'miembros' => []])->assertStatus(422);
        $this->assertSame($aviso, $r->json('errors.activo.0'));
        $this->assertTrue((bool) $g->fresh()->activo);

        // Otro grupo, sí.
        $otro = $this->grupo();
        $this->deleteJson("/voip/grupos-timbrado/{$otro->id}")->assertOk();
    }

    public function test_un_dato_tecnico_vacio_toma_su_valor_de_siempre(): void
    {
        // Revisión 4 (14-dic): antes el vacío llegaba como null a una columna que no lo acepta (error 500).
        $vacios = ['puerto' => null, 'contexto' => null, 'codecs' => null, 'transporte' => null, 'activo' => null];
        $id = $this->postJson('/voip/troncales', $this->datosTroncal(['direccion' => 'saliente'] + $vacios))->assertCreated()->json('troncal.id');
        $t = Troncal::findOrFail($id);
        $this->assertSame([5060, 'from-trunk', 'ulaw,alaw', 'transport-udp', true],
            [(int) $t->puerto, $t->contexto, $t->codecs, $t->transporte, (bool) $t->activo]);

        $vieja = Troncal::create($this->datosTroncal(['direccion' => 'saliente', 'puerto' => 5080, 'codecs' => 'alaw']));
        $this->putJson("/voip/troncales/{$vieja->id}", $this->datosTroncal(['nombre' => $vieja->nombre, 'direccion' => 'saliente'] + $vacios))->assertOk();
        $vieja->refresh();
        $this->assertSame([5060, 'ulaw,alaw'], [(int) $vieja->puerto, $vieja->codecs]);
        $this->assertFalse((bool) $vieja->activo, '«activo» vacío no la prende');

        $grupo = ['ring_time' => null, 'estrategia' => null, 'es_cola' => null, 'destino_fallback' => null, 'activo' => null];
        $gid = $this->postJson('/voip/grupos-timbrado', ['nombre' => 'Vacíos ' . Str::random(6)] + $grupo)->assertCreated()->json('id');
        $g = GrupoTimbrado::findOrFail($gid);
        $this->assertSame([20, 'ringall', false, 'colgar', true], [(int) $g->ring_time, $g->estrategia, (bool) $g->es_cola, $g->destino_fallback, (bool) $g->activo]);

        $apagado = $this->grupo(false);
        $apagado->update(['ring_time' => 45]);
        $this->putJson("/voip/grupos-timbrado/{$apagado->id}", ['nombre' => $apagado->nombre] + $grupo)->assertOk();
        $apagado->refresh();
        $this->assertSame(20, (int) $apagado->ring_time);
        $this->assertFalse((bool) $apagado->activo, '«activo» vacío no lo prende');
    }
}
