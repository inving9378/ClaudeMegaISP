<?php

namespace Tests\Unit\MapaRed;

use App\Modules\Addons\MapaRed\Support\CascadaRack;
use PHPUnit\Framework\TestCase;

/** #2971 — lógica pura del reacomodo en cascada (sin BD). Correr por nombre de archivo. */
class CascadaRackTest extends TestCase
{
    private function e(int $id, int $u, int $alto = 1): array
    {
        return ['id' => $id, 'nombre' => "E{$id}", 'rack_u' => $u, 'alto_u' => $alto];
    }

    private function nuevas(array $r): array
    {
        return array_column($r['empujados'], 'rack_u', 'id');
    }

    public function test_rack_vacio_no_empuja_a_nadie(): void
    {
        $r = CascadaRack::calcular([], 5, 2, 42);
        $this->assertTrue($r['ok']);
        $this->assertSame([], $r['empujados']);
    }

    public function test_cascada_hacia_abajo(): void
    {
        $r = CascadaRack::calcular([$this->e(1, 1), $this->e(2, 2), $this->e(3, 3), $this->e(4, 10)], 2, 2, 42);
        $this->assertTrue($r['ok']);
        $this->assertSame([2 => 4, 3 => 5], $this->nuevas($r));
    }

    public function test_sin_encimar_no_mueve_a_nadie(): void
    {
        $r = CascadaRack::calcular([$this->e(1, 1), $this->e(2, 6)], 3, 2, 42);
        $this->assertTrue($r['ok']);
        $this->assertSame([], $r['empujados']);
    }

    public function test_limite_se_sale_del_rack_rechaza_con_mensaje(): void
    {
        $r = CascadaRack::calcular([], 6, 2, 6);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('el rack tiene 6U', $r['motivo']);
    }

    public function test_rack_lleno_pide_abajo_y_cae_hacia_arriba(): void
    {
        // 4U llenas: A(1) B(2) C(3) D(4); el nuevo de 1U entra en U3: abajo no cabe, arriba sí.
        $r = CascadaRack::calcular([$this->e(1, 1), $this->e(2, 2), $this->e(3, 3), $this->e(4, 4)], 3, 1, 4);
        $this->assertFalse($r['ok']);
    }

    public function test_hacia_arriba_cuando_abajo_no_hay_espacio(): void
    {
        // 4U: A(1) B(2) C(4) y el nuevo de 1U en U3 cabe en el hueco: nadie se mueve; en U4 empuja a C hacia arriba.
        $r = CascadaRack::calcular([$this->e(1, 1), $this->e(2, 2), $this->e(3, 4)], 4, 1, 4);
        $this->assertTrue($r['ok']);
        $this->assertSame([3 => 3], $this->nuevas($r));
    }
}
