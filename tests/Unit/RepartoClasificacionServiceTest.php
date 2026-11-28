<?php

namespace Tests\Unit;

use App\Modules\Addons\Roadmap\Services\RepartoClasificacionService;
use PHPUnit\Framework\TestCase;

class RepartoClasificacionServiceTest extends TestCase
{
    private function filas(int $n, array $mods): array
    {
        $o = [];
        for ($i = 1; $i <= $n; $i++) {
            $o[] = ['id' => $i, 'modulo' => $mods[$i % count($mods)]];
        }
        return $o;
    }

    public function test_con_20_o_menos_no_reparte(): void
    {
        $p = (new RepartoClasificacionService())->plan($this->filas(20, ['A', 'B', 'C']), 3);
        $this->assertFalse($p['repartir']);
        $this->assertCount(1, $p['grupos']);
    }

    public function test_con_mas_de_20_reparte_sin_traslapes_por_modulo(): void
    {
        $s = new RepartoClasificacionService();
        $p = $s->plan($this->filas(30, ['A', 'B', 'C', 'D']), 3);
        $this->assertTrue($p['repartir']);
        $this->assertCount(3, $p['grupos']);
        $ids = array_merge(...array_column($p['grupos'], 'items'));
        $this->assertCount(30, array_unique($ids));
        $mods = array_merge(...array_column($p['grupos'], 'modulos'));
        $this->assertSame(count($mods), count(array_unique($mods)));
        $this->assertEquals($p, $s->plan($this->filas(30, ['A', 'B', 'C', 'D']), 3));
    }

    public function test_un_solo_modulo_no_se_parte(): void
    {
        $p = (new RepartoClasificacionService())->plan($this->filas(25, ['A']), 3);
        $this->assertFalse($p['repartir']);
    }
}
