<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/** #1734: captured_at toma la hora del teléfono y marca las horas absurdas. */
class HoraCapturaTelefonoTest extends TestCase
{
    private function columnas(array $data): array
    {
        $m = new ReflectionMethod(OrdenTrabajoUnifiedService::class, 'horaCapturaColumnas');
        $m->setAccessible(true);

        return $m->invoke(app(OrdenTrabajoUnifiedService::class), $data);
    }

    public function test_sin_hora_del_telefono_no_cambia_nada(): void
    {
        $this->assertSame([], $this->columnas([]));
        $this->assertSame([], $this->columnas(['captured_at' => 'no es fecha']));
    }

    public function test_hora_normal_se_guarda_sin_marca(): void
    {
        $r = $this->columnas(['captured_at' => now()->subHours(2)->toIso8601String()]);
        $this->assertEquals(now()->subHours(2)->timestamp, $r['captured_at']->timestamp, '', 2);
        $this->assertFalse($r['hora_dispositivo_sospechosa']);
    }

    public function test_futuro_y_muy_antigua_se_guardan_y_se_marcan(): void
    {
        $this->assertTrue(Schema::hasColumn('talento_work_order_media', 'hora_dispositivo_sospechosa'));
        foreach ([now()->addHour(), now()->subDays(10)] as $hora) {
            $r = $this->columnas(['captured_at' => $hora->toIso8601String()]);
            $this->assertEquals($hora->timestamp, $r['captured_at']->timestamp, '', 2);
            $this->assertTrue($r['hora_dispositivo_sospechosa']);
        }
    }
}
