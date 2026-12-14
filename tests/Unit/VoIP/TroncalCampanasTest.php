<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/** Plan de marcado de la troncal propia de Campañas/Blaster (entrantes y salientes). Sin BD. */
class TroncalCampanasTest extends TestCase
{
    protected function setUp(): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository([
            'requisitos-voip' => ['asterisk' => ['generados_dir' => '/tmp']],
            'voip'            => ['trunk_endpoint_id' => 'servnet'],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    public function test_lo_que_entra_por_la_troncal_timbra_en_el_grupo(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atencion a Clientes');

        $this->assertStringContainsString("[from-servnet]\nexten = s,1,", $plan);
        $this->assertSame(2, substr_count($plan, 'Goto(grupo-3,s,1)'), 'sin DID (s) y con DID (_X.)');
        $this->assertStringContainsString('exten = _X.,1,', $plan);
    }

    public function test_sin_grupo_activo_cuelga_en_vez_de_perderse(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', null, null);
        // Lo que entra (el conmutador de lo que sale sí pasa a grupos: 6-dic).
        $entrada = explode('[cobranza-blaster]', $plan)[0];

        $this->assertStringContainsString('[from-servnet]', $entrada);
        $this->assertStringNotContainsString('grupo-', $entrada);
        $this->assertStringContainsString('exten = _X.,1,Goto(s,1)', $plan);
    }

    /** 12-dic: sin grupo activo colgaba callado; ahora contesta, avisa que nadie está libre y cuelga. */
    public function test_sin_grupo_activo_avisa_antes_de_colgar(): void
    {
        $entrada = explode('[cobranza-blaster]', (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', null, null))[0];
        $s = array_values(array_filter(explode("\n", explode('exten = _X.', explode("[from-servnet]\n", $entrada)[1])[0]),
            fn ($l) => str_starts_with($l, ' same = n,')));

        $this->assertSame(' same = n,Answer()', $s[0], 'contesta para poder hablarle');
        $this->assertSame([' same = n,Playback(vm-nobodyavail)', ' same = n,Hangup()'], array_slice($s, -2));
        $this->assertContains(' same = n,Set(CDR(userfield)=inbound)', $s);
        $this->assertNotEmpty(array_filter($s, fn ($l) => str_contains($l, 'MixMonitor(')), 'queda grabada como las demás');
        $this->assertStringContainsString('exten = _+X.,1,Goto(s,1)', $entrada, 'un DID con «+» también');
    }

    public function test_lo_que_sale_reproduce_el_mensaje_de_la_campana(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atencion a Clientes');

        $this->assertStringContainsString("[cobranza-blaster]\nexten = s,1,", $plan);
        $this->assertStringContainsString('Background(${AUDIO_BASE})', $plan);
        $this->assertStringContainsString('PJSIP/servnet/', $plan);
        // 6-dic: el conmutador marca a una extensión (Dial(PJSIP/<número de extensión>)), nunca a otra troncal.
        $this->assertStringNotContainsString('Dial(PJSIP/servnet', $plan, 'el blaster no marca a otra troncal desde el plan');
        $this->assertSame(1, substr_count($plan, 'Dial('));
        $this->assertStringContainsString('Dial(PJSIP/${COB_DESTINO},30)', $plan);
    }
}
