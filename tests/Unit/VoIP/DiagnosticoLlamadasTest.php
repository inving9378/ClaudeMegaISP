<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas;
use PHPUnit\Framework\TestCase;

/**
 * El historial SIP de Asterisk sale como lista, pero si el filtro deja un solo mensaje sale
 * completo (visto en Asterisk 22): el diagnóstico tiene que leer los dos.
 */
class DiagnosticoLlamadasTest extends TestCase
{
    private function entradas(string $salida): array
    {
        $con = new class ($salida) extends DiagnosticoLlamadas {
            public function __construct(private string $salida) {}
            public function cli(string $comando): string { return $this->salida; }
        };
        $m = new \ReflectionMethod(DiagnosticoLlamadas::class, 'entradas');
        $m->setAccessible(true);

        return $m->invoke($con, 'where x');
    }

    public function test_lista(): void
    {
        $salida = "No.   Timestamp  (Dir) Address                  SIP Message\n"
            . "===== ========== ============================== ===================================\n"
            . "00004 1794600929 * ==> 203.0.113.2:5060        INVITE sip:5500001234@sip.ejemplo.mx:5060 SIP/2.0\n"
            . "00006 1794600931 * <== 203.0.113.2:5060        SIP/2.0 503 Service unavailable\n";

        $this->assertSame([
            4 => '==> 203.0.113.2:5060  INVITE sip:5500001234@sip.ejemplo.mx:5060 SIP/2.0',
            6 => '<== 203.0.113.2:5060  SIP/2.0 503 Service unavailable',
        ], $this->entradas($salida));
    }

    public function test_un_solo_mensaje_sale_completo(): void
    {
        $salida = "<--- History Entry 0 Received from 127.0.0.1:45842 at 1794677047 --->\n"
            . "INVITE sip:5500001234@127.0.0.1 SIP/2.0\nVia: SIP/2.0/UDP 127.0.0.1:5099\nCall-ID: abc\n";

        $this->assertSame([0 => '<== 127.0.0.1:45842  INVITE sip:5500001234@127.0.0.1 SIP/2.0'], $this->entradas($salida));
    }

    public function test_la_llamada_que_sale_no_la_tapan_los_ataques(): void
    {
        $invites = [
            2  => '==> 203.0.113.2:5060  INVITE sip:5500001234@sip.ejemplo.mx:5060 SIP/2.0',
            5  => '<== 127.0.0.1:45842  INVITE sip:1005@central SIP/2.0',
        ];
        for ($n = 10; $n < 30; $n++) {
            $invites[$n] = '<== 198.51.100.77:' . (20000 + $n) . '  INVITE sip:900@192.0.2.1:5080 SIP/2.0';   // con puerto en el destino
        }
        $invites[40] = '==> 203.0.113.2:5060  INVITE sip:5500009999@sip.ejemplo.mx:5060 SIP/2.0';

        $orden = DiagnosticoLlamadas::ordenDeLlamadas($invites, ['198.51.100.77' => 60]);

        $this->assertSame([40, 5, 2, 29, 28], array_slice($orden, 0, 5), 'de la más nueva a la más vieja; las de IPs que fallan, al final');
        $this->assertCount(count($invites), $orden, 'no se esconde ninguna');
    }

    public function test_una_que_entra_no_la_tapan_muchas_que_salen_antes(): void
    {
        $invites = [50 => '<== 203.0.113.9:5060  INVITE sip:5500001234@192.0.2.1:5060 SIP/2.0'];
        for ($n = 1; $n <= 12; $n++) {
            $invites[$n] = '==> 203.0.113.2:5060  INVITE sip:550000' . (1000 + $n) . '@sip.ejemplo.mx:5060 SIP/2.0';
        }

        $this->assertSame(50, DiagnosticoLlamadas::ordenDeLlamadas($invites, [])[0]);
    }

    public function test_sin_log_legible_el_orden_es_de_la_mas_nueva_a_la_mas_vieja(): void
    {
        $this->assertSame([7, 3], DiagnosticoLlamadas::ordenDeLlamadas([3 => '<== [2001:db8::1]:5060  INVITE x', 7 => '<== 198.51.100.7:5060  INVITE x'], []));
        $this->assertSame([7, 3], DiagnosticoLlamadas::ordenDeLlamadas([3 => '<== [2001:db8::1]:5060  INVITE x', 7 => '<== 198.51.100.7:5060  INVITE x'], ['2001:db8::1' => 3]));
        $this->assertSame([], DiagnosticoLlamadas::ordenDeLlamadas([], []));
    }

    public function test_nada(): void
    {
        $this->assertSame([], $this->entradas("No.   Timestamp  (Dir) Address  SIP Message\n=====\n"));
    }
}
