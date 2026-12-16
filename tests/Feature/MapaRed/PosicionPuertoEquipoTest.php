<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Tests\TestCase;

/** #2892 (F2 de #2890) — posición guardada por puerto con respaldo de la disposición actual. Sin BD. */
class PosicionPuertoEquipoTest extends TestCase
{
    private function puerto(string $nombre, array $disp, array $extra = []): MapaRedDevicePort
    {
        $d = new MapaRedDevice(['type' => 'switch', 'data' => ['ports' => 8, 'disposicion' => $disp]]);
        $p = new MapaRedDevicePort(['name' => $nombre] + $extra);
        $p->setRelation('device', $d);

        return $p;
    }

    public function test_sin_posicion_guardada_usa_la_disposicion_actual(): void
    {
        $disp = ['filas' => 2, 'origen' => 'izq', 'orden' => 'impares_arriba'];
        $p3 = $this->puerto('3', $disp);
        $this->assertSame([1, 2], [$p3->fila_efectiva, $p3->columna_efectiva]);
        $p4 = $this->puerto('4', $disp);
        $this->assertSame([2, 2], [$p4->fila_efectiva, $p4->columna_efectiva]);
        $this->assertSame('4', $p4->etiqueta_efectiva);
        $this->assertSame('sfp', $p4->tipo_puerto_efectivo);
    }

    public function test_la_posicion_guardada_manda_y_la_etiqueta_no_cambia_el_nombre(): void
    {
        $p = $this->puerto('3', ['filas' => 1], ['fila' => 2, 'columna' => 9, 'etiqueta' => 'MGMT', 'tipo_puerto' => 'cobre']);
        $this->assertSame([2, 9], [$p->fila_efectiva, $p->columna_efectiva]);
        $this->assertSame('MGMT', $p->etiqueta_efectiva);
        $this->assertSame('3', $p->name);
        $this->assertSame('cobre', $p->tipo_puerto_efectivo);
    }
}
