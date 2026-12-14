<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Models\Troncal;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * El contexto al que Asterisk manda las llamadas que entran por una troncal. Lo usan el
 * alta, la edición, «Provisionar», el interruptor, el plan de marcado y la sincronización:
 * si alguno pone otro, la troncal queda registrada pero las llamadas no llegan a nadie.
 */
class TroncalContextoEntradaTest extends TestCase
{
    protected function setUp(): void
    {
        // contextoPermitido() lee el contexto de la línea de Campañas de la configuración (11-dic).
        $app = new Container();
        $app->instance('config', new \Illuminate\Config\Repository(['voip' => ['trunk_context' => 'from-servnet']]));
        Container::setInstance($app);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    private function troncal(array $a): Troncal
    {
        $t = new Troncal($a);
        $t->id = 2;

        return $t;
    }

    public function test_con_grupo_va_al_contexto_que_genera_el_plan(): void
    {
        $this->assertSame('inbound-trunk-2', $this->troncal(['grupo_entrante_id' => 1, 'contexto' => 'from-trunk'])->contextoEntrante());
    }

    public function test_sin_grupo_usa_el_configurado_si_es_seguro(): void
    {
        // Con los ids de los grupos activos (12-dic: uno apagado o borrado no está en el plan).
        $this->assertSame('grupo-3', $this->troncal(['contexto' => 'grupo-3'])->contextoEntrante([3, 5]));
        $this->assertSame('from-servnet', $this->troncal(['contexto' => 'from-servnet'])->contextoEntrante());
        // Auditoría 11-dic: nunca uno desde el que se marca a la calle, ni uno que no se conoce.
        $this->assertSame('from-trunk', $this->troncal(['contexto' => 'from-internal'])->contextoEntrante());
        $this->assertSame('from-trunk', $this->troncal(['contexto' => 'mi-contexto'])->contextoEntrante());
    }

    public function test_recien_creada_sin_contexto_no_queda_vacio(): void
    {
        $this->assertSame('from-trunk', $this->troncal([])->contextoEntrante());
        $this->assertSame('from-trunk', $this->troncal(['contexto' => '  '])->contextoEntrante());
    }
}
