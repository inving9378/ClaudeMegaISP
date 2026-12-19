<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Console\IpsConfiablesCommand;
use PHPUnit\Framework\TestCase;

/** A quién no debe bloquear la protección SIP (paso 45): el proveedor que falte aquí se quedaría 24 h bloqueado. */
class IpsConfiablesTest extends TestCase
{
    public static function dns(string $host): array
    {
        return ['sip.proveedor.example' => ['203.0.113.2', '203.0.113.3']][$host] ?? [];
    }

    public function test_ip_directa_y_nombre(): void
    {
        $this->assertSame([['198.51.100.4', '203.0.113.2', '203.0.113.3'], []],
            IpsConfiablesCommand::resolver(['198.51.100.4' => true, 'sip.proveedor.example' => true, '' => true], [self::class, 'dns']));
    }

    public function test_el_que_no_resuelve_se_dice_solo_si_esta_en_uso(): void
    {
        $this->assertSame([[], ['caido.proveedor.example']],
            IpsConfiablesCommand::resolver(['caido.proveedor.example' => true, 'viejo.example' => false, "raro\nx" => true], [self::class, 'dns']));
    }
}
