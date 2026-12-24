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

    /** 24-dic: el cliente marcó una tecla y pasó a un grupo; quien contestó queda en la llamada. Fila real de dev. */
    public function test_la_de_campana_que_paso_a_un_grupo_dice_quien_la_atendio(): void
    {
        $l = H::normalizar([
            $this->fila(['uniqueid' => 'cob-61-1795000300', 'linkedid' => 'cob-61-1795000300', 'dcontext' => 'grupo-4',
                'channel' => 'PJSIP/servnet-00000020', 'dstchannel' => 'PJSIP/2010-00000021', 'lastapp' => 'Queue',
                'disposition' => 'ANSWERED', 'duration' => 56, 'billsec' => 48, 'grabacion' => 'cob-61-1795000300.wav']),
        ], 'servnet', 'cobranza-blaster');

        $this->assertSame('campana', $l['direccion'], 'sigue siendo de campaña (no cambia los conteos de entrantes)');
        $this->assertSame('contestada', $l['estado']);
        $this->assertSame('2010', $l['extension']);
        $this->assertSame(4, $l['grupo_id']);
        $this->assertSame(61, $l['campana_llamada_id']);
    }

    public function test_la_de_campana_que_paso_directo_a_una_extension(): void
    {
        $l = H::normalizar([
            $this->fila(['uniqueid' => 'cob-62-1795000400', 'linkedid' => 'cob-62-1795000400', 'dcontext' => 'cobranza-blaster',
                'channel' => 'PJSIP/servnet-00000030', 'lastapp' => 'Background', 'disposition' => 'ANSWERED', 'duration' => 20, 'billsec' => 18]),
            $this->fila(['id' => 2, 'uniqueid' => 'cob-62-1795000400', 'linkedid' => 'cob-62-1795000400', 'dcontext' => 'cobranza-blaster',
                'channel' => 'PJSIP/servnet-00000030', 'dstchannel' => 'PJSIP/1003-00000031', 'lastapp' => 'Dial',
                'disposition' => 'ANSWERED', 'duration' => 40, 'billsec' => 33, 'start' => '2026-11-24 10:00:20', 'end' => '2026-11-24 10:01:00']),
        ], 'servnet', 'cobranza-blaster');

        $this->assertSame('1003', $l['extension']);
        $this->assertNull($l['grupo_id']);
    }

    public function test_la_de_campana_que_nadie_de_la_casa_atendio_queda_sin_extension(): void
    {
        // Pasó al grupo, timbró una extensión y nadie contestó: el grupo sí queda, la extensión no.
        $l = H::normalizar([
            $this->fila(['uniqueid' => 'cob-63-1795000500', 'linkedid' => 'cob-63-1795000500', 'dcontext' => 'cobranza-blaster',
                'channel' => 'PJSIP/servnet-00000040', 'lastapp' => 'Background', 'disposition' => 'ANSWERED', 'duration' => 15, 'billsec' => 13]),
            $this->fila(['id' => 2, 'uniqueid' => 'cob-63-1795000500', 'linkedid' => 'cob-63-1795000500', 'dcontext' => 'grupo-4',
                'channel' => 'PJSIP/servnet-00000040', 'dstchannel' => 'PJSIP/2010-00000041', 'lastapp' => 'Queue', 'disposition' => 'NO ANSWER',
                'duration' => 20, 'start' => '2026-11-24 10:00:15', 'end' => '2026-11-24 10:00:35']),
        ], 'servnet', 'cobranza-blaster');

        $this->assertSame('contestada', $l['estado'], 'el cliente sí contestó la llamada de la campaña');
        $this->assertNull($l['extension']);
        $this->assertSame(4, $l['grupo_id']);

        // La troncal de campañas nunca es «quien atendió» (ni la del sistema, trunk_N).
        foreach (['PJSIP/servnet-00000051', 'PJSIP/trunk_3-00000052'] as $canal) {
            $l = H::normalizar([
                $this->fila(['uniqueid' => 'cob-64-1795000600', 'linkedid' => 'cob-64-1795000600', 'dcontext' => 'cobranza-blaster',
                    'channel' => 'Local/s@cobranza-blaster-00000001;2', 'dstchannel' => $canal, 'lastapp' => 'Dial', 'disposition' => 'ANSWERED',
                    'duration' => 31, 'billsec' => 28]),
            ], 'servnet', 'cobranza-blaster');
            $this->assertNull($l['extension'], $canal);
            $this->assertNull($l['grupo_id'], $canal);
        }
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
