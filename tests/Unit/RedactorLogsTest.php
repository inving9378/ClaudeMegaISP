<?php

namespace Tests\Unit;

use App\Modules\Addons\Roadmap\Support\RedactorLogs;
use PHPUnit\Framework\TestCase;

class RedactorLogsTest extends TestCase
{
    public function test_redacta_secretos_y_datos_personales(): void
    {
        $in = 'DB_PASSWORD=hunter2 Authorization: Bearer abc.def-123 mail juan@ejemplo.com ip 192.168.1.50 tel 55 1234 5678 tarjeta 4111 1111 1111 1111 api_key: "xyz987"';
        $out = RedactorLogs::redactar($in);
        foreach (['hunter2', 'abc.def-123', 'juan@ejemplo.com', '192.168.1.50', '1234 5678', '4111', 'xyz987'] as $s) {
            $this->assertStringNotContainsString($s, $out);
        }
        $this->assertStringContainsString('DB_PASSWORD=', $out);
    }

    public function test_no_toca_texto_inocuo(): void
    {
        $this->assertSame('Job fallido en cola default', RedactorLogs::redactar('Job fallido en cola default'));
    }
}
