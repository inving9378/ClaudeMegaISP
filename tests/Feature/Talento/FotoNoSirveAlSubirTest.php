<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Services\EvidenciaFotoCalidad;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * 30-nov-2026 (Irving: «fotos en negro»; David probó con la mano tapando la cámara y se guardó): la foto oscura, tapada
 * o movida no se guarda al subirla. Fotos sintéticas hechas con GD. Correr SOLO por nombre (megaisp_test).
 */
class FotoNoSirveAlSubirTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tareaId;
    private int $tipoFoto;
    private int $tipoFirma;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        DB::table('settings')->where('key', EvidenciaFotoCalidad::CLAVE_RECHAZAR)->delete(); // sin fila = encendido
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Foto', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_foto_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_colaboradores')->insert([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tipo = fn (bool $firma) => DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Evidencia sintética ' . Str::random(6), 'es_firma' => $firma, 'permite_varias' => true,
            'requiere_justificacion' => false, 'es_lectura_dbm' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tipoFoto = $tipo(false);
        $this->tipoFirma = $tipo(true);
        $tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([$this->tipoFoto, $this->tipoFirma] as $ev) {
            DB::table('talento_ot_type_evidence_requirements')->insert([
                'ot_type_id' => $tipoOrden, 'evidence_type_id' => $ev, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $this->tareaId, 'user_id' => $userId]);
        Sanctum::actingAs(User::find($userId));
    }

    /** JPEG de 900x1200: 'tapada' (piel lisa, como la mano pegada al lente), 'oscura' o 'buena' (con detalle). */
    private function foto(string $como): UploadedFile
    {
        $img = imagecreatetruecolor(900, 1200);
        mt_srand(7);
        for ($y = 0; $y < 1200; $y++) {
            for ($x = 0; $x < 900; $x += 1) {
                [$r, $g, $b] = match ($como) {
                    'tapada' => [150 + (int) ($x / 18), 110 + (int) ($x / 25), 100],
                    'oscura' => [10, 10, 12],
                    default  => ((int) ($x / 30) + (int) ($y / 30)) % 2 ? [40, 60, 70] : [200, 210, 190],
                };
                imagesetpixel($img, $x, $y, ($r << 16) | ($g << 8) | $b);
            }
        }
        ob_start();
        imagejpeg($img, null, 90);
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent('evidencia.jpg', ob_get_clean());
    }

    private function subir(string $como, ?int $tipo = null, array $extra = [])
    {
        return $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$this->tareaId}/evidencia", [
            'foto' => $this->foto($como), 'evidence_type_id' => $tipo ?? $this->tipoFoto, 'lat' => 19.4326, 'lng' => -99.1332,
        ] + $extra);
    }

    public function test_tapada_u_oscura_no_se_guarda_y_dice_por_que(): void
    {
        $this->subir('tapada')->assertStatus(422)->assertJson(['code' => 'FOTO_NO_SIRVE', 'motivo' => 'borrosa'])
            ->assertJsonFragment(['message' => 'La foto salió movida, borrosa o tapada y no sirve como evidencia. Detén el teléfono quieto, enfoca lo que pide la evidencia y tómala otra vez.']);
        $this->subir('oscura')->assertStatus(422)->assertJson(['code' => 'FOTO_NO_SIRVE', 'motivo' => 'oscura']);
        $this->assertSame(0, DB::table('talento_work_order_media')->where('tarea_id', $this->tareaId)->count());
    }

    public function test_una_foto_con_detalle_si_se_guarda(): void
    {
        $this->subir('buena')->assertCreated();
        $this->assertSame(1, DB::table('talento_work_order_media')->where('tarea_id', $this->tareaId)->count());
    }

    public function test_la_firma_dejarla_asi_y_el_interruptor_apagado_si_se_guardan(): void
    {
        $this->subir('tapada', $this->tipoFirma)->assertSuccessful();
        $this->subir('tapada', null, ['forzar_foto' => 1])->assertSuccessful();
        EvidenciaFotoCalidad::guardarRechazo(false);
        $this->subir('oscura')->assertSuccessful();
        $this->assertSame(3, DB::table('talento_work_order_media')->where('tarea_id', $this->tareaId)->count());
    }
}
