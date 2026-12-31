<?php

namespace Tests\Feature\Asistente;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** `asistente:pendientes` agrupa los «Pendiente:» de JARVIS. Datos inventados por la prueba. */
class PendientesAsistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function nota(string $desc, string $log = 'jarvis', $cuando = null): void
    {
        DB::table('activity_log')->insert([
            'log_name' => $log, 'description' => $desc,
            'created_at' => $cuando ?? now(), 'updated_at' => $cuando ?? now(),
        ]);
    }

    public function test_agrupa_por_texto_y_respeta_ventana_y_log(): void
    {
        $t = 'cosa-' . Str::random(8);
        $this->nota("Pendiente: {$t}");
        $this->nota("Pendiente: {$t}");
        $this->nota("Pendiente: {$t}-vieja", 'jarvis', now()->subDays(90));
        $this->nota("Pendiente: {$t}-otro", 'otro');

        $this->artisan('asistente:pendientes')
            ->expectsOutputToContain($t)
            ->doesntExpectOutputToContain("{$t}-vieja")
            ->doesntExpectOutputToContain("{$t}-otro")
            ->assertExitCode(0);
    }

    public function test_es_solo_lectura(): void
    {
        $antes = DB::table('activity_log')->count();
        $this->artisan('asistente:pendientes', ['--dias' => 1])->assertExitCode(0);
        $this->assertSame($antes, DB::table('activity_log')->count());
    }
}
