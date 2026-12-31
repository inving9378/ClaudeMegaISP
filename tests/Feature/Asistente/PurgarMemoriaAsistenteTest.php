<?php

namespace Tests\Feature\Asistente;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesApplication;

/** `asistente:purgar-memoria`: dry-run por defecto, respalda y borra solo lo sin uso. Datos inventados. */
class PurgarMemoriaAsistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function conv(string $ultimo): int
    {
        $id = DB::table('asistente_conversaciones')->insertGetId([
            'user_id' => 999001, 'ultimo_mensaje_at' => $ultimo, 'created_at' => $ultimo, 'updated_at' => $ultimo,
        ]);
        DB::table('asistente_mensajes')->insert([
            'conversacion_id' => $id, 'rol' => 'user', 'contenido' => 'x', 'created_at' => $ultimo, 'updated_at' => $ultimo,
        ]);

        return $id;
    }

    private function recuerdo(string $creado, string $usado): int
    {
        return DB::table('asistente_recuerdos')->insertGetId([
            'user_id' => 999001, 'contenido' => 'r', 'created_at' => $creado, 'updated_at' => $usado,
        ]);
    }

    public function test_dry_run_no_borra_y_ejecutar_respalda_y_borra_solo_lo_viejo(): void
    {
        $viejaConv = $this->conv(now()->subMonths(14)->toDateTimeString());
        $nuevaConv = $this->conv(now()->subMonths(2)->toDateTimeString());
        $viejoRec = $this->recuerdo(now()->subMonths(20)->toDateTimeString(), now()->subMonths(14)->toDateTimeString());
        // Creado hace mucho pero usado hace poco: se conserva (la antigüedad es por último uso).
        $usadoRec = $this->recuerdo(now()->subMonths(20)->toDateTimeString(), now()->subMonths(1)->toDateTimeString());

        $this->artisan('asistente:purgar-memoria')->assertExitCode(0);
        $this->assertTrue(DB::table('asistente_conversaciones')->where('id', $viejaConv)->exists());
        $this->assertTrue(DB::table('asistente_recuerdos')->where('id', $viejoRec)->exists());

        $this->artisan('asistente:purgar-memoria', ['--ejecutar' => true])->assertExitCode(0);
        $this->assertFalse(DB::table('asistente_conversaciones')->where('id', $viejaConv)->exists());
        $this->assertSame(0, DB::table('asistente_mensajes')->where('conversacion_id', $viejaConv)->count());
        $this->assertFalse(DB::table('asistente_recuerdos')->where('id', $viejoRec)->exists());
        $this->assertTrue(DB::table('asistente_conversaciones')->where('id', $nuevaConv)->exists());
        $this->assertTrue(DB::table('asistente_recuerdos')->where('id', $usadoRec)->exists());

        $archivos = Storage::disk('local')->files('asistente/respaldo-purga');
        $this->assertNotEmpty($archivos);
        foreach ($archivos as $a) {
            if (str_starts_with(basename($a), 'purga-' . now()->format('Ymd'))) {
                Storage::disk('local')->delete($a);
            }
        }
    }
}
