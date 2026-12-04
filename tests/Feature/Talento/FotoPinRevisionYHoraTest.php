<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 4-dic-2026: (1) el pin no se guarda sin foto (David), y la foto oscura, tapada o movida tampoco, igual que la
 * evidencia de las órdenes;
 * (2) #2361: la foto de cámara guarda la hora en que se tomó (la del teléfono, la misma del sello), salvo que sea
 * sospechosa. Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class FotoPinRevisionYHoraTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        DB::table('settings')->updateOrInsert(['key' => 'talento_fotos_rechazar_malas'], ['value' => '1']);
        Storage::fake('local');

        $this->userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Pines', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_pin_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        TalentoColaborador::query()->forceCreate(['user_id' => $this->userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa']);
        $u = User::find($this->userId);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Sanctum::actingAs($u);
    }

    /** Oscura (casi negra) o con detalle (cuadros), como en FotoNoSirveAlSubirTest. */
    private function foto(string $como): UploadedFile
    {
        $img = imagecreatetruecolor(900, 1200);
        for ($y = 0; $y < 1200; $y++) {
            for ($x = 0; $x < 900; $x++) {
                [$r, $g, $b] = $como === 'oscura'
                    ? [10, 10, 12]
                    : (((int) ($x / 30) + (int) ($y / 30)) % 2 ? [40, 60, 70] : [200, 210, 190]);
                imagesetpixel($img, $x, $y, ($r << 16) | ($g << 8) | $b);
            }
        }
        ob_start();
        imagejpeg($img, null, 90);
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent('pin.jpg', ob_get_clean());
    }

    public function test_el_pin_sin_foto_o_con_foto_oscura_no_se_guarda_y_con_una_buena_si(): void
    {
        $categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => 'Grupo sintético ' . Str::random(6), 'severidad_sugerida' => 'alta',
            'activo' => true, 'orden' => 999, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $pin = fn (array $extra = []) => $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $categoria, 'descripcion' => 'Fibra cortada en el poste',
        ] + $extra);

        $pin(['foto' => $this->foto('oscura')])->assertStatus(422)->assertJsonPath('code', 'FOTO_NO_SIRVE')->assertJsonPath('motivo', 'oscura');
        $this->assertSame(0, DB::table('talento_hallazgos')->where('recorrido_id', $carpeta)->count(), 'Sin pin a medias');

        $pin()->assertStatus(422)->assertJsonValidationErrors(['foto' => 'sin foto no se guarda']);
        $this->assertSame(0, DB::table('talento_hallazgos')->where('recorrido_id', $carpeta)->count(), 'Sin foto no hay pin');

        $conFoto = $pin(['foto' => $this->foto('detalle')])->assertCreated()->json('pin_id');
        $this->assertSame(1, DB::table('talento_hallazgo_fotos')->where('hallazgo_id', $conFoto)->count());

        // Con el interruptor apagado (Configuración de evidencias) se guarda como antes.
        DB::table('settings')->updateOrInsert(['key' => 'talento_fotos_rechazar_malas'], ['value' => '0']);
        $pin(['foto' => $this->foto('oscura')])->assertCreated();
    }

    public function test_la_foto_de_camara_guarda_la_hora_en_que_se_tomo_y_la_sospechosa_la_del_servidor(): void
    {
        $colaboradorId = (int) DB::table('talento_colaboradores')->where('user_id', $this->userId)->value('id');
        $tipoFoto = DB::table('talento_evidence_types')->insertGetId([
            'name' => 'Evidencia sintética ' . Str::random(6), 'es_firma' => false, 'permite_varias' => true,
            'requiere_justificacion' => false, 'es_lectura_dbm' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tarea = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $tipoOrden,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $tarea, 'user_id' => $this->userId]);
        $servicio = app(OrdenTrabajoUnifiedService::class);
        $subir = function (?string $hora) use ($servicio, $tarea, $colaboradorId, $tipoFoto) {
            $r = $servicio->subirEvidencia($tarea, $colaboradorId, array_filter([
                'evidence_type_id' => $tipoFoto, 'lat' => 19.5, 'lng' => -99.2, 'origen_captura' => 'camara', 'captured_at' => $hora,
            ]), $this->foto('detalle'), $this->userId);
            $this->assertTrue($r['success'], json_encode($r));

            return DB::table('talento_work_order_media')->find($r['media_id']);
        };

        // Tomada sin señal hace 2 horas y subida ahora: conserva la hora de la toma.
        $hace2h = now()->subHours(2)->startOfMinute();
        $m = $subir($hace2h->toIso8601String());
        $this->assertSame($hace2h->format('Y-m-d H:i'), Carbon::parse($m->captured_at)->format('Y-m-d H:i'));
        $this->assertTrue(Carbon::parse($m->server_captured_at)->gt(now()->subMinutes(2)), 'La subida sigue en server_captured_at');

        // De hace 5 días (fuera de las 72 h): la del servidor, y marcada si la columna existe.
        $m = $subir(now()->subDays(5)->toIso8601String());
        $this->assertTrue(Carbon::parse($m->captured_at)->gt(now()->subMinutes(2)));
        if (Schema::hasColumn('talento_work_order_media', 'hora_dispositivo_sospechosa')) {
            $this->assertTrue((bool) $m->hora_dispositivo_sospechosa);
        }

        // Sin hora del teléfono: la del servidor.
        $m = $subir(null);
        $this->assertTrue(Carbon::parse($m->captured_at)->gt(now()->subMinutes(2)));

        // El sello dice la misma hora que se guarda.
        $sello = (new \ReflectionMethod($servicio, 'selloEvidencia'))->invoke($servicio, $tarea, $this->userId, ['captured_at' => $hace2h->toIso8601String()], 19.5, -99.2);
        $this->assertStringContainsString($hace2h->copy()->setTimezone(config('app.timezone'))->format('d/m/Y H:i'), $sello);
    }
}
