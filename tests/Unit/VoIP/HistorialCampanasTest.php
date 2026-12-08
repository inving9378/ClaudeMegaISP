<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Services\HistorialLlamadasService as H;
use PHPUnit\Framework\TestCase;

/**
 * Llamadas de Campañas/Blaster en el historial de la central. Sin BD.
 * (Las cuentas del Dashboard del módulo, desde el 4-dic por campaña, están en
 * tests/Unit/CobranzaBlaster/EstadisticasCampanasTest.php.)
 */
class HistorialCampanasTest extends TestCase
{
    private function fila(array $c): array
    {
        return $c + [
            'id' => 1, 'uniqueid' => '100.1', 'linkedid' => '100.1', 'src' => null, 'dst' => 's',
            'dcontext' => 'from-internal', 'channel' => null, 'dstchannel' => null, 'lastapp' => 'Dial',
            'disposition' => 'NO ANSWER', 'duration' => 0, 'billsec' => 0, 'grabacion' => null,
            'start' => '2026-11-24 10:00:00', 'answer' => null, 'end' => '2026-11-24 10:00:00',
        ];
    }

    public function test_la_que_origina_una_campana_es_de_campana_y_se_puede_escuchar(): void
    {
        $l = H::normalizar([
            $this->fila(['uniqueid' => 'cob-57-1795000000', 'linkedid' => 'cob-57-1795000000', 'src' => '5500000001',
                'dcontext' => 'cobranza-blaster', 'channel' => 'PJSIP/servnet-00000010', 'lastapp' => 'Background',
                'disposition' => 'ANSWERED', 'duration' => 31, 'billsec' => 28, 'grabacion' => 'cob-57-1795000000.wav']),
        ], 'servnet', 'cobranza-blaster');

        $this->assertSame('campana', $l['direccion']);
        $this->assertSame('contestada', $l['estado']);
        $this->assertSame(28, $l['segundos']);
        $this->assertSame(57, $l['campana_llamada_id']);
        $this->assertSame('cob-57-1795000000', $l['grabacion']);
        $this->assertNull($l['numero'], 'el número sale de cobranza_llamadas, no del CDR');
    }

    public function test_campana_que_nadie_contesto(): void
    {
        $l = H::normalizar([
            $this->fila(['uniqueid' => 'cob-58-1795000100', 'linkedid' => 'cob-58-1795000100', 'dcontext' => 'cobranza-blaster',
                'channel' => 'PJSIP/servnet-00000011', 'lastapp' => 'AppDial2', 'disposition' => 'NO ANSWER']),
        ], 'servnet', 'cobranza-blaster');

        $this->assertSame('campana', $l['direccion']);
        $this->assertSame('sin_respuesta', $l['estado']);
        $this->assertNull($l['grabacion']);
    }

    public function test_lo_que_entra_por_la_troncal_de_campanas_es_entrante(): void
    {
        $l = H::normalizar([
            $this->fila(['src' => '5534000000', 'dcontext' => 'from-servnet', 'channel' => 'PJSIP/servnet-00000012',
                'dstchannel' => 'PJSIP/2007-00000013', 'disposition' => 'ANSWERED', 'duration' => 40, 'billsec' => 35,
                'grabacion' => '100.1.wav']),
        ], 'servnet', 'cobranza-blaster');

        $this->assertSame('entrante', $l['direccion']);
        $this->assertSame('contestada', $l['estado']);
        $this->assertSame('2007', $l['extension']);
        $this->assertSame('100.1', $l['grabacion']);
    }

    public function test_sin_la_troncal_de_campanas_sigue_como_antes(): void
    {
        $l = H::normalizar([
            $this->fila(['src' => '1001', 'dst' => '1002', 'channel' => 'PJSIP/1001-00000001', 'dstchannel' => 'PJSIP/1002-00000002',
                'disposition' => 'ANSWERED', 'billsec' => 10]),
        ]);

        $this->assertSame('interna', $l['direccion']);
        $this->assertNull($l['campana_llamada_id']);
        $this->assertNull(H::llamadaDeCampana('1795000000.12'));
        $this->assertSame(9, H::llamadaDeCampana('cob-9-1795000000'));
    }
}
