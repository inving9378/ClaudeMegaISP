<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\DiagnosticoRacksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1714 — diagnóstico de racks: solo lectura, equipos sintéticos. Correr SOLO por nombre de archivo (megaisp_test). */
class DiagnosticoRacksTest extends TestCase
{
    use DatabaseTransactions;

    private function equipo(string $tipo, array $data, array $porTipo, ?int $padre): int
    {
        $now = now()->toDateTimeString();
        $id = DB::table('mapared_devices')->insertGetId([
            'name' => 'PRUEBA-'.$tipo, 'type' => $tipo, 'parent_id' => $padre, 'position_x' => 1, 'position_y' => 1,
            'data' => json_encode($data), 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($porTipo as $t => $n) {
            for ($i = 1; $i <= $n; $i++) {
                DB::table('mapared_devices_ports')->insert(['name' => "$i", 'type' => $t, 'vista' => 'atras', 'device_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        return $id;
    }

    public function test_diagnostica_equipos_en_rack_sin_escribir(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $rack = $this->equipo('rack', [], [], null);
        $odf = $this->equipo('organizer', ['rows' => 8, 'columns' => 12], ['in' => 96, 'out' => 96], $rack);
        $olt = $this->equipo('olt', ['service_cards' => [['order' => 'asc'], []]], ['out' => 4], $rack);
        $suelto = $this->equipo('organizer', ['rows' => 8, 'columns' => 12], ['in' => 96], null);
        $antes = DB::table('mapared_devices')->whereIn('id', [$odf, $olt])->pluck('data', 'id')->all();

        $filas = collect(app(DiagnosticoRacksService::class)->equipos())->keyBy('id');

        $this->assertTrue($filas->has($odf));
        $this->assertFalse($filas->has($suelto), 'fuera de rack no entra');
        $this->assertSame('cambia', $filas[$odf]['estado']);
        $this->assertContains('cuadricula', $filas[$odf]['automatico']);
        $this->assertSame([], $filas[$odf]['captura_humana']);
        $this->assertContains('primera_tarjeta', $filas[$olt]['faltan']);
        $this->assertCount(2, $filas[$olt]['captura_humana']);
        $this->assertSame($antes, DB::table('mapared_devices')->whereIn('id', [$odf, $olt])->pluck('data', 'id')->all());
    }
}
