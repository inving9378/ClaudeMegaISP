<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Services\ReacomodarURackService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * #2789 — reacomodo de U por rack. Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ReacomodarURackTest extends TestCase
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

    private function nuevo(string $tipo, array $data, array $extra = []): MapaRedDevice
    {
        $now = now()->toDateTimeString();
        $id = DB::table('mapared_devices')->insertGetId($extra + [
            'name' => 'PRUEBA-'.$tipo, 'type' => $tipo, 'position_x' => 1, 'position_y' => 1,
            'data' => json_encode($data), 'created_at' => $now, 'updated_at' => $now,
        ]);

        return MapaRedDevice::find($id);
    }

    /** Rack con 4 ODF de 8×12 en 4 U y 2 de 1×12 en 1 U (buffer o no). */
    private function rack(bool $buffer = true, int $capacidad = 42): MapaRedDevice
    {
        $rack = $this->nuevo('rack', [], ['capacidad_u' => $capacidad]);
        $u = 1;
        foreach ([[8, 4], [8, 4], [8, 4], [8, 4], [1, 1], [1, 1]] as [$filas, $alto]) {
            $this->nuevo('organizer', ['cuadricula' => true, 'buffer12' => $buffer, 'columns' => 12, 'rows' => $filas, 'colores_hilo' => true, 'fibras_abajo' => true],
                ['parent_id' => $rack->id, 'rack_u' => $u, 'alto_u' => $alto]);
            $u += $alto;
        }

        return $rack;
    }

    private function pares(MapaRedDevice $rack): array
    {
        return MapaRedDevice::where('parent_id', $rack->id)->orderBy('id')->get()->map(fn ($h) => [(int) $h->rack_u, (int) $h->alto_u])->all();
    }

    public function test_apila_6_6_6_6_2_2_contiguos_en_el_mismo_orden(): void
    {
        $rack = $this->rack();
        $r = (new ReacomodarURackService)->aplicar($rack);
        $this->respaldos[] = $r['archivo'];
        $this->assertNull($r['error']);
        $this->assertSame([[1, 6], [7, 6], [13, 6], [19, 6], [25, 2], [27, 2]], $this->pares($rack));
    }

    public function test_deshacer_restaura(): void
    {
        $rack = $this->rack();
        $antes = $this->pares($rack);
        $svc = new ReacomodarURackService;
        $r = $svc->aplicar($rack);
        $this->respaldos[] = $r['archivo'];
        $this->assertNotSame($antes, $this->pares($rack));
        $this->assertNull($svc->deshacer($r['archivo'])['error']);
        $this->assertSame($antes, $this->pares($rack));
    }

    public function test_sin_capacidad_no_escribe(): void
    {
        $rack = $this->rack(true, 20);
        $antes = $this->pares($rack);
        $r = (new ReacomodarURackService)->aplicar($rack);
        $this->assertNotNull($r['error']);
        $this->assertNull($r['archivo']);
        $this->assertSame($antes, $this->pares($rack));
    }

    public function test_rack_sin_odf_por_buffer_no_cambia(): void
    {
        $rack = $this->rack(false);
        $antes = $this->pares($rack);
        $svc = new ReacomodarURackService;
        $this->assertSame('omitido', $svc->propuesta($rack)['estado']);
        $r = $svc->aplicar($rack);
        $this->assertNull($r['archivo']);
        $this->assertSame($antes, $this->pares($rack));
    }

    /** #2792: con solo-odf el switch conserva su U y los ODF se apilan en los huecos libres. */
    public function test_solo_odf_no_mueve_switches(): void
    {
        $rack = $this->nuevo('rack', [], ['capacidad_u' => 42]);
        $sw = $this->nuevo('switch', [], ['parent_id' => $rack->id, 'rack_u' => 1, 'alto_u' => 1]);
        foreach ([[10, 6], [20, 2]] as [$u, $filas]) {
            $this->nuevo('organizer', ['cuadricula' => true, 'buffer12' => true, 'columns' => 12, 'rows' => $filas === 6 ? 8 : 1, 'fibras_abajo' => true],
                ['parent_id' => $rack->id, 'rack_u' => $u, 'alto_u' => $filas]);
        }
        $r = (new ReacomodarURackService)->aplicar($rack, true);
        $this->respaldos[] = $r['archivo'];
        $this->assertNull($r['error']);
        $this->assertSame([1, 1], [(int) $sw->fresh()->rack_u, (int) $sw->fresh()->alto_u]);
        $this->assertSame([[1, 1], [2, 6], [8, 2]], $this->pares($rack));
    }

    /** Site y rack inventados para correr el comando por nombre. */
    private function rackEnSite(): MapaRedDevice
    {
        $now = now()->toDateTimeString();
        $site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'dialog' => 'site', 'text' => 'PRUEBA-SITE-U', 'route' => '', 'icon' => '', 'label' => '',
            'coords' => '[]', 'data' => json_encode(['name' => 'PRUEBA-SITE-U']), 'lat' => 0, 'lng' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $rack = $this->rack();
        DB::table('mapared_devices')->where('id', $rack->id)->update(['layer_id' => $site, 'name' => 'PRUEBA-RACK-U']);

        return $rack->fresh();
    }

    private function correr(array $extra = []): int
    {
        return Artisan::call('mapared:reacomodar-u-rack', ['--site' => 'PRUEBA-SITE-U', '--rack' => 'PRUEBA-RACK-U'] + $extra);
    }

    public function test_comando_sin_aplicar_no_cambia_nada(): void
    {
        $rack = $this->rackEnSite();
        $antes = $this->pares($rack);
        $this->assertSame(0, $this->correr());
        $this->assertStringContainsString('Vista previa: no se escribió nada', Artisan::output());
        $this->assertSame($antes, $this->pares($rack));
    }

    public function test_comando_con_aplicar_cambia_solo_rack_u_y_alto_u(): void
    {
        $rack = $this->rackEnSite();
        $nombres = MapaRedDevice::where('parent_id', $rack->id)->orderBy('id')->pluck('name', 'id')->all();
        $this->assertSame(0, $this->correr(['--aplicar' => true]));
        $salida = Artisan::output();
        preg_match('/Respaldo: (\S+)/', $salida, $m);
        if (! empty($m[1]) && is_file($m[1])) {
            $this->respaldos[] = $m[1];
        }
        $this->assertSame([[1, 6], [7, 6], [13, 6], [19, 6], [25, 2], [27, 2]], $this->pares($rack));
        $this->assertSame($nombres, MapaRedDevice::where('parent_id', $rack->id)->orderBy('id')->pluck('name', 'id')->all());
        $this->assertSame(42, (int) $rack->fresh()->capacidad_u);
    }

    public function test_candado_de_produccion_sigue_exigido_para_aplicar(): void
    {
        $rack = $this->rackEnSite();
        Artisan::call('list');
        config(['mapared.aplicar_produccion.permitir' => false, 'mapared.aplicar_produccion.bitacora' => '']);
        $this->app['env'] = 'production';
        $antes = $this->pares($rack);
        $this->assertSame(1, $this->correr(['--aplicar' => true]));
        $salida = Artisan::output();
        $this->assertStringContainsString('No se escribió nada: entorno protegido', $salida);
        $this->assertStringContainsString('--confirmar-produccion', $salida);
        $this->assertSame($antes, $this->pares($rack));
        // La vista previa sigue permitida en entorno protegido.
        $this->assertSame(0, $this->correr());
        $this->assertSame($antes, $this->pares($rack));
    }
}
