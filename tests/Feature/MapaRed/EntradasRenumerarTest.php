<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3276 — mapared:entradas-renumerar. Datos sintéticos; correr SOLO por nombre de archivo. */
class EntradasRenumerarTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // Carpeta propia de la prueba: borrar la real se llevaba el respaldo de una renumeración aplicada.
        config(['mapared.renumerar_dir' => sys_get_temp_dir().'/megaisp-prueba-renumerar-'.getmypid()]);
        array_map('unlink', glob($this->dir().'/*') ?: []);
        $this->site = $this->capa('site');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir().'/*') ?: []);
        parent::tearDown();
    }

    private function dir(): string
    {
        return (string) config('mapared.renumerar_dir');
    }

    private function capa(string $dialog, string $tipo = 'marker'): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => $tipo, 'dialog' => $dialog, 'text' => 'PRUEBA', 'route' => '', 'icon' => '',
            'label' => '', 'coords' => $tipo === 'polyline' ? json_encode([[0, 0], [0, 1]]) : '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0]);
    }

    /** @return array{0:int,1:int} [cable, hilo] */
    private function cable(): array
    {
        $l = $this->capa('fiber', 'polyline');

        return [$l, DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l])];
    }

    private function fila(int $caja, int $cable, int $input): int
    {
        return DB::table('mapared_layers_routes')->insertGetId(['layer_id' => $caja, 'route_id' => $cable, 'input' => $input, 'lado' => 'der', 'orden' => 1]);
    }

    private function port(string $tipoEquipo, string $tipo, int $caja): int
    {
        $d = DB::table('mapared_devices')->insertGetId(['name' => $tipoEquipo, 'type' => $tipoEquipo, 'layer_id' => $caja]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $tipo, 'device_id' => $d]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0, ?int $ra = null, ?int $rb = null): int
    {
        return DB::table('mapared_devices_ports_connections')->insertGetId(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b,
            'from_element' => $ra ? "polyline-port-{$a}-{$ra}" : 'a'.$a, 'to_element' => $rb ? "polyline-port-{$b}-{$rb}" : 'b'.$b,
            'from_route_id' => $ra, 'to_route_id' => $rb, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    /** PON → ODF → hilo, en el site (entrada 1 del cable). */
    private function luz(int $cable, int $hilo): void
    {
        $this->fila($this->site, $cable, 1);
        $pon = $this->port('olt', 'out', $this->site);
        $odf = $this->port('odf', 'in', $this->site);
        $this->une(P::class, $pon, P::class, $odf, $this->site);
        $this->une(P::class, $odf, F::class, $hilo, $this->site, 0, 1);
    }

    /** Caja con derivación (entrada 1), troncal que llega (2) y su continuidad (3). */
    private function caja(bool $conLuz = true): array
    {
        $caja = $this->capa('junction_box');
        [$c, $hc] = $this->cable();
        [$a, $ha] = $this->cable();
        [$b, $hb] = $this->cable();
        if ($conLuz) {
            $this->luz($a, $ha);
        }
        $ids = ['c' => $this->fila($caja, $c, 1), 'a' => $this->fila($caja, $a, 2), 'b' => $this->fila($caja, $b, 3)];
        $union = $this->une(F::class, $ha, F::class, $hb, $caja, 2, 3, $ids['a'], $ids['b']);
        $corte = DB::table('mapared_fibers_cut')->insertGetId(['fiber_id' => $hb, 'layer_id' => $caja, 'state' => 'open', 'current_input' => 3, 'route_id' => $ids['b']]);

        return compact('caja', 'ids', 'union', 'corte', 'a', 'ha');
    }

    private function estado(int $caja): array
    {
        $f = fn ($q) => $q->where('layer_id', $caja)->orderBy('id')->get()->map(fn ($r) => array_diff_key((array) $r, ['updated_at' => 1]))->all();

        return [
            'entradas' => $f(DB::table('mapared_layers_routes')),
            'uniones' => $f(DB::table('mapared_devices_ports_connections')),
            'cortes' => $f(DB::table('mapared_fibers_cut')),
        ];
    }

    private function correr(int $caja, array $extra = []): void
    {
        $this->artisan('mapared:entradas-renumerar', ['--caja' => [$caja]] + $extra)->assertExitCode(0);
    }

    private function inputs(int $caja): array
    {
        return DB::table('mapared_layers_routes')->where('layer_id', $caja)->orderBy('id')->pluck('input', 'id')->all();
    }

    private function csv(string $tipo): string
    {
        return implode('', array_map('file_get_contents', glob($this->dir()."/{$tipo}-*.csv") ?: []));
    }

    public function test_simula_aplica_y_revierte(): void
    {
        ['caja' => $caja, 'ids' => $ids, 'union' => $union, 'corte' => $corte] = $this->caja();
        $antes = $this->estado($caja);

        $this->correr($caja);
        $this->assertSame($antes, $this->estado($caja));
        $this->assertStringContainsString("$caja,{$ids['a']}", $this->csv('cambios'));
        $this->assertEmpty(glob($this->dir().'/respaldo-*'));

        $this->correr($caja, ['--aplicar' => true]);
        $this->assertSame([$ids['c'] => 3, $ids['a'] => 1, $ids['b'] => 2], $this->inputs($caja));
        $u = DB::table('mapared_devices_ports_connections')->find($union);
        $this->assertSame([1, 2], [(int) $u->from_input, (int) $u->to_input]);
        $this->assertSame(2, (int) DB::table('mapared_fibers_cut')->where('id', $corte)->value('current_input'));
        $this->assertNull(DB::table('mapared_layers_routes')->where('id', $ids['a'])->value('lado'));
        $this->assertSame([$ids['c'] => 1, $ids['a'] => 2, $ids['b'] => 3],
            DB::table('mapared_layers_routes')->where('layer_id', $caja)->orderBy('id')->pluck('input_anterior', 'id')->all());

        $this->correr($caja, ['--deshacer' => true]);
        $this->assertSame($antes, $this->estado($caja));
    }

    public function test_sin_traza_no_se_toca_y_va_a_revisar(): void
    {
        ['caja' => $caja] = $this->caja(false);
        $antes = $this->estado($caja);

        $this->correr($caja, ['--aplicar' => true]);

        $this->assertSame($antes, $this->estado($caja));
        $this->assertStringContainsString("$caja,\"sin luz desde el site\"", $this->csv('revisar'));
    }

    public function test_une_la_entrada_capturada_dos_veces_y_revierte(): void
    {
        ['caja' => $caja, 'ids' => $ids, 'union' => $union, 'a' => $a] = $this->caja();
        $doble = $this->fila($caja, $a, 2);
        DB::table('mapared_devices_ports_connections')->where('id', $union)
            ->update(['from_route_id' => $doble, 'from_element' => "polyline-port-9-{$doble}"]);
        $antes = $this->estado($caja);

        $this->correr($caja, ['--aplicar' => true]);

        $this->assertSame([$ids['c'] => 3, $ids['a'] => 1, $ids['b'] => 2], $this->inputs($caja));
        $u = DB::table('mapared_devices_ports_connections')->find($union);
        $this->assertSame([$ids['a'], "polyline-port-9-{$ids['a']}", 1], [(int) $u->from_route_id, $u->from_element, (int) $u->from_input]);

        $this->correr($caja, ['--deshacer' => true]);
        $this->assertSame($antes, $this->estado($caja));
    }

    public function test_no_invierte_los_segmentos_de_un_cable_que_pasa(): void
    {
        $caja = $this->capa('junction_box');
        [$a, $ha] = $this->cable();
        $this->luz($a, $ha);
        $menor = $this->fila($caja, $a, 3);
        $mayor = $this->fila($caja, $a, 4);
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $ha, 'layer_id' => $caja, 'state' => 'open', 'current_input' => 3]);
        // Con la luz por el lado inicial (menor) queda 1 y 2 en el mismo orden.
        $splitter = $this->port('splitter', 'in', $caja);
        $union = $this->une(F::class, $ha, P::class, $splitter, $caja, 3);

        $this->correr($caja, ['--aplicar' => true]);
        $this->assertSame([$menor => 1, $mayor => 2], $this->inputs($caja));
        $this->assertSame(1, (int) DB::table('mapared_devices_ports_connections')->where('id', $union)->value('from_input'));
    }
}
