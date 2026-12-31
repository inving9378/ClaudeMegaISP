<?php

namespace Tests\Unit\Console;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class VaciarBandejaAbScheduleTest extends TestCase
{
    public function test_vaciar_bandeja_ab_esta_programado_cada_15_minutos_sin_traslape(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'circuito:vaciar-bandeja-ab'));

        $this->assertNotNull($evento, 'circuito:vaciar-bandeja-ab no está en el schedule');
        $this->assertSame('*/15 * * * *', $evento->expression);
        $this->assertTrue($evento->withoutOverlapping);
        $this->assertStringContainsString('--apply', $evento->command);
    }
}
