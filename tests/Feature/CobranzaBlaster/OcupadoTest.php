<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Console\AmiEventListenerCommand;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;

/** Un teléfono ocupado, con los avisos tal como los manda Asterisk 22: «falló» (Reason 0) y «colgó» (causa 17). */
class OcupadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
    }

    public static function ordenes(): array
    {
        return ['falló y colgó' => [['fallo', 'colgo']], 'colgó y falló' => [['colgo', 'fallo']]];
    }

    /** @dataProvider ordenes */
    public function test_queda_ocupado_en_cualquier_orden(array $orden): void
    {
        foreach ([1 => 'ocupado', 3 => 'pendiente'] as $intentos => $estado) {
            $campana = $this->campana();
            DB::table('cobranza_campanas')->where('id', $campana)->update(['max_intentos' => $intentos]);
            $uid = "cob-900{$intentos}-1";
            $id = $this->llamada($campana, null, '0000000001', ['estado' => 'marcando', 'intentos' => 1, 'ami_uniqueid' => $uid, 'ultimo_intento_at' => now()]);
            $avisos = [
                'fallo' => ['Event' => 'OriginateResponse', 'Response' => 'Failure', 'Reason' => '0', 'Uniqueid' => $uid],
                'colgo' => ['Event' => 'Hangup', 'Uniqueid' => $uid, 'Cause' => '17', 'Cause-txt' => 'User busy', 'TechCause' => '486', 'ChannelStateDesc' => 'Down'],
            ];
            $procesar = new \ReflectionMethod(AmiEventListenerCommand::class, 'procesarEvento');
            foreach ($orden as $aviso) {
                $procesar->invoke(new AmiEventListenerCommand(), $avisos[$aviso]);
            }

            $this->assertSame([$estado], $this->estados([$id]));
            $this->assertSame('BUSY', DB::table('cobranza_llamada_eventos')->where('llamada_id', $id)->whereIn('evento', ['NOANSWER', 'BUSY', 'FAILED'])->orderByDesc('id')->value('evento'), 'con él se cierra el día');
            $this->assertDatabaseHas('cobranza_llamada_eventos', ['llamada_id' => $id, 'evento' => 'HANGUP']);
        }
    }
}
