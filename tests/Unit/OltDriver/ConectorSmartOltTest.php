<?php

namespace Tests\Unit\OltDriver;

use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\GestionRed\Olt\Conectores\SmartOlt\ConectorSmartOlt;
use App\Modules\Addons\GestionRed\Olt\Conectores\SmartOlt\VocabularioSmartOlt;
use App\Services\OLTsService;
use PHPUnit\Framework\TestCase;

/** #2074 — mapeo de campos y estados entre SmartOLT y MegaISP. Sin red ni base de datos. */
class ConectorSmartOltTest extends TestCase
{
    public function test_traduce_estados_senales_y_modos(): void
    {
        $v = new VocabularioSmartOlt();

        $this->assertSame('en_linea', $v->estado('Online', 'Enabled'));
        $this->assertSame('corte', $v->estado('LOS', 'Enabled'));
        $this->assertSame('sin_energia', $v->estado('Power fail', null));
        $this->assertSame('fuera_de_linea', $v->estado('Offline', 'Enabled'));
        $this->assertSame('deshabilitada', $v->estado('Online', 'Disabled'));
        $this->assertSame('desconocido', $v->estado(null, null));
        $this->assertSame(['buena', 'advertencia', 'critica', 'sin_dato'], array_map([$v, 'senal'], ['Very good', 'Warning', 'Critical', '-']));
        $this->assertSame('enrutador', $v->modo('Routing'));
        $this->assertSame('puente', $v->modo('Bridging'));
        $this->assertNull($v->modo(''));
    }

    public function test_traduce_los_campos_de_autorizacion(): void
    {
        $conector = new ConectorSmartOlt($this->createMock(OLTsService::class));

        $this->assertSame(
            ['olt_id' => 1, 'pon_type' => 'gpon', 'board' => 2, 'port' => 3, 'sn' => 'PRUEBA0001', 'onu_mode' => 'Routing', 'upload_speed_profile_name' => 'S10'],
            $conector->parametrosAutorizar(['olt' => 1, 'tipo_pon' => 'gpon', 'tarjeta' => 2, 'puerto' => 3, 'numero_serie' => 'PRUEBA0001', 'modo' => 'enrutador', 'perfil_subida' => 'S10', 'caja' => '', 'inventado' => 'x'])
        );
    }

    public function test_cambiar_perfil_envia_los_nombres_de_smartolt(): void
    {
        $api = $this->createMock(OLTsService::class);
        $api->expects($this->once())->method('updateSpeedProfile')
            ->with('ext-1', ['upload_speed_profile_name' => 'S10', 'download_speed_profile_name' => 'B10'])
            ->willReturn(['success' => true]);
        $onu = (new OltOnu())->forceFill(['unique_external_id' => 'ext-1']);

        $this->assertTrue((new ConectorSmartOlt($api))->cambiarPerfil($onu, ['perfil_subida' => 'S10', 'perfil_bajada' => 'B10'])->ok);
    }

    public function test_solo_se_reintenta_lo_que_smartolt_no_rechazo(): void
    {
        $api = $this->createMock(OLTsService::class);
        $api->method('rebootONU')->willReturnOnConsecutiveCalls(
            ['success' => false, 'message' => 'timeout'],
            ['success' => false, 'status_code' => 503],
            ['success' => false, 'status_code' => 400, 'error' => 'Invalid ONU'],
        );
        $conector = new ConectorSmartOlt($api);
        $onu = (new OltOnu())->forceFill(['unique_external_id' => 'ext-1']);

        $this->assertTrue($conector->reiniciar($onu)->reintentable);
        $this->assertTrue($conector->reiniciar($onu)->reintentable);
        $rechazo = $conector->reiniciar($onu);
        $this->assertFalse($rechazo->reintentable);
        $this->assertSame('Invalid ONU', $rechazo->mensaje);
        $this->assertFalse($conector->reiniciar(new OltOnu())->ok, 'Sin ID externo no se llama a SmartOLT');
    }
}
