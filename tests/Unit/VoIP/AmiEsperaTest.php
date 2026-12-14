<?php

namespace Tests\Unit\VoIP;

use App\Modules\Core\Voice\AmiClient;
use PHPUnit\Framework\TestCase;

/**
 * Revisión 2 del 12-dic: la ficha del teléfono, a quien ya ve clientes, solo le pide a la central el sello de
 * la asistente. Con conEspera() una central que no contesta ya no la detiene con los plazos de siempre
 * (6 s el socket + 4 s cada bloque).
 */
class AmiEsperaTest extends TestCase
{
    public function test_con_espera_una_central_que_no_contesta_no_detiene(): void
    {
        // Acepta la conexión (cola del sistema) y nunca contesta, ni el saludo.
        $central = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($central, $errstr);
        $puerto = (int) substr(strrchr(stream_socket_get_name($central, false), ':'), 1);
        $ami = new AmiClient('127.0.0.1', $puerto, 'prueba', 'prueba');

        $inicio = microtime(true);
        try {
            $ami->conEspera(1.0, fn (AmiClient $a) => $a->send('CoreShowChannels', [], true));
            $this->fail('sin respuesta no hay sesión');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('AMI login failed', $e->getMessage());
        } finally {
            fclose($central);
        }
        $this->assertLessThan(2.5, microtime(true) - $inicio, 'con tope de 1 s no espera los 6 s del socket');
    }

    public function test_el_tope_se_quita_al_terminar(): void
    {
        $ami = new AmiClient('127.0.0.1', 1, 'prueba', 'prueba');
        $leer = fn () => (fn () => [$this->espera, $this->fin])->call($ami);

        try {
            $ami->conEspera(0.5, function (AmiClient $a) use ($leer) {
                $this->assertSame(0.5, $leer()[0]);
                $a->send('Ping');   // puerto 1: la conexión se rechaza a media acción
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([null, null], $leer());
    }
}
