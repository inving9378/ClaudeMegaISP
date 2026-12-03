<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 3-dic-2026 (jefe de planta externa): subir evidencias desde la galería. Solo con talento.app.galeria o siendo jefe
 * de un área; la foto queda «de galería», con la fecha y el lugar en que se tomó si la foto los trae. Datos
 * sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class EvidenciaGaleriaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tareaId;

    private int $tipoFoto;

    private int $userId;

    private int $colaboradorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // La revisión de oscura/tapada/movida al subir se prueba en FotoNoSirveAlSubirTest.
        DB::table('settings')->updateOrInsert(['key' => 'talento_fotos_rechazar_malas'], ['value' => '0']);
        Storage::fake('local');

        $this->userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Galeria', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_gal_' . Str::random(8), 'password' => 'x',
            'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->colaboradorId = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $this->userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tipoFoto = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Evidencia sintética ' . Str::random(6), 'es_firma' => false,
            'permite_varias' => true, 'requiere_justificacion' => false, 'es_lectura_dbm' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $this->tareaId, 'user_id' => $this->userId]);
        Sanctum::actingAs(User::find($this->userId));
    }

    /** Una foto JPEG con EXIF: fecha de la toma y, si se pide, lugar (grados, minutos, segundos). */
    private function fotoConExif(string $tomada, ?array $lugar = null): UploadedFile
    {
        $img = imagecreatetruecolor(800, 600);
        imagefilledrectangle($img, 0, 0, 800, 600, imagecolorallocate($img, 120, 140, 160));
        ob_start();
        imagejpeg($img, null, 85);
        $jpg = ob_get_clean();

        $u16 = fn ($v) => pack('v', $v);
        $u32 = fn ($v) => pack('V', $v);
        $entrada = fn ($tag, $tipo, $n, $valor) => $u16($tag) . $u16($tipo) . $u32($n) . $valor;
        // TIFF (little endian): IFD0 en 8 con el puntero al IFD de EXIF (y al de GPS); la fecha al final.
        $nIfd0 = $lugar ? 2 : 1;
        $exifIfd = 8 + 2 + 12 * $nIfd0 + 4;
        $fechaEn = $exifIfd + 2 + 12 + 4;
        $gpsIfd = $fechaEn + 20;
        $racionales = $gpsIfd + 2 + 12 * 4 + 4;
        $tiff = 'II' . $u16(42) . $u32(8)
            . $u16($nIfd0) . $entrada(0x8769, 4, 1, $u32($exifIfd)) . ($lugar ? $entrada(0x8825, 4, 1, $u32($gpsIfd)) : '') . $u32(0)
            . $u16(1) . $entrada(0x9003, 2, 20, $u32($fechaEn)) . $u32(0)
            . str_pad($tomada, 19) . "\0";
        if ($lugar) {
            $gms = fn (array $g) => $u32($g[0]) . $u32(1) . $u32($g[1]) . $u32(1) . $u32($g[2] * 100) . $u32(100);
            $tiff .= $u16(4)
                . $entrada(1, 2, 2, $lugar['ns'] . "\0\0\0")
                . $entrada(2, 5, 3, $u32($racionales))
                . $entrada(3, 2, 2, $lugar['eo'] . "\0\0\0")
                . $entrada(4, 5, 3, $u32($racionales + 24))
                . $u32(0)
                . $gms($lugar['lat']) . $gms($lugar['lng']);
        }
        $app1 = "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff;
        $ruta = tempnam(sys_get_temp_dir(), 'gal') . '.jpg';
        file_put_contents($ruta, substr($jpg, 0, 2) . $app1 . substr($jpg, 2));

        return new UploadedFile($ruta, 'de-galeria.jpg', 'image/jpeg', null, true);
    }

    private function subir(UploadedFile $foto, array $extra = [])
    {
        return $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$this->tareaId}/evidencia", array_merge([
            'foto' => $foto, 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.5, 'lng' => -99.2, 'origen_captura' => 'galeria',
        ], $extra));
    }

    private function darPermiso(): void
    {
        User::find($this->userId)->givePermissionTo('talento.app.galeria');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_sin_permiso_no_se_puede_subir_de_la_galeria_pero_con_la_camara_si(): void
    {
        $this->subir(UploadedFile::fake()->image('a.jpg', 800, 600))->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');
        $this->subir(UploadedFile::fake()->image('b.jpg', 800, 600), ['origen_captura' => 'camara'])->assertStatus(201);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', false);
    }

    public function test_con_permiso_guarda_la_fecha_y_el_lugar_de_la_foto(): void
    {
        $this->darPermiso();
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', true);

        $id = $this->subir($this->fotoConExif('2026:11:28 10:15:00', ['ns' => 'N', 'lat' => [19, 43, 48], 'eo' => 'W', 'lng' => [99, 5, 24]]))
            ->assertStatus(201)->json('media_id');

        $m = DB::table('talento_work_order_media')->find($id);
        $this->assertSame('galeria', $m->origen_captura);
        $this->assertFalse((bool) $m->captured_in_app);
        $this->assertSame('2026-11-28 10:15', Carbon::parse($m->captured_at)->format('Y-m-d H:i'));
        $this->assertEqualsWithDelta(19.73, (float) $m->captured_lat, 0.001);
        $this->assertEqualsWithDelta(-99.09, (float) $m->captured_lng, 0.001);
    }

    public function test_el_jefe_de_un_area_puede_sin_el_permiso_y_sin_exif_toma_la_fecha_del_telefono(): void
    {
        TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true, 'supervisor_colaborador_id' => $this->colaboradorId]);
        $hace = now()->subDays(3)->startOfMinute();

        $id = $this->subir(UploadedFile::fake()->image('c.jpg', 800, 600), ['captured_at' => $hace->toIso8601String()])
            ->assertStatus(201)->json('media_id');

        $m = DB::table('talento_work_order_media')->find($id);
        $this->assertSame('galeria', $m->origen_captura);
        $this->assertSame($hace->format('Y-m-d H:i'), Carbon::parse($m->captured_at)->format('Y-m-d H:i'));
        $this->assertEqualsWithDelta(19.5, (float) $m->captured_lat, 0.0001);
    }

    public function test_el_sello_dice_de_galeria_con_la_fecha_en_que_se_tomo(): void
    {
        $servicio = app(\App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService::class);
        $sello = (new \ReflectionMethod($servicio, 'selloEvidencia'))->invoke(
            $servicio, $this->tareaId, $this->userId,
            ['origen_captura' => 'galeria', 'captured_at' => '2026-11-28T10:15:00-06:00'], 19.5, -99.2
        );

        $this->assertStringContainsString("OT #{$this->tareaId} · Sintético Galeria", $sello);
        $this->assertStringContainsString('De galería · tomada 28/11/2026 10:15 · 19.50000, -99.20000 (al subir)', $sello);
    }
}
