<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Optica\CajaServicioCalculo;
use PHPUnit\Framework\TestCase;

/** #2012 — ejemplo de derivación del punto 5 con datos genéricos (Troncal A, Cliente A). */
class MapaRedCajaServicioCalculoTest extends TestCase
{
    private function derivacion(array $extra = []): array
    {
        $hilo = fn ($lado, $b, $h) => ['tipo' => 'hilo', 'lado' => $lado, 'buffer' => $b, 'hilo' => $h];
        $emp = [['id' => 'E0', 'tipo' => 'fusion', 'a' => $hilo('izquierda', 1, 12), 'b' => ['tipo' => 'splitter_entrada', 'splitter' => 'S1']]];
        $clientes = [];
        foreach ([1, 2, 3, 4] as $n) { // azul, naranja, verde, café del buffer 2
            $emp[] = ['id' => "EL$n", 'tipo' => 'fusion', 'a' => ['tipo' => 'splitter_puerto', 'splitter' => 'S1', 'puerto' => $n], 'b' => $hilo('izquierda', 2, $n)];
            $emp[] = ['id' => "ER$n", 'tipo' => 'fusion', 'a' => ['tipo' => 'splitter_puerto', 'splitter' => 'S1', 'puerto' => $n + 4], 'b' => $hilo('derecha', 2, $n)];
        }
        foreach (range(1, 8) as $n) {
            $clientes[] = ['nombre' => "Cliente $n", 'splitter' => 'S1', 'puerto' => $n, 'estado' => 'activo'];
        }

        return array_merge([
            'potencia_entrada_dbm' => 5.0, 'buffers' => [12, 12],
            'splitters' => [['id' => 'S1', 'razon' => 8]], 'empalmes' => $emp, 'clientes' => $clientes,
        ], $extra);
    }

    public function test_paso_de_largo_11_hilos_del_buffer_azul_y_8_del_naranja(): void
    {
        $r = (new CajaServicioCalculo())->calcular($this->derivacion());
        $b1 = array_filter($r['paso_de_largo'], fn ($h) => $h['buffer'] === 1);
        $b2 = array_filter($r['paso_de_largo'], fn ($h) => $h['buffer'] === 2);
        $this->assertCount(11, $b1);
        $this->assertCount(8, $b2);
        $this->assertSame(19, $r['hilos_creados_automaticamente']);
        $this->assertNotContains(12, array_column($b1, 'hilo'));
        $this->assertCount(8, array_filter($r['hilos_cortados'], fn ($h) => $h['buffer'] === 2)) ;
    }

    public function test_perdidas_y_potencia_en_los_8_puertos_y_extremos(): void
    {
        $r = (new CajaServicioCalculo())->calcular($this->derivacion());
        $s = $r['splitters'][0];
        $this->assertEqualsWithDelta(4.9, $s['potencia_entrada_dbm'], 0.001);
        foreach ($s['puertos'] as $p) {
            $this->assertTrue($p['con_luz']);
            $this->assertEqualsWithDelta(10.6, $p['perdida_db'], 0.001); // fusión 0.1 + inserción 1:8 10.5
            $this->assertEqualsWithDelta(-5.6, $p['potencia_dbm'], 0.001);
            $this->assertTrue($p['estimado']);
        }
        $izq = array_values(array_filter($r['hilos_cortados'], fn ($h) => $h['buffer'] === 2 && $h['lado'] === 'izquierda' && $h['hilo'] <= 4));
        $der = array_values(array_filter($r['hilos_cortados'], fn ($h) => $h['buffer'] === 2 && $h['lado'] === 'derecha' && $h['hilo'] <= 4));
        foreach (array_merge($izq, $der) as $h) {
            $this->assertEqualsWithDelta(-5.7, $h['potencia_en_caja_dbm'], 0.001);
        }
        $this->assertSame('hacia_izquierda', $izq[0]['direccion']);
        $this->assertSame('hacia_derecha', $der[0]['direccion']);
        // hilo 12 azul: extremo izquierdo con luz hacia la caja, derecho libre
        $h12 = array_values(array_filter($r['hilos_cortados'], fn ($h) => $h['buffer'] === 1 && $h['hilo'] === 12));
        $this->assertTrue($h12[0]['con_luz']);
        $this->assertFalse($h12[1]['con_luz']);
    }

    public function test_distancia_y_perdida_medida_real(): void
    {
        $in = $this->derivacion(['distancias_m' => ['izquierda' => 1000, 'derecha' => 2000]]);
        $in['empalmes'][0]['perdida_db'] = 0.2; // medida real
        $r = (new CajaServicioCalculo())->calcular($in);
        // 0.28 dB/km (CatalogoOptico a 1490) * 1 km + 0.2 + 10.5 → pérdida hasta el puerto
        $this->assertEqualsWithDelta(10.98, $r['splitters'][0]['puertos'][1]['perdida_db'], 0.001);
        $paso = $r['paso_de_largo'][0];
        $this->assertEqualsWithDelta(0.84, $paso['perdida_db'], 0.001); // 3 km * 0.28
    }

    public function test_corte_del_hilo_12_del_buffer_azul_afecta_a_los_8_clientes(): void
    {
        $c = new CajaServicioCalculo();
        $afectados = $c->clientesAfectadosPorCorte($this->derivacion(), [['buffer' => 1, 'hilo' => 12]]);
        $this->assertCount(8, $afectados);
        $this->assertSame([], $c->clientesAfectadosPorCorte($this->derivacion(), [['buffer' => 1, 'hilo' => 3]]));
    }
}
