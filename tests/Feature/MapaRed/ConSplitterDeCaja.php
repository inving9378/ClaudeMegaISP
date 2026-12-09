<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\DB;

/** #2331 — splitter sintético de una caja: salidas «01»…«NN» en el modelo de Equipos y puertos. */
trait ConSplitterDeCaja
{
    /** @return array<int,int> puerto N => id del puerto de salida */
    private function splitter(int $caja, int $salidas): array
    {
        $equipo = $this->equipo($caja, 'splitter');
        $ids = [];
        for ($i = 1; $i <= $salidas; $i++) {
            $ids[$i] = DB::table('mapared_devices_ports')->insertGetId(['name' => sprintf('%02d', $i), 'type' => 'out', 'device_id' => $equipo]);
        }

        return $ids;
    }

    private function equipo(int $caja, string $tipo): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => 'Equipo prueba', 'type' => $tipo, 'layer_id' => $caja]);
    }
}
