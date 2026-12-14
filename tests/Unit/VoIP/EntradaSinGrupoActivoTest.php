<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * 12-dic (auditoría de llamadas, decisión de Irving): llamadas de la calle que iban a contextos que no
 * existen en el plan y Asterisk las rechazaba o colgaba:
 *  - from-trunk, el contexto de las troncales sin grupo de entrada, no lo generaba nadie;
 *  - inbound-trunk-N de una troncal cuyo grupo de entrada está apagado saltaba a un grupo-N que no
 *    está en el plan (contestaba, grababa un segundo y colgaba);
 *  - una troncal que manda a «grupo-N» con ese grupo apagado.
 * Ahora van al primer grupo activo y, sin ninguno, se les avisa y se cuelga. Sin BD ni Asterisk.
 */
class EntradaSinGrupoActivoTest extends TestCase
{
    protected function setUp(): void
    {
        $this->config([]);
    }

    private function config(array $voip): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository([
            'requisitos-voip' => ['asterisk' => ['generados_dir' => '/tmp']],
            'voip'            => $voip + ['trunk_endpoint_id' => 'servnet', 'trunk_context' => 'from-servnet'],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    private static function grupo(int $id, string $nombre = 'Atención'): GrupoTimbrado
    {
        $g = new GrupoTimbrado(['nombre' => $nombre, 'activo' => true]);
        $g->id = $id;

        return $g;
    }

    private static function invocar(string $metodo, ...$args): string
    {
        $m = new \ReflectionMethod(DialplanGeneratorService::class, $metodo);
        $m->setAccessible(true);

        return $m->invoke(new DialplanGeneratorService(), ...$args);
    }

    /** Lo que hace cada extensión (s y _X.) al final: sus últimas líneas. */
    private static function destinos(string $plan): array
    {
        $por = [];
        $actual = null;
        foreach (explode("\n", $plan) as $l) {
            if (preg_match('/^exten = ([^,]+),1,/', $l, $m)) {
                $actual = $m[1];
                $por[$actual] = [];
            } elseif ($actual !== null && str_starts_with($l, ' same = n,')) {
                $por[$actual][] = substr($l, strlen(' same = n,'));
            }
        }

        return $por;
    }

    public function test_el_grupo_de_entrada_es_el_pedido_o_el_primero_activo(): void
    {
        $activos = collect([self::grupo(9), self::grupo(3)]);

        $this->assertSame(9, DialplanGeneratorService::grupoDeEntrada(9, $activos)->id);
        $this->assertSame(3, DialplanGeneratorService::grupoDeEntrada(5, $activos)->id, 'el 5 está apagado o no existe');
        $this->assertSame(3, DialplanGeneratorService::grupoDeEntrada(null, $activos)->id);
        $this->assertNull(DialplanGeneratorService::grupoDeEntrada(5, collect()));
    }

    public function test_troncal_con_su_grupo_activo_va_a_el(): void
    {
        $t = new Troncal(['nombre' => 'Proveedor', 'grupo_entrante_id' => 9]);
        $t->id = 2;

        $d = self::destinos(self::invocar('buildInboundTrunkContext', $t, collect([self::grupo(3), self::grupo(9)])));
        $this->assertSame('Goto(grupo-9,s,1)', end($d['s']));
        $this->assertSame('Goto(grupo-9,s,1)', end($d['_X.']));
    }

    public function test_troncal_con_su_grupo_apagado_va_al_primer_grupo_activo(): void
    {
        $t = new Troncal(['nombre' => 'Proveedor', 'grupo_entrante_id' => 5]);
        $t->id = 2;
        $t->setRelation('grupoEntrante', null);   // borrado sin la llave foránea, o apagado

        $plan = self::invocar('buildInboundTrunkContext', $t, collect([self::grupo(9), self::grupo(3)]));
        $this->assertStringContainsString("[inbound-trunk-2]\n", $plan, 'el contexto existe aunque su grupo no');
        $this->assertStringNotContainsString('grupo-5,', $plan);
        $d = self::destinos($plan);
        $this->assertSame('Goto(grupo-3,s,1)', end($d['s']));
        $this->assertSame('Goto(grupo-3,s,1)', end($d['_X.']));
    }

    public function test_sin_ningun_grupo_activo_avisa_y_cuelga(): void
    {
        $t = new Troncal(['nombre' => 'Proveedor', 'grupo_entrante_id' => 5]);
        $t->id = 2;

        $plan = self::invocar('buildInboundTrunkContext', $t, collect());
        $this->assertStringNotContainsString('Goto(grupo-', $plan);
        $d = self::destinos($plan);
        foreach (['s', '_X.'] as $ext) {
            $this->assertSame(['Playback(vm-nobodyavail)', 'Hangup()'], array_slice($d[$ext], -2), "{$ext}: nunca cuelga callado");
            $this->assertContains('Answer()', $d[$ext]);
        }
    }

    public function test_from_trunk_existe_y_va_al_primer_grupo_activo(): void
    {
        $plan = self::invocar('contextoFromTrunk', collect([self::grupo(4), self::grupo(2, 'Soporte')]));
        $this->assertStringContainsString("\n[from-trunk]\n", $plan);
        $d = self::destinos($plan);
        $this->assertSame('Goto(grupo-2,s,1)', end($d['s']));
        $this->assertSame('Goto(grupo-2,s,1)', end($d['_X.']));
        $this->assertStringContainsString("\nexten = _+X.,1,Goto(\${EXTEN:1},1)\n", $plan, 'DID con «+»');
        $this->assertStringContainsString('Set(CDR(userfield)=inbound)', $plan);

        $sinGrupos = self::destinos(self::invocar('contextoFromTrunk', collect()));
        $this->assertSame(['Playback(vm-nobodyavail)', 'Hangup()'], array_slice($sinGrupos['s'], -2));
    }

    public function test_from_trunk_no_se_repite_si_la_linea_de_campanas_ya_lo_usa(): void
    {
        $this->config(['trunk_context' => 'from-trunk']);
        $this->assertSame('', self::invocar('contextoFromTrunk', collect([self::grupo(2)])));
    }

    public function test_troncal_a_un_grupo_apagado_va_a_from_trunk(): void
    {
        $t = new Troncal(['contexto' => 'grupo-5']);
        $t->id = 2;

        $this->assertSame('grupo-5', $t->contextoEntrante([3, 5]));
        $this->assertSame('from-trunk', $t->contextoEntrante([3]), 'apagado o borrado: no está en el plan');
        $this->assertSame('from-trunk', $t->contextoEntrante([]));
        // Lo demás, igual.
        $this->assertSame('from-servnet', (new Troncal(['contexto' => 'from-servnet']))->contextoEntrante([]));
        $conGrupo = new Troncal(['contexto' => 'grupo-5', 'grupo_entrante_id' => 5]);
        $conGrupo->id = 2;
        $this->assertSame('inbound-trunk-2', $conGrupo->contextoEntrante([]), 'su contexto existe siempre (y cae al primer grupo)');
    }
}
