<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #4254 (prueba de #2892 B1) — un puerto SIN fila/columna guardadas, leído de la BD, calcula
 * posición con la disposición actual del equipo (se ve igual que hoy). Datos inventados; solo megaisp_test.
 */
class PuertoSinPosicionLecturaTest extends TestCase
{
    use DatabaseTransactions;

    private function equipo(array $disp): int
    {
        return DB::table('mapared_devices')->insertGetId([
            'name' => 'prueba-4254', 'type' => 'switch',
            'data' => json_encode(['ports' => 8, 'disposicion' => $disp]),
        ]);
    }

    private function puerto(int $dev, string $n, array $extra = []): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => 'out', 'device_id' => $dev] + $extra);
    }

    public function test_leido_de_bd_sin_fila_ni_columna_usa_la_disposicion_actual(): void
    {
        $disp = ['filas' => 2, 'origen' => 'izq', 'orden' => 'impares_arriba'];
        $dev = $this->equipo($disp);
        $esperado = DisposicionRack::posicionesPuertos(8, $disp)['posiciones'];

        foreach (['1', '4', '8'] as $n) {
            $id = $this->puerto($dev, $n);
            $p = MapaRedDevicePort::with('device')->find($id);
            $this->assertNull($p->fila);
            $this->assertNull($p->columna);
            $this->assertSame($esperado[(int) $n - 1]['fila'], $p->fila_efectiva, "fila del puerto $n");
            $this->assertSame($esperado[(int) $n - 1]['columna'], $p->columna_efectiva, "columna del puerto $n");
            // Sale en la lectura serializada del mapa (equipo activo).
            $a = $p->toArray();
            $this->assertSame($p->fila_efectiva, $a['fila_efectiva']);
            $this->assertSame($p->columna_efectiva, $a['columna_efectiva']);
        }
    }

    public function test_cambiar_la_disposicion_mueve_el_puerto_sin_posicion_pero_no_el_guardado(): void
    {
        $dev = $this->equipo(['filas' => 1]);
        $libre = $this->puerto($dev, '4');
        $fijo = $this->puerto($dev, '3', ['fila' => 2, 'columna' => 7]);

        $antes = MapaRedDevicePort::with('device')->find($libre);
        $this->assertSame([1, 4], [$antes->fila_efectiva, $antes->columna_efectiva]);

        DB::table('mapared_devices')->where('id', $dev)->update([
            'data' => json_encode(['ports' => 8, 'disposicion' => ['filas' => 2, 'origen' => 'izq', 'orden' => 'impares_arriba']]),
        ]);

        $libre = MapaRedDevicePort::with('device')->find($libre);
        $fijo = MapaRedDevicePort::with('device')->find($fijo);
        $this->assertSame([2, 2], [$libre->fila_efectiva, $libre->columna_efectiva]);
        $this->assertSame([2, 7], [$fijo->fila_efectiva, $fijo->columna_efectiva]);
    }
}
