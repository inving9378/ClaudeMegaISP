<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\CajasZonaPropuestaService;
use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #4408 — CajasZonaPropuestaService: propuesta, choque y pendientes. Solo lectura; cajas inventadas, creadas por la prueba. */
class CajasZonaPropuestaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $nombre, string $dialog = 'service_box'): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => $dialog, 'data' => json_encode(['name' => $nombre]),
        ]);
    }

    private function servicio(array $puertosPon = []): CajasZonaPropuestaService
    {
        $ruta = $this->createMock(RutaLuzService::class);
        $ruta->method('haciaCaja')->willReturn(['puertos_pon' => $puertosPon]);

        return new CajasZonaPropuestaService($ruta);
    }

    private function filas(array $r): array
    {
        return collect($r['items'])->keyBy('caja_id')->all();
    }

    public function test_propuesta_de_caja_con_patron_sugiere_el_siguiente_numero_de_su_zona(): void
    {
        $a = $this->caja('QXZ9C1');
        $this->caja('QXZ9C3', 'junction_box');

        $r = $this->servicio()->propuesta($a);

        $this->assertSame('QXZ9', $r['zona']);
        $this->assertSame('QXZ9C4', $r['propuesta']);
        $this->assertFalse($r['zona_sin_determinar']);
    }

    public function test_propuesta_sin_patron_y_sin_ruta_queda_sin_determinar(): void
    {
        $libre = $this->caja('nombre libre');

        $r = $this->servicio()->propuesta($libre);

        $this->assertNull($r['zona']);
        $this->assertNull($r['propuesta']);
        $this->assertTrue($r['zona_sin_determinar']);
    }

    public function test_propuesta_no_escribe_en_la_base(): void
    {
        $a = $this->caja('QXZ9C1');
        $antes = DB::table('mapared_layers')->orderBy('id')->get()->toArray();

        $this->servicio()->propuesta($a);

        $this->assertEquals($antes, DB::table('mapared_layers')->orderBy('id')->get()->toArray());
    }

    public function test_choque_devuelve_la_otra_caja_con_el_mismo_numero_en_la_zona(): void
    {
        $a = $this->caja('QXZ9C2');
        $b = $this->caja('QXZ9C5');

        $this->assertSame($a, $this->servicio()->choque($b, 'QXZ9C2'));
    }

    public function test_choque_ignora_otra_zona_la_propia_caja_y_nombres_sin_patron(): void
    {
        $a = $this->caja('QXZ9C2');
        $this->caja('QXZ8C2');

        $this->assertNull($this->servicio()->choque($a, 'QXZ9C2'), 'La propia caja no choca consigo misma');
        $this->assertNull($this->servicio()->choque($a, 'QXZ7C2'), 'Otra zona no choca');
        $this->assertNull($this->servicio()->choque($a, 'sin patron'));
    }

    public function test_pendientes_lista_sin_patron_y_repetidas_dejando_la_de_menor_id(): void
    {
        $ok = $this->caja('QXZ9C1');
        $rep1 = $this->caja('QXZ9C2');
        $rep2 = $this->caja('QXZ9C2', 'junction_box');
        $libre = $this->caja('nombre libre');

        $r = $this->servicio()->pendientes(1, 1000);
        $f = $this->filas($r);

        $this->assertArrayNotHasKey($ok, $f);
        $this->assertArrayNotHasKey($rep1, $f);
        $this->assertSame('repetido', $f[$rep2]['motivo']);
        $this->assertSame('QXZ9', $f[$rep2]['zona']);
        $this->assertSame('QXZ9C3', $f[$rep2]['propuesta']);
        $this->assertSame('sin_patron', $f[$libre]['motivo']);
        $this->assertTrue($f[$libre]['propuesta_bajo_pedido']);
        $this->assertNull($f[$libre]['propuesta']);
        $this->assertSame($r['total'], count($r['items']));
    }

    public function test_pendientes_pagina_los_resultados(): void
    {
        $this->caja('uno');
        $this->caja('dos');
        $this->caja('tres');

        $p1 = $this->servicio()->pendientes(1, 2);
        $p2 = $this->servicio()->pendientes(2, 2);

        $this->assertGreaterThanOrEqual(3, $p1['total']);
        $this->assertCount(2, $p1['items']);
        $this->assertSame(2, $p2['pagina']);
        $this->assertNotSame($p1['items'][0]['caja_id'], $p2['items'][0]['caja_id']);
    }
}
