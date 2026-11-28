<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\EvidenciaFotoCalidad;
use App\Modules\Addons\Talento\Services\EvidenciaRevisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** #1711 (R2): potencia con longitud de onda y calidad de foto, con imágenes sintéticas. Datos ficticios. */
class EvidenciaRevisionR2Test extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tareaId;
    private string $dir;
    private array $archivos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'ToDo', 'tipo' => 'campo', 'talento_type_id' => $tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->dir = 'pruebas_r2_' . Str::random(8);
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** Imagen sintética: 'nitida' (ajedrez fino con ruido), 'lisa' (borrosa), 'oscura', 'cortada' (franja negra). */
    private function imagen(string $tipo, int $semilla = 1): string
    {
        $w = 640; $h = 480;
        $im = imagecreatetruecolor($w, $h);
        mt_srand($semilla);
        for ($y = 0; $y < $h; $y += 4) {
            for ($x = 0; $x < $w; $x += 4) {
                $v = ($tipo === 'lisa') ? 128 : (mt_rand(0, 1) ? 230 : 40);
                if ($tipo === 'oscura') $v = mt_rand(0, 12);
                imagefilledrectangle($im, $x, $y, $x + 3, $y + 3, imagecolorallocate($im, $v, $v, $v));
            }
        }
        if ($tipo === 'cortada') {
            imagefilledrectangle($im, 0, 0, $w, (int) ($h * 0.5), imagecolorallocate($im, 0, 0, 0));
        }
        $rel = $this->dir . '/' . Str::random(8) . '.png';
        Storage::disk('local')->makeDirectory($this->dir);
        imagepng($im, Storage::disk('local')->path($rel));
        imagedestroy($im);

        return $rel;
    }

    private function media(array $extra = [], ?int $tarea = null): int
    {
        return DB::table('talento_work_order_media')->insertGetId($extra + [
            'tarea_id' => $tarea ?? $this->tareaId, 'type' => 'completion', 'file_path' => 'sintetico/x.jpg', 'created_at' => now(),
        ]);
    }

    private function revisar(): array
    {
        return app(EvidenciaRevisionService::class)->revisar('task', $this->tareaId, 'subida');
    }

    private function reglas(array $alertas): array
    {
        return array_values(array_unique(array_column($alertas, 'regla')));
    }

    public function test_potencia_fuera_de_rango_y_longitud_de_onda_invalida(): void
    {
        $this->media(['potencia_dbm' => -45, 'longitud_onda_nm' => 1490]);
        $this->media(['potencia_dbm' => -15, 'longitud_onda_nm' => 1550]);
        $r = $this->revisar();
        $this->assertSame(['potencia'], $this->reglas($r['alertas']));
        $this->assertCount(2, $r['alertas']);
    }

    public function test_bajada_y_subida_incoherentes_avisan_y_coherentes_no(): void
    {
        $a = $this->media(['potencia_dbm' => -10, 'longitud_onda_nm' => 1490]);
        $this->media(['potencia_dbm' => -25, 'longitud_onda_nm' => 1310]);
        $r = $this->revisar();
        $this->assertSame('potencia', $r['alertas'][0]['regla']);
        $this->assertNull($r['alertas'][0]['media_id']);

        DB::table('talento_work_order_media')->where('id', $a)->update(['potencia_dbm' => -22]);
        $this->assertSame('verde', $this->revisar()['semaforo']);
    }

    public function test_potencia_contra_la_esperada_de_la_caja(): void
    {
        DB::table('tasks')->where('id', $this->tareaId)->update(['caja_id' => 987654]);
        $this->app->instance(\App\Modules\Addons\MapaRed\Services\PotenciaEsperadaCajaService::class, new class extends \App\Modules\Addons\MapaRed\Services\PotenciaEsperadaCajaService {
            public function calcular(int $layerId, ?float $entradaDbm = null, array $catalogo = []): array
            {
                return ['entrada_dbm' => -12.0, 'salidas' => [1 => ['esperado_dbm' => -17.0], 2 => ['esperado_dbm' => -18.5]], 'hilos' => []];
            }
        });
        $m = $this->media(['potencia_dbm' => -25.5, 'longitud_onda_nm' => 1490]); // en rango absoluto, pero 7 dB bajo lo esperado
        $r = $this->revisar();
        $this->assertSame('potencia', $r['alertas'][0]['regla']);
        $this->assertStringContainsString('esperada de la caja', $r['alertas'][0]['mensaje']);

        DB::table('talento_work_order_media')->where('id', $m)->update(['potencia_dbm' => -19.5]);
        $this->assertSame('verde', $this->revisar()['semaforo']);
    }

    public function test_foto_oscura_borrosa_y_cortada_avisan_y_la_nitida_no(): void
    {
        $nitida = $this->media(['file_path' => $this->imagen('nitida', 1)]);
        $oscura = $this->media(['file_path' => $this->imagen('oscura', 2)]);
        $borrosa = $this->media(['file_path' => $this->imagen('lisa', 3)]);
        $cortada = $this->media(['file_path' => $this->imagen('cortada', 4)]);
        $r = $this->revisar();
        $porMedia = collect($r['alertas'])->where('regla', 'foto_calidad')->keyBy('media_id');
        $this->assertFalse($porMedia->has($nitida));
        $this->assertStringContainsString('oscura', $porMedia[$oscura]['mensaje']);
        $this->assertStringContainsString('borrosa', $porMedia[$borrosa]['mensaje']);
        $this->assertStringContainsString('cortada', $porMedia[$cortada]['mensaje']);
    }

    public function test_foto_repetida_en_la_orden_y_reutilizada_de_otra(): void
    {
        $uno = $this->imagen('nitida', 11);
        $copia = $this->dir . '/copia.png';
        Storage::disk('local')->copy($uno, $copia);
        $this->media(['file_path' => $uno]);
        $dup = $this->media(['file_path' => $copia]);
        $r = $this->revisar();
        $rep = collect($r['alertas'])->where('regla', 'foto_repetida')->values();
        $this->assertCount(1, $rep);
        $this->assertSame($dup, (int) $rep[0]['media_id']);

        $otra = DB::table('tasks')->insertGetId(['title' => 'Otra orden', 'status' => 'ToDo', 'tipo' => 'campo', 'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        $rutaOtra = $this->imagen('nitida', 99);
        $this->media(['file_path' => $rutaOtra, 'foto_hash' => (new EvidenciaFotoCalidad())->hash(Storage::disk('local')->path($rutaOtra))], $otra);
        $x = $this->media(['file_path' => $this->imagen('nitida', 99)]);
        $r = $this->revisar();
        $this->assertTrue(collect($r['alertas'])->contains(fn ($a) => $a['regla'] === 'foto_repetida' && (int) $a['media_id'] === $x && str_contains($a['mensaje'], 'otra orden')));
    }

    public function test_el_motor_de_huella_distingue_imagenes_distintas(): void
    {
        $c = new EvidenciaFotoCalidad();
        $a = $c->hash(Storage::disk('local')->path($this->imagen('nitida', 5)));
        $b = $c->hash(Storage::disk('local')->path($this->imagen('nitida', 5)));
        $this->assertSame($a, $b);
        $this->assertSame(0, EvidenciaFotoCalidad::distancia($a, $b));
        $this->assertGreaterThan(0, EvidenciaFotoCalidad::distancia('0000000000000000', 'ffffffffffffffff') - 63);
    }
}
