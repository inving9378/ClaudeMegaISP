<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Services\ReconfigurarDisposicionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * #1668 (S2 de #1666) — reconfigurar disposición, modo SOLO REDIBUJAR. Equipos sintéticos dentro de una transacción.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class DisposicionReconfigurarTest extends TestCase
{
    use DatabaseTransactions;

    private array $respaldos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    protected function tearDown(): void
    {
        foreach ($this->respaldos as $f) {
            File::delete($f);
        }
        parent::tearDown();
    }

    private function equipo(string $tipo, array $data, array $porTipo, array $extra = []): MapaRedDevice
    {
        $now = now()->toDateTimeString();
        $id = DB::table('mapared_devices')->insertGetId($extra + [
            'name' => 'PRUEBA-'.$tipo, 'type' => $tipo, 'position_x' => 1, 'position_y' => 1,
            'data' => json_encode($data), 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($porTipo as $t => $n) {
            for ($i = 1; $i <= $n; $i++) {
                DB::table('mapared_devices_ports')->insert(['name' => "$i", 'type' => $t, 'vista' => 'atras', 'device_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        return MapaRedDevice::find($id);
    }

    private function conectar(MapaRedDevice $e): void
    {
        $p = MapaRedDevicePort::where('device_id', $e->id)->orderBy('id')->take(2)->pluck('id');
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-RECONF', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $layer = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'site', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]), 'data' => json_encode([]),
            'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mapared_devices_ports_connections')->insert(['layer_id' => $layer] + [
            'from_type' => MapaRedDevicePort::class, 'from_id' => $p[0], 'to_type' => MapaRedDevicePort::class, 'to_id' => $p[1],
            'from_element' => 'x', 'to_element' => 'x', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_dry_run_no_escribe(): void
    {
        $e = $this->equipo('organizer', ['columns' => 12, 'rows' => 4], ['in' => 48, 'out' => 48]);
        $antes = DB::table('mapared_devices')->where('id', $e->id)->value('data');
        $this->artisan('mapared:disposicion-reconfigurar', ['--ids' => (string) $e->id])->assertExitCode(0);
        $this->assertSame($antes, DB::table('mapared_devices')->where('id', $e->id)->value('data'));
    }

    public function test_aplicar_solo_data_puertos_conexiones_y_u_intactos_y_deshacer(): void
    {
        $e = $this->equipo('organizer', ['columns' => 12, 'rows' => 4, 'otra' => 'x'], ['in' => 48, 'out' => 48], ['rack_u' => 3, 'alto_u' => 1]);
        $this->conectar($e);
        $svc = app(ReconfigurarDisposicionService::class);
        $huella = $svc->huella($e->id);
        $dataAntes = $e->data;

        $r = $svc->aplicar([$e]);
        $this->respaldos[] = $r['archivo'];
        $this->assertSame('aplicado', $r['equipos'][$e->id]);
        $this->assertFileExists($r['archivo']);

        $f = MapaRedDevice::find($e->id);
        $this->assertTrue($f->data['cuadricula']);
        $this->assertTrue($f->data['buffer12']);
        $this->assertSame('tia598_12', $f->data['colores_hilo']);
        $this->assertSame('x', $f->data['otra']);
        $this->assertSame($huella, $svc->huella($e->id));
        $this->assertSame(3, (int) $f->rack_u);
        $this->assertSame(1, (int) $f->alto_u);
        $this->assertGreaterThan(0, DB::table('mapared_historial')->where('entidad_id', $e->id)->where('campo', 'data')->count());

        $d = $svc->deshacer($r['archivo']);
        $this->assertSame('restaurado', $d['equipos'][$e->id]);
        $this->assertEquals($dataAntes, MapaRedDevice::find($e->id)->data);
        $this->assertSame($huella, $svc->huella($e->id));
    }

    public function test_switch_grande_propone_dos_filas(): void
    {
        $e = $this->equipo('switch', [], ['in' => 48]);
        $p = app(ReconfigurarDisposicionService::class)->propuesta($e);
        $this->assertSame('cambia', $p['estado']);
        $this->assertSame(2, $p['nuevo']['disposicion']['filas']);
        $chico = $this->equipo('router', [], ['in' => 8]);
        $this->assertSame(1, app(ReconfigurarDisposicionService::class)->propuesta($chico)['nuevo']['disposicion']['filas']);
        // Arriba de 12 por fila el puerto quedaría bajo el mínimo: 18 de datos → 2 filas de 9.
        $medio = $this->equipo('switch', [], ['in' => 18]);
        $this->assertSame(2, app(ReconfigurarDisposicionService::class)->propuesta($medio)['nuevo']['disposicion']['filas']);
    }

    public function test_olt_se_informa_con_su_sentido_y_primera_tarjeta(): void
    {
        $olt = $this->equipo('olt', ['service_cards' => [['order' => 'asc'], ['order' => 'desc']], 'primera_tarjeta' => 0], ['out' => 4]);
        $p = app(ReconfigurarDisposicionService::class)->propuesta($olt);
        $this->assertSame('informativo', $p['estado']);
        $this->assertStringContainsString('Tarjetas: 2 (1 con sentido «15 ← 0»)', $p['info']);
        $this->assertStringContainsString('primera tarjeta: 0', $p['info']);
    }

    /** #2029: la regla por número de tarjetas es solo el valor por defecto, marcado como supuesto; lo confirmado no se pisa. */
    public function test_olt_primera_tarjeta_por_defecto_queda_como_supuesto(): void
    {
        $svc = app(ReconfigurarDisposicionService::class);
        $tarjetas = fn (int $n) => array_fill(0, $n, ['order' => 'asc']);
        foreach ([2 => 0, 5 => 1] as $n => $esperada) {
            $olt = $this->equipo('olt', ['service_cards' => $tarjetas($n)], ['out' => 4]);
            $antes = $olt->data;
            $r = $svc->aplicar([$olt]);
            $this->respaldos[] = $r['archivo'];
            $data = MapaRedDevice::find($olt->id)->data;
            $this->assertSame($esperada, $data['primera_tarjeta']);
            $this->assertTrue($data['primera_tarjeta_supuesta']);
            $this->assertSame('sin_cambio', $svc->propuesta(MapaRedDevice::find($olt->id))['estado']);
            $svc->deshacer($r['archivo']);
            $this->assertEquals($antes, MapaRedDevice::find($olt->id)->data);
        }
        // Confirmada (sin marca, o marca en false): no se toca.
        foreach ([[], ['primera_tarjeta_supuesta' => false]] as $marca) {
            $olt = $this->equipo('olt', $marca + ['service_cards' => $tarjetas(2), 'primera_tarjeta' => 1], ['out' => 4]);
            $this->assertSame('informativo', $svc->propuesta($olt)['estado']);
        }
    }

    /** #2029: cambiar el número en el formulario quita la marca; guardar sin cambiarlo la conserva. */
    public function test_formulario_quita_el_supuesto_solo_si_se_corrige(): void
    {
        $data = ['service_cards' => [['order' => 'asc']], 'primera_tarjeta' => 1, 'primera_tarjeta_supuesta' => true];
        $olt = $this->equipo('olt', $data, ['out' => 4]);
        $metodo = new \ReflectionMethod(\App\Modules\Addons\MapaRed\Controllers\DevicesController::class, 'sinSupuestoCorregido');
        $metodo->setAccessible(true);
        $c = app(\App\Modules\Addons\MapaRed\Controllers\DevicesController::class);
        $igual = $metodo->invoke($c, $olt, ['data' => $data]);
        $this->assertTrue($igual['data']['primera_tarjeta_supuesta']);
        $corregido = $metodo->invoke($c, $olt, ['data' => ['primera_tarjeta' => 0] + $data]);
        $this->assertArrayNotHasKey('primera_tarjeta_supuesta', $corregido['data']);
    }

    public function test_equipo_ambiguo_se_omite_y_no_se_escribe(): void
    {
        $e = $this->equipo('organizer', ['columns' => 4, 'rows' => 2], ['in' => 48, 'out' => 48]);
        $antes = DB::table('mapared_devices')->where('id', $e->id)->value('data');
        $r = app(ReconfigurarDisposicionService::class)->aplicar([$e]);
        $this->assertStringStartsWith('omitido', $r['equipos'][$e->id]);
        $this->assertNull($r['archivo']);
        $this->assertSame($antes, DB::table('mapared_devices')->where('id', $e->id)->value('data'));
    }

    public function test_aviso_de_u_sin_cambiar_u(): void
    {
        $e = $this->equipo('organizer', ['columns' => 12, 'rows' => 12], ['in' => 144, 'out' => 144], ['rack_u' => 1, 'alto_u' => 1]);
        $p = app(ReconfigurarDisposicionService::class)->propuesta($e);
        $this->assertNotNull($p['aviso_u']);
        $r = app(ReconfigurarDisposicionService::class)->aplicar([$e]);
        $this->respaldos[] = $r['archivo'];
        $this->assertSame(1, (int) MapaRedDevice::find($e->id)->alto_u);
    }

    /** #1761: crece hacia U libres debajo (sin mover a nadie), o compacta si no hay; deshacer restaura las U. */
    public function test_ajustar_u_crece_hacia_libres_o_usa_compacta(): void
    {
        $now = now()->toDateTimeString();
        $rackId = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-rack', 'type' => 'rack', 'capacidad_u' => 42, 'position_x' => 1, 'position_y' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $svc = app(ReconfigurarDisposicionService::class);
        $datos = ['columns' => 12, 'rows' => 8];
        $puertos = ['in' => 96, 'out' => 96];
        $necesarias = \App\Modules\Addons\MapaRed\Support\DisposicionRack::uParaCuadricula(8, 12, true);
        $compacta = \App\Modules\Addons\MapaRed\Support\DisposicionRack::uParaCuadricula(8, 12, true, false);

        // Con U libres debajo: crece y no toca al vecino.
        $a = $this->equipo('organizer', $datos, $puertos, ['parent_id' => $rackId, 'rack_u' => 1, 'alto_u' => 1]);
        $vecino = $this->equipo('switch', [], ['in' => 4], ['parent_id' => $rackId, 'rack_u' => 20, 'alto_u' => 1]);
        $p = $svc->propuesta($a, ['ajustar_u' => true]);
        $this->assertSame($necesarias, $p['alto_nuevo']);
        $this->assertNull($p['aviso_u']);
        $r = $svc->aplicar([$a], null, ['ajustar_u' => true]);
        $this->respaldos[] = $r['archivo'];
        $this->assertSame($necesarias, (int) MapaRedDevice::find($a->id)->alto_u);
        $this->assertSame(20, (int) MapaRedDevice::find($vecino->id)->rack_u);
        $svc->deshacer($r['archivo']);
        $this->assertSame(1, (int) MapaRedDevice::find($a->id)->alto_u);

        // Sin U libres debajo: versión compacta si cabe en las actuales; si no, solo avisa.
        $b = $this->equipo('organizer', $datos, $puertos, ['parent_id' => $rackId, 'rack_u' => 10, 'alto_u' => $compacta]);
        $this->equipo('switch', [], ['in' => 4], ['parent_id' => $rackId, 'rack_u' => 10 + $compacta, 'alto_u' => 1]);
        $pb = $svc->propuesta($b, ['ajustar_u' => true]);
        $this->assertNull($pb['alto_nuevo']);
        $this->assertFalse($pb['nuevo']['fibras_abajo']);
        $this->assertNull($pb['aviso_u']);

        $c = $this->equipo('organizer', $datos, $puertos, ['parent_id' => $rackId, 'rack_u' => 30, 'alto_u' => 1]);
        $this->equipo('switch', [], ['in' => 4], ['parent_id' => $rackId, 'rack_u' => 31, 'alto_u' => 1]);
        $pc = $svc->propuesta($c, ['ajustar_u' => true]);
        $this->assertNotNull($pc['aviso_u']);
    }
}
