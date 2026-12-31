<?php

namespace Tests\Unit\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmartoltLecturaDiariaScheduleTest extends TestCase
{
    private function expresiones(): array
    {
        $out = [];
        foreach (app(Schedule::class)->events() as $e) {
            if (str_contains($e->command, 'smartolt:sync-critical')) {
                $out['critical'] = $e->expression;
            }
            if (str_contains($e->command, 'smartolt:sync-promotions')) {
                $out['promos'] = $e->expression;
            }
        }
        return $out;
    }

    private function recargar(): array
    {
        $this->app->forgetInstance(Schedule::class);
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        // Fuerza el registro del schedule con el estado actual de settings.
        $this->app->singleton(Schedule::class, fn ($app) => new Schedule());
        $kernel = $this->app->make(\App\Console\Kernel::class);
        $m = new \ReflectionMethod($kernel, 'schedule');
        $m->setAccessible(true);
        $m->invoke($kernel, $this->app->make(Schedule::class));
        return $this->expresiones();
    }

    public function test_sin_fila_queda_como_hoy(): void
    {
        DB::table('settings')->where('key', 'smartolt_lectura_diaria')->delete();
        $e = $this->recargar();
        $this->assertSame('*/10 * * * *', $e['critical']);
        $this->assertSame('0 * * * *', $e['promos']);
    }

    public function test_encendido_es_diario(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'smartolt_lectura_diaria'], ['value' => '1']);
        $e = $this->recargar();
        $this->assertSame('15 5 * * *', $e['critical']);
        $this->assertSame('45 5 * * *', $e['promos']);
    }

    public function test_cero_queda_como_hoy(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'smartolt_lectura_diaria'], ['value' => '0']);
        $e = $this->recargar();
        $this->assertSame('*/10 * * * *', $e['critical']);
        $this->assertSame('0 * * * *', $e['promos']);
    }
}
