<?php

namespace Tests\Unit\OltDriver;

use App\Models\Olt;
use App\Services\OltDriver\Huawei\HuaweiOltConfig;
use PHPUnit\Framework\TestCase;

class HuaweiOltConfigTest extends TestCase
{
    private function olt(array $attrs): Olt
    {
        $o = new Olt();
        foreach ($attrs as $k => $v) { $o->setAttribute($k, $v); }
        return $o;
    }

    public function test_olt_id_es_el_id_de_la_olt_y_toma_host_y_prompt(): void
    {
        $cfg = HuaweiOltConfig::paraOlt(
            $this->olt(['id' => 7, 'ip' => '10.0.0.5', 'telnet_port' => 2300, 'olt_hardware_version' => 1]),
            ['host' => 'x', 'username' => 'u']
        );
        $this->assertSame('7', $cfg['olt_id']);
        $this->assertSame('10.0.0.5', $cfg['host']);
        $this->assertSame(2300, $cfg['port']);
        $this->assertSame('MA5608T', $cfg['prompt_name']);
        $this->assertSame('u', $cfg['username']);
    }

    public function test_sin_datos_conserva_la_config_global(): void
    {
        $cfg = HuaweiOltConfig::paraOlt($this->olt(['id' => 3]), ['host' => 'g', 'port' => 23]);
        $this->assertSame('g', $cfg['host']);
        $this->assertSame(23, $cfg['port']);
        $this->assertArrayNotHasKey('prompt_name', $cfg);
    }
}
