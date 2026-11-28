<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Services\DisposicionInventarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1667 — inventario de solo lectura de la disposición (equipos sintéticos genéricos). */
class DisposicionInventarioTest extends TestCase
{
    use DatabaseTransactions;

    private int $layer;

    private function equipo(string $tipo, array $data = [], ?int $parent = 1): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => 'x', 'type' => $tipo, 'layer_id' => $this->layer, 'parent_id' => $parent, 'data' => json_encode($data)]);
    }

    private function puertos(int $dev, string $tipo, int $n, int $desde = 1, ?int $card = null): array
    {
        $ids = [];
        for ($i = $desde; $i < $desde + $n; $i++) {
            $ids[] = DB::table('mapared_devices_ports')->insertGetId(['name' => str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'type' => $tipo, 'device_id' => $dev, 'card' => $card]);
        }

        return $ids;
    }

    private function porId(array $r, int $id): array
    {
        return collect($r)->firstWhere('id', $id);
    }

    public function test_clasifica_el_dibujo_y_cuenta_sin_escribir_nada(): void
    {
        $this->layer = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => 'x', 'text' => 'x', 'icon' => 'x', 'label' => 'x', 'coords' => '[]', 'dialog' => 'site', 'data' => '{}']);

        $odf12 = $this->equipo('organizer'); $this->puertos($odf12, 'in', 12);
        $odf2 = $this->equipo('organizer'); $this->puertos($odf2, 'in', 48);
        $odf8 = $this->equipo('organizer'); $this->puertos($odf8, 'in', 96);
        $odfCuad = $this->equipo('organizer', ['cuadricula' => true, 'columns' => 12, 'rows' => 4, 'buffer12' => true]); $this->puertos($odfCuad, 'in', 48);

        // Switch: 24 de cobre + 4 SFP numerados desde 01 (se repiten 4 números); consola aparte.
        $sw = $this->equipo('switch', [], null);
        $cobre = $this->puertos($sw, 'in', 24); $this->puertos($sw, 'in', 4);
        $this->puertos($sw, 'console', 1);
        $swNuevo = $this->equipo('switch', ['disposicion' => ['filas' => 2]]); $this->puertos($swNuevo, 'in', 8);
        $rt = $this->equipo('router'); $this->puertos($rt, 'in', 6); $this->puertos($rt, 'console', 6);

        // OLT: tarjeta 1 asc, tarjeta 2 desc.
        $olt = $this->equipo('olt', ['service_cards' => [['order' => 'asc'], ['order' => 'desc']], 'primera_tarjeta' => 0]);
        $pon1 = $this->puertos($olt, 'out', 16, 0, 1); $pon2 = $this->puertos($olt, 'out', 16, 0, 2);
        DB::table('mapared_devices_ports')->where('id', $pon1[0])->update(['zone' => 'Z1']);

        // Datos colgados: conexión puerto-puerto, hilo y medición.
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => MapaRedDevicePort::class, 'from_id' => $cobre[0], 'to_type' => MapaRedDevicePort::class, 'to_id' => $pon1[1], 'from_element' => 'port', 'to_element' => 'port', 'layer_id' => $this->layer]);
        $cab = DB::table('mapared_cables')->insertGetId(['nombre' => 'CAB-INV', 'numero_hilos' => 2, 'hilos_por_buffer' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $hil = DB::table('mapared_hilos')->where('cable_id', $cab)->value('id') ?? DB::table('mapared_hilos')->insertGetId(['cable_id' => $cab, 'buffer' => 1, 'numero' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $this->layer, 'cable_id' => $cab, 'hilo_id' => $hil, 'device_port_id' => $pon2[0], 'estado' => 'asignada']);
        DB::table('mapared_mediciones_potencia')->insert(['layer_id' => $this->layer, 'puerto_id' => $pon2[1], 'dbm' => -20, 'longitud_onda' => 1310, 'medido_at' => now()]);

        $tablas = ['mapared_devices', 'mapared_devices_ports', 'mapared_devices_ports_connections', 'mapared_asignaciones_hilo', 'mapared_mediciones_potencia'];
        $antes = array_map(fn ($t) => DB::table($t)->orderBy('id')->get()->toArray(), $tablas);

        $svc = app(DisposicionInventarioService::class);
        $r = $svc->equipos(null, $this->layer);

        $this->assertSame('1 bahía de 12', $this->porId($r, $odf12)['dibujo']);
        $this->assertSame('2 bahías', $this->porId($r, $odf2)['dibujo']);
        $this->assertSame('2 bahías de 8', $this->porId($r, $odf8)['dibujo']);
        $this->assertSame('cuadrícula 12×4 +buffer', $this->porId($r, $odfCuad)['dibujo']);
        $this->assertTrue($this->porId($r, $odfCuad)['config_nueva']);
        $this->assertFalse($this->porId($r, $odf12)['config_nueva']);

        $s = $this->porId($r, $sw);
        $this->assertSame('1 bahía de 10 columnas (consola aparte)', $s['dibujo']);
        $this->assertFalse($s['en_rack']);
        $this->assertSame(29, $s['puertos']);
        $this->assertSame(28, $s['puertos_datos']);
        $this->assertSame(4, $s['repetidos']);
        $this->assertSame(1, $s['conectados']);
        $this->assertSame('motor de disposición', $this->porId($r, $swNuevo)['dibujo']);
        $this->assertSame('1 bahía de 10 columnas (consola mezclada)', $this->porId($r, $rt)['dibujo']);

        $o = $this->porId($r, $olt);
        $this->assertSame('chasis con 2 tarjetas (1 «15 ← 0»)', $o['dibujo']);
        $this->assertTrue($o['config_nueva']);
        $this->assertSame(0, $o['primera_tarjeta']);
        $this->assertSame(32, $o['puertos']);
        $this->assertSame(0, $o['repetidos']);
        $this->assertSame(1, $o['con_zona']);
        $this->assertSame(1, $o['hilos']);
        $this->assertSame(1, $o['con_mediciones']);
        $this->assertSame(1, $o['conectados']);

        $res = $svc->resumen($r);
        $this->assertSame(4, $res['organizer']['equipos']);
        $this->assertSame(2, $res['switch']['equipos']);

        $this->assertCount(1, $svc->equipos('olt', $this->layer));

        // El comando imprime la tabla y no escribe nada en las tablas del mapa.
        $this->artisan('mapared:disposicion-inventario', ['--site' => $this->layer, '--tipo' => 'olt'])->assertExitCode(0);
        $despues = array_map(fn ($t) => DB::table($t)->orderBy('id')->get()->toArray(), $tablas);
        $this->assertEquals($antes, $despues);
    }
}
