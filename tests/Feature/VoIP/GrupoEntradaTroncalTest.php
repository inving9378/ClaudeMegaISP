<?php

namespace Tests\Feature\VoIP;

use App\Models\User;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * 12-dic (auditoría de llamadas, decisión de Irving): borrar o apagar el grupo de entrada de una
 * troncal dejaba sus llamadas sin a dónde ir. Ahora se impide, con el nombre de la troncal; y el plan
 * de marcado tiene from-trunk y el contexto de entrada de toda troncal con grupo, aunque su grupo ya no
 * esté. Asterisk simulado: ni el plan ni las colas se tocan (nada va a la central de dev).
 */
class GrupoEntradaTroncalTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private object $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));

        $this->plan = new class extends DialplanGeneratorService {
            public int $veces = 0;

            public function regenerar(): void
            {
                $this->veces++;
            }
        };
        $this->app->instance(DialplanGeneratorService::class, $this->plan);
        $this->app->instance(AsteriskProvisioningService::class, new class extends AsteriskProvisioningService {
            public function provisionarCola(GrupoTimbrado $grupo): void {}

            public function desprovisionarCola(GrupoTimbrado $grupo): void {}
        });

        Gate::before(fn () => true);
        $this->actingAs($this->usuario());
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function grupo(array $mas = []): GrupoTimbrado
    {
        return GrupoTimbrado::create($mas + [
            'nombre' => 'Prueba ' . Str::random(8), 'estrategia' => 'ringall', 'es_cola' => false,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => true,
        ]);
    }

    private function troncal(array $mas): Troncal
    {
        return Troncal::create($mas + [
            'nombre' => 'Proveedor de prueba ' . Str::random(4), 'tipo' => 'ip', 'direccion' => 'entrante',
            'host' => 'sip.proveedor.test', 'puerto' => 5060, 'activo' => true,
        ]);
    }

    public function test_no_se_borra_el_grupo_de_entrada_de_una_troncal(): void
    {
        $g = $this->grupo();
        $t = $this->troncal(['grupo_entrante_id' => $g->id]);

        $r = $this->deleteJson("/voip/grupos-timbrado/{$g->id}")->assertStatus(422);
        $this->assertSame("Este grupo recibe las llamadas de la troncal «{$t->nombre}». Cambia primero su grupo de entrada en VoIP → Troncales.", $r->json('error'));
        $this->assertNotNull(GrupoTimbrado::find($g->id));
        $this->assertSame($g->id, (int) $t->fresh()->grupo_entrante_id);
        $this->assertSame(0, $this->plan->veces);
    }

    public function test_tampoco_si_la_troncal_manda_a_grupo_n(): void
    {
        $g = $this->grupo();
        $this->troncal(['contexto' => "grupo-{$g->id}"]);

        $this->deleteJson("/voip/grupos-timbrado/{$g->id}")->assertStatus(422);
        $this->assertNotNull(GrupoTimbrado::find($g->id));
    }

    public function test_no_se_apaga_pero_se_puede_editar(): void
    {
        $g = $this->grupo();
        $t = $this->troncal(['grupo_entrante_id' => $g->id]);
        $datos = ['nombre' => $g->nombre, 'estrategia' => 'ringall', 'destino_fallback' => 'colgar', 'miembros' => []];

        $r = $this->putJson("/voip/grupos-timbrado/{$g->id}", $datos + ['activo' => false])->assertStatus(422);
        $this->assertStringContainsString("«{$t->nombre}»", $r->json('errors.activo.0'));
        $this->assertTrue((bool) $g->fresh()->activo);

        $this->putJson("/voip/grupos-timbrado/{$g->id}", ['nombre' => $g->nombre . ' 2'] + $datos + ['activo' => true])->assertOk();
        $this->assertSame($g->nombre . ' 2', $g->fresh()->nombre);
    }

    public function test_un_grupo_que_no_recibe_troncales_se_borra_y_se_apaga(): void
    {
        $otro = $this->grupo();
        // Una troncal con grupo de entrada manda ahí aunque tenga «grupo-N» de otro: ese no cuenta.
        $this->troncal(['grupo_entrante_id' => $otro->id, 'contexto' => 'grupo-999999']);
        $g = $this->grupo();

        $this->putJson("/voip/grupos-timbrado/{$g->id}", ['nombre' => $g->nombre, 'activo' => false, 'miembros' => []])->assertOk();
        $this->assertFalse((bool) $g->fresh()->activo);
        $this->deleteJson("/voip/grupos-timbrado/{$g->id}")->assertOk();
        $this->assertNull(GrupoTimbrado::find($g->id));
    }

    /**
     * Revisión del 12-dic: una troncal «Solo salientes» no recibe llamadas y la pantalla le esconde el grupo de
     * entrada; el que le quedó guardado no traba el grupo. Si de todos modos le entrara una, no se pierde.
     */
    public function test_una_troncal_solo_salientes_no_traba_el_grupo(): void
    {
        $g = $this->grupo();
        $conGrupo = $this->troncal(['direccion' => 'saliente', 'grupo_entrante_id' => $g->id]);
        $conContexto = $this->troncal(['direccion' => 'saliente', 'contexto' => "grupo-{$g->id}"]);
        $datos = ['nombre' => $g->nombre, 'estrategia' => 'ringall', 'destino_fallback' => 'colgar', 'miembros' => []];

        $this->putJson("/voip/grupos-timbrado/{$g->id}", $datos + ['activo' => false])->assertOk();
        $this->assertFalse((bool) $g->fresh()->activo);
        $this->deleteJson("/voip/grupos-timbrado/{$g->id}")->assertOk();
        $this->assertNull(GrupoTimbrado::find($g->id));

        // El grupo borrado se suelta (nullOnDelete) y lo que entrara va a from-trunk (primer grupo activo).
        $this->assertNull($conGrupo->fresh()->grupo_entrante_id);
        $this->assertSame('from-trunk', $conGrupo->fresh()->contextoEntrante());
        $this->assertSame('from-trunk', $conContexto->fresh()->contextoEntrante());

        // Una de entrada y salida sí lo sigue trabando.
        $otro = $this->grupo();
        $this->troncal(['direccion' => 'ambas', 'grupo_entrante_id' => $otro->id]);
        $this->deleteJson("/voip/grupos-timbrado/{$otro->id}")->assertStatus(422);
    }

    /**
     * Las líneas de cada contexto del plan, de su «[nombre]» al siguiente «[…]». Revisión del 12-dic: la regex
     * con (?:.*\n)*? se estiraba hasta el Goto de otro contexto y daba por bueno un from-trunk sin destino.
     *
     * @return array<string, list<string>> nombre => cuerpo de cada vez que sale
     */
    private static function contextos(string $plan): array
    {
        $contextos = [];
        $actual = null;
        foreach (explode("\n", $plan) as $linea) {
            if (preg_match('/^\[([^\]]+)\]\s*$/', $linea, $m)) {
                $contextos[$m[1]][] = '';
                $actual = [$m[1], count($contextos[$m[1]]) - 1];
            } elseif ($actual !== null) {
                $contextos[$actual[0]][$actual[1]] .= $linea . "\n";
            }
        }

        return $contextos;
    }

    /** El archivo que se genera (sin escribirlo ni recargar): from-trunk, la entrada que cae y el conmutador. */
    public function test_el_plan_tiene_a_donde_mandar_cada_llamada(): void
    {
        $cola = $this->grupo(['es_cola' => true]);
        $normal = $this->grupo();
        $grupos = GrupoTimbrado::with('extensiones')->whereIn('id', [$cola->id, $normal->id])->get();
        $huerfana = new Troncal(['nombre' => 'Sin su grupo', 'grupo_entrante_id' => 999999]);
        $huerfana->id = 999998;

        $m = new \ReflectionMethod(DialplanGeneratorService::class, 'buildContent');
        $m->setAccessible(true);
        $plan = $m->invoke(new DialplanGeneratorService(), $grupos, collect([$huerfana]));

        $primero = min($cola->id, $normal->id);
        $contextos = self::contextos($plan);
        foreach (['from-trunk', 'inbound-trunk-999998'] as $nombre) {
            $this->assertCount(1, $contextos[$nombre] ?? [], "[{$nombre}] sale una vez");
            $this->assertStringContainsString(" same = n,Goto(grupo-{$primero},s,1)\n", $contextos[$nombre][0], "[{$nombre}] pasa al primer grupo activo");
        }
        $this->assertStringNotContainsString('grupo-999999', $plan);
        $this->assertStringContainsString("\${QUEUE_MEMBER(cola_{$cola->id},ready)} < 1]?nadie)", $plan, 'el conmutador revisa la cola');
        $this->assertStringNotContainsString("cola_{$normal->id},", $plan);
    }
}
