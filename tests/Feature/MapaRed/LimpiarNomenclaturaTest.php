<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Addons\MapaRed\Services\LimpiarNomenclaturaService;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use App\Modules\Core\Clientes\Services\PuertoNoDisponible;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3128 — limpieza de descuadres (mapa > catálogo > a mano) y asignación con candado. Datos inventados. */
class LimpiarNomenclaturaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function caja(array $data = [], string $nombre = 'Caja prueba'): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => 'network', 'coords' => '[]',
            'dialog' => 'service_box', 'data' => json_encode($data + ['name' => $nombre]), 'text' => $nombre, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fila(string $nombre, ?int $caja = null, ?int $cliente = null): int
    {
        return Nomenclature::forceCreate(['name' => $nombre, 'mapared_layer_id' => $caja, 'client_id' => $cliente])->id;
    }

    /** @return array{0:int,1:int} [clients.id, client_main_information.id] */
    private function cliente(?string $ficha = null): array
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);
        $c = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        $cmi = DB::table('client_main_information')->insertGetId(['client_id' => $c, 'name' => 'Prueba', 'user' => "p{$c}", 'estado' => 'Activo', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_additional_information')->insert(['client_id' => $c, 'box_nomenclator' => $ficha, 'created_at' => now(), 'updated_at' => now()]);

        return [$c, $cmi];
    }

    private function conectar(int $caja, int $salida, int $cmi): void
    {
        DB::table('mapared_caja_salidas')->insert(['layer_id' => $caja, 'splitter_id' => $caja, 'salida' => $salida, 'estado' => 'ocupada', 'cliente_id' => $cmi]);
    }

    private function dueno(int $fila): ?int
    {
        $v = DB::table('nomenclatures')->where('id', $fila)->value('client_id');

        return $v === null ? null : (int) $v;
    }

    private function ficha(int $cliente): ?string
    {
        return DB::table('client_additional_information')->where('client_id', $cliente)->value('box_nomenclator');
    }

    public function test_manda_el_mapa_la_simulacion_no_escribe_y_el_lote_se_revierte(): void
    {
        $caja = $this->caja(['distrito' => 1, 'zona' => 900, 'caja' => 1]);
        [$c, $cmi] = $this->cliente('texto viejo');
        $vieja = $this->fila('D1Z900C1:1', $caja, $c);
        $delMapa = $this->fila('D1Z900C1:2', $caja);
        $this->conectar($caja, 2, $cmi);
        $svc = app(LimpiarNomenclaturaService::class);

        $seco = $svc->ejecutar(false);
        $this->assertSame(1, $seco['cambios']['catalogo_asignado']);
        $this->assertSame([$c, null, 'texto viejo'], [$this->dueno($vieja), $this->dueno($delMapa), $this->ficha($c)]);
        $this->assertSame(0, DB::table(LimpiarNomenclaturaService::REGISTRO)->count());

        $r = $svc->ejecutar(true);
        $this->assertSame([null, $c, (string) $delMapa], [$this->dueno($vieja), $this->dueno($delMapa), $this->ficha($c)]);

        $this->assertSame(['revertidos' => 3, 'omitidos' => 0], $svc->revertir($r['lote']));
        $this->assertSame([$c, null, 'texto viejo'], [$this->dueno($vieja), $this->dueno($delMapa), $this->ficha($c)]);
    }

    public function test_sin_mapa_manda_el_catalogo_y_lo_dudoso_no_se_toca(): void
    {
        $caja = $this->caja(['distrito' => 1, 'zona' => 901, 'caja' => 1]);
        [$solo] = $this->cliente('999999');
        $unica = $this->fila('D1Z901C1:1', $caja, $solo);
        [$doble] = $this->cliente('texto');
        $a = $this->fila('D1Z901C1:2', $caja, $doble);
        $b = $this->fila('D1Z901C1:3', $caja, $doble);
        [$sinNada] = $this->cliente('solo ficha');
        [$otro, $cmiOtro] = $this->cliente();
        [$dueno] = $this->cliente();
        $ocupada = $this->fila('D1Z901C1:4', $caja, $dueno);
        $this->conectar($caja, 4, $cmiOtro);

        $r = app(LimpiarNomenclaturaService::class)->ejecutar(true);

        $this->assertSame((string) $unica, $this->ficha($solo));
        $this->assertSame([$doble, $doble, 'texto'], [$this->dueno($a), $this->dueno($b), $this->ficha($doble)]);
        $this->assertSame('solo ficha', $this->ficha($sinNada));
        $this->assertSame($dueno, $this->dueno($ocupada));
        $motivos = array_column($r['manual'], 0, 2);
        $this->assertSame('cliente_con_varias_nomenclaturas', $motivos[$doble]);
        $this->assertSame('solo_en_la_ficha', $motivos[$sinNada]);
        $this->assertSame('puerto_del_mapa_ocupado_en_catalogo', $motivos[$otro]);
        $this->assertSame('puerto_del_catalogo_ocupado_en_mapa', $motivos[$dueno]);
    }

    public function test_completa_distrito_y_zona_de_la_caja_y_liga_las_filas(): void
    {
        $caja = $this->caja([], 'D2Z902C7');
        $f = $this->fila('D2Z902C7:1');

        app(LimpiarNomenclaturaService::class)->ejecutar(true);

        $this->assertSame($caja, (int) DB::table('nomenclatures')->where('id', $f)->value('mapared_layer_id'));
        $data = json_decode(DB::table('mapared_layers')->where('id', $caja)->value('data'), true);
        $this->assertSame([2, 902, 7], [$data['distrito'], $data['zona'], $data['caja']]);
    }

    public function test_asignar_fila_actualiza_ficha_libera_la_anterior_y_no_pisa(): void
    {
        [$a] = $this->cliente();
        [$b] = $this->cliente();
        $vieja = $this->fila('DX9Z1C1:1', null, $a);
        $nueva = $this->fila('DX9Z1C1:2');
        $servicio = app(BuscadorNomenclaturaService::class);

        $servicio->asignarFila($nueva, $a);
        $this->assertSame([null, $a, (string) $nueva], [$this->dueno($vieja), $this->dueno($nueva), $this->ficha($a)]);

        $this->expectException(PuertoNoDisponible::class);
        $servicio->asignarFila($nueva, $b);
    }
}
