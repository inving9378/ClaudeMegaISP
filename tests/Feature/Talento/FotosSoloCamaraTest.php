<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoHallazgo;
use App\Modules\Addons\Talento\Models\TalentoRecorrido;
use App\Modules\Addons\Talento\Services\CarpetasCampoService;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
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
 * 4-dic-2026: la evidencia solo se toma con la cámara (la galería de la 1.54 se quitó para todos) y cada foto de campo
 * lleva el logo y el sello con quién, cuándo y dónde: las de las órdenes, las de la cámara del portal web y las de los
 * pines de planta externa. Reemplaza a EvidenciaGaleriaTest. 7-dic-2026: la galería vuelve solo para el jefe de un área
 * o quien tenga el permiso talento.app.galeria (pedido del jefe de planta externa, decisión de David). 9-dic-2026: solo
 * el supervisor del área Planta externa; el permiso y otras áreas ya no la dan. Datos sintéticos; correr SOLO por nombre de archivo
 * contra megaisp_test.
 */
class FotosSoloCamaraTest extends TestCase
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
        // Las fotos de prueba son lisas: la revisión de oscura/tapada/movida se prueba en FotoNoSirveAlSubirTest.
        DB::table('settings')->updateOrInsert(['key' => 'talento_fotos_rechazar_malas'], ['value' => '0']);
        Storage::fake('local');

        $this->userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Camara', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_cam_' . Str::random(8), 'password' => 'x',
            'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->colaboradorId = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $this->userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
            'created_at' => now(), 'updated_at' => now(),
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

    /** Foto blanca de 1200 × 1600 (vertical, como la del teléfono). */
    private function blanca(string $nombre = 'foto.jpg'): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cam') . '.jpg';
        $img = imagecreatetruecolor(1200, 1600);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagejpeg($img, $ruta, 95);
        imagedestroy($img);

        return new UploadedFile($ruta, $nombre, 'image/jpeg', null, true);
    }

    /** Brillo medio (0-255) del rectángulo, en la foto guardada. */
    private function brillo(string $ruta, int $x, int $y, int $ancho, int $alto): float
    {
        $img = imagecreatefromjpeg($ruta);
        $suma = 0;
        $n = 0;
        for ($i = $x; $i < $x + $ancho; $i += 3) {
            for ($j = $y; $j < $y + $alto; $j += 3) {
                $c = imagecolorat($img, $i, $j);
                $suma += ((($c >> 16) & 255) + (($c >> 8) & 255) + ($c & 255)) / 3;
                $n++;
            }
        }
        imagedestroy($img);

        return $suma / $n;
    }

    private function subir(array $extra = [])
    {
        return $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/ots/{$this->tareaId}/evidencia", array_merge([
            'foto' => $this->blanca(), 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.5, 'lng' => -99.2, 'origen_captura' => 'galeria',
        ], $extra));
    }

    public function test_la_galeria_solo_para_el_supervisor_de_planta_externa_y_la_camara_para_todos(): void
    {
        // Sin nada, la galería se rechaza; la cámara sí.
        $this->subir()->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', false);
        $id = $this->subir(['origen_captura' => 'camara'])->assertStatus(201)->json('media_id');
        $m = DB::table('talento_work_order_media')->find($id);
        $this->assertSame('camara', $m->origen_captura);
        $this->assertTrue((bool) $m->captured_in_app);

        // 9-dic-2026: el permiso talento.app.galeria ya no la da (en producción lo tenía el rol TECNICO).
        $permiso = \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'talento.app.galeria', 'guard_name' => 'web']);
        User::find($this->userId)->givePermissionTo($permiso);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', false);
        $this->subir()->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');

        // Ser supervisor de otra área tampoco.
        TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true, 'supervisor_colaborador_id' => $this->colaboradorId]);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', false);
        $this->subir()->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');

        // El supervisor de Planta externa: sí, marcada de galería (no tomada en la app).
        $planta = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii(trim($a->nombre))) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $planta->forceFill(['supervisor_colaborador_id' => $this->colaboradorId])->save();
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.galeria', true);
        $id = $this->subir()->assertStatus(201)->json('media_id');
        $m = DB::table('talento_work_order_media')->find($id);
        $this->assertSame('galeria', $m->origen_captura);
        $this->assertFalse((bool) $m->captured_in_app);
    }

    public function test_el_sello_lleva_orden_tecnico_fecha_hora_y_lugar(): void
    {
        $servicio = app(OrdenTrabajoUnifiedService::class);
        $sello = (new \ReflectionMethod($servicio, 'selloEvidencia'))->invoke(
            $servicio, $this->tareaId, $this->userId, ['captured_at' => now()->subMinutes(5)->toIso8601String()], 19.5, -99.2
        );

        [$uno, $dos] = explode("\n", $sello);
        $this->assertSame("OT #{$this->tareaId} · Sintético Camara", $uno);
        $this->assertMatchesRegularExpression('/^Meganet ISP · \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2} · 19\.50000, -99\.20000$/', $dos);
    }

    /** 14-dic-2026: la misma regla por el «Mi día» de la ficha (portal web): la galería solo para el supervisor de Planta externa. */
    public function test_por_el_portal_web_la_galeria_tampoco_sin_ser_el_supervisor(): void
    {
        $permiso = \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'portal.colaborador', 'guard_name' => 'web']);
        User::find($this->userId)->givePermissionTo($permiso);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $subir = fn (string $origen) => $this->actingAs(User::find($this->userId), 'web')->withHeaders(['Accept' => 'application/json'])
            ->post("/talento/portal/ot/task/{$this->tareaId}/evidencia", [
                'foto' => $this->blanca(), 'evidence_type_id' => $this->tipoFoto, 'lat' => 19.5, 'lng' => -99.2, 'origen_captura' => $origen,
            ]);

        $subir('galeria')->assertStatus(403)->assertJsonPath('code', 'GALERIA_SIN_PERMISO');
        $this->assertSame(0, DB::table('talento_work_order_media')->where('tarea_id', $this->tareaId)->count());
        $subir('camara')->assertStatus(201);

        $planta = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii(trim($a->nombre))) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $planta->forceFill(['supervisor_colaborador_id' => $this->colaboradorId])->save();
        $subir('galeria')->assertStatus(201);
    }

    public function test_la_foto_lleva_el_logo_del_servidor_venga_del_portal_web_o_de_la_app(): void
    {
        $servicio = app(OrdenTrabajoUnifiedService::class);
        $rutas = [];
        foreach (['portal_web', 'mobile'] as $source) {
            $r = $servicio->subirEvidencia($this->tareaId, $this->colaboradorId, [
                'evidence_type_id' => $this->tipoFoto, 'lat' => 19.5, 'lng' => -99.2, 'origen_captura' => 'camara', 'source' => $source,
            ], $this->blanca(), $this->userId);
            $this->assertTrue($r['success'], json_encode($r));
            $rutas[$source] = Storage::disk('local')->path(DB::table('talento_work_order_media')->find($r['media_id'])->file_path);
        }

        // El logo: 16 % del lado corto (192 px) a 36 px de la orilla. El pie: la franja oscura del sello.
        // 10-dic-2026: también a la de la app, porque las versiones anteriores a la 1.50 no le ponen el logo.
        $this->assertLessThan(235, $this->brillo($rutas['portal_web'], 40, 40, 180, 60), 'portal web: el servidor pone el logo');
        $this->assertLessThan(235, $this->brillo($rutas['mobile'], 40, 40, 180, 60), 'app: el servidor pone el logo aunque el teléfono no');
        foreach ($rutas as $source => $ruta) {
            $this->assertLessThan(150, $this->brillo($ruta, 1100, 1560, 90, 30), "{$source}: el sello al pie");
        }
    }

    public function test_la_foto_del_pin_lleva_el_sello_con_el_lugar_del_telefono(): void
    {
        User::find($this->userId)->givePermissionTo(['talento.work_orders.view', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => 'Grupo sintético ' . Str::random(6), 'severidad_sugerida' => 'alta',
            'activo' => true, 'orden' => 999, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');

        $pinId = $this->withHeaders(['Accept' => 'application/json'])->post("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $categoria, 'descripcion' => 'Fibra cortada en el poste',
            'foto' => $this->blanca('pin.jpg'), 'foto_lat' => 19.73101, 'foto_lng' => -99.09022,
        ])->assertCreated()->json('pin_id');

        $foto = DB::table('talento_hallazgo_fotos')->where('hallazgo_id', $pinId)->first();
        $this->assertNotNull($foto);
        $this->assertLessThan(150, $this->brillo(Storage::disk('local')->path($foto->ruta), 1100, 1560, 90, 30), 'el sello al pie');

        // El texto: con el GPS del teléfono, y sin él (app 1.55 o anterior) el lugar del pin.
        $servicio = app(CarpetasCampoService::class);
        $pin = TalentoHallazgo::find($pinId);
        $pin->capturado_at = Carbon::parse('2026-12-04 10:15:30', config('app.timezone'));
        $c = TalentoRecorrido::find($carpeta);
        $u = User::find($this->userId);
        $this->assertSame(
            "Pin {$pin->orden} · «Troncal sintética» · Sintético Camara\nMeganet ISP · 04/12/2026 10:15:30 · 19.73101, -99.09022",
            $servicio->selloPin($c, $pin, ['foto_lat' => 19.73101, 'foto_lng' => -99.09022], $u)
        );
        $this->assertStringEndsWith('· 19.73050, -99.09000 (del pin)', $servicio->selloPin($c, $pin, [], $u));
    }

    /** 10-dic-2026: el jefe de planta externa pone pines sin foto (saca las órdenes desde donde esté); los demás, no. */
    public function test_solo_el_supervisor_de_planta_externa_pone_un_pin_sin_foto(): void
    {
        User::find($this->userId)->givePermissionTo(['talento.work_orders.view', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => 'Grupo sintético ' . Str::random(6), 'severidad_sugerida' => 'alta',
            'activo' => true, 'orden' => 999, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $sinFoto = fn () => $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $categoria, 'descripcion' => 'Fibra cortada en el poste',
        ]);

        // Sin ser el jefe: la foto sigue siendo obligatoria.
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.pin_sin_foto', false);
        $sinFoto()->assertStatus(422)->assertJsonValidationErrors(['foto' => 'Toma la foto del pin: sin foto no se guarda.']);

        // El supervisor de Planta externa: el pin se guarda sin foto.
        $planta = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii(trim($a->nombre))) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $planta->forceFill(['supervisor_colaborador_id' => $this->colaboradorId])->save();
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.pin_sin_foto', true);
        $pinId = $sinFoto()->assertCreated()->json('pin_id');
        $this->assertNotNull(TalentoHallazgo::find($pinId));
        $this->assertSame(0, DB::table('talento_hallazgo_fotos')->where('hallazgo_id', $pinId)->count());
    }
}
