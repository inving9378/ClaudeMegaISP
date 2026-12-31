<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * MapaCampoService (funciones públicas): carpetas de la red, frenos y cobertura (talento.mapa_campo.*)
 * y el técnico sin órdenes. Datos inventados en una transacción; sin SmartOLT ni red real.
 */
class MapaCampoServicioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const LAT = 19.7000;

    private const LNG = -99.1000;

    private string $raiz;

    private int $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->raiz = 'SINT-RED-' . Str::random(8);
        config([
            'talento.mapa_campo.carpetas_red' => [$this->raiz],
            'talento.mapa_campo.frenos' => true,
            'talento.mapa_campo.tarea_radio_m' => 300,
            'talento.mapa_campo.cobertura_m' => 300,
        ]);
        $this->carpeta = $this->proyecto($this->raiz);
    }

    private function proyecto(string $nombre, ?int $padre = null): int
    {
        return (int) DB::table('mapared_proyects')->insertGetId([
            'name' => $nombre, 'parent_id' => $padre, 'classification' => 'network', 'level' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function capa(string $dialog, string $nombre, float $lat, float $lng, ?int $proyecto = null): int
    {
        return (int) DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto ?? $this->carpeta,
            'classification' => 'project', 'dialog' => $dialog, 'lat' => $lat, 'lng' => $lng,
            'coords' => json_encode(['lat' => $lat, 'lng' => $lng]), 'data' => json_encode(['name' => $nombre]),
            'text' => $nombre, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ruta(string $nombre, array $puntos): int
    {
        return (int) DB::table('mapared_layers')->insertGetId([
            'type' => 'polyline', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $this->carpeta,
            'classification' => 'project', 'dialog' => 'route', 'color' => '#ff0000',
            'coords' => json_encode(array_map(fn ($p) => ['lat' => $p[0], 'lng' => $p[1]], $puntos)),
            'data' => json_encode(['name' => $nombre]), 'text' => $nombre, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tecnico(string $departamento = 'Planta externa'): array
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->assignRole(Role::findByName('TECNICO_PLANTA', 'web'));
        $colId = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'department' => $departamento,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$user, TalentoColaborador::find($colId)];
    }

    private function orden(User $user, string $status, float $lat, float $lng): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => $status, 'tipo' => 'campo', 'priority' => 'Alta',
            'start_date' => now()->toDateString(), 'finish_at' => $status === 'Done' ? now() : null,
            'geo_data' => "{$lat},{$lng}", 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $user->id]);

        return $id;
    }

    private function servicio(): MapaCampoService
    {
        return app(MapaCampoService::class);
    }

    public function test_carpetas_red_incluye_raiz_e_hijas_y_es_null_si_no_existe(): void
    {
        $hija = $this->proyecto('SINT-HIJA', $this->carpeta);
        $nieta = $this->proyecto('SINT-NIETA', $hija);
        $ajena = $this->proyecto('SINT-AJENA-' . Str::random(6));

        $ids = $this->servicio()->carpetasRed();
        $this->assertEqualsCanonicalizing([$this->carpeta, $hija, $nieta], $ids);
        $this->assertNotContains($ajena, $ids);

        config(['talento.mapa_campo.carpetas_red' => ['NO-EXISTE-' . Str::random(8)]]);
        $this->assertNull($this->servicio()->carpetasRed());

        config(['talento.mapa_campo.carpetas_red' => []]);
        $this->assertNull($this->servicio()->carpetasRed());
    }

    public function test_red_solo_trae_las_carpetas_de_la_red_y_sus_tipos(): void
    {
        $hija = $this->proyecto('SINT-HIJA', $this->carpeta);
        $ajena = $this->proyecto('SINT-AJENA-' . Str::random(6));
        $caja = $this->capa('service_box', 'CAJA-SINT', self::LAT, self::LNG);
        $poste = $this->capa('pole', 'POSTE-SINT', self::LAT, self::LNG, $hija);
        $nota = $this->capa('note', 'NOTA', self::LAT, self::LNG);
        $fuera = $this->capa('service_box', 'CAJA-AJENA', self::LAT, self::LNG, $ajena);
        $ruta = $this->ruta('RUTA-SINT', [[self::LAT, self::LNG], [self::LAT + 0.001, self::LNG]]);

        $red = $this->servicio()->red();
        $puntos = collect($red['puntos'])->keyBy(0);

        $this->assertSame('caja', $puntos[$caja][1]);
        $this->assertSame('poste', $puntos[$poste][1]);
        $this->assertFalse($puntos->has($nota));
        $this->assertFalse($puntos->has($fuera));
        $this->assertSame([$ruta], array_column($red['rutas'], 0));
        $this->assertNotEmpty($red['version']);
    }

    public function test_la_version_cambia_cuando_cambia_la_red(): void
    {
        $this->capa('service_box', 'CAJA-1', self::LAT, self::LNG);
        $v1 = $this->servicio()->versionRed();
        $this->capa('service_box', 'CAJA-2', self::LAT, self::LNG);

        $this->assertNotSame($v1, $this->servicio()->versionRed());
    }

    public function test_tecnico_sin_ordenes_solo_ve_cobertura_sin_red(): void
    {
        $this->capa('service_box', 'CAJA-SINT', self::LAT, self::LNG);
        $this->capa('pole', 'POSTE-SINT', self::LAT, self::LNG);
        [$user, $col] = $this->tecnico();

        $res = $this->servicio()->redPara($user, $col);

        $this->assertSame('cobertura', $res['alcance']);
        $this->assertSame([], $res['puntos']);
        $this->assertSame([], $res['rutas']);
        $this->assertSame([], $res['zonas']);
        $this->assertCount(1, $res['cobertura']); // solo las cajas, sin nombre
        $this->assertSame(300, $res['cobertura_m']);
        $this->assertSame(['orden' => 0], ['orden' => count($this->servicio()->ordenesDe($user)['ordenes'])]);
    }

    public function test_tecnico_con_orden_abierta_ve_la_red_solo_a_300_m(): void
    {
        $cerca = $this->capa('service_box', 'CAJA-CERCA', self::LAT + 0.001, self::LNG);   // ~111 m
        $lejos = $this->capa('service_box', 'CAJA-LEJOS', self::LAT + 0.010, self::LNG);   // ~1.1 km
        $ruta = $this->ruta('RUTA-LARGA', [[self::LAT, self::LNG], [self::LAT + 0.010, self::LNG]]);
        [$user, $col] = $this->tecnico();
        $this->orden($user, 'ToDo', self::LAT, self::LNG);

        $res = $this->servicio()->redPara($user, $col);

        $this->assertSame('cobertura', $res['alcance']);
        $ids = array_column($res['puntos'], 0);
        $this->assertContains($cerca, $ids);
        $this->assertNotContains($lejos, $ids);
        // la fibra se recorta al círculo: el tramo queda corto y empieza en la orden
        $this->assertNotEmpty($res['rutas']);
        $this->assertSame($ruta, $res['rutas'][0][0]);
        foreach ($res['rutas'] as $tramo) {
            $this->assertLessThan(self::LAT + 0.0035, max(array_column($tramo[3], 0)));
        }
        // la cobertura (halo) sigue trayendo todas las cajas
        $this->assertCount(2, $res['cobertura']);
    }

    public function test_orden_terminada_no_abre_la_red(): void
    {
        $this->capa('service_box', 'CAJA-CERCA', self::LAT + 0.001, self::LNG);
        [$user, $col] = $this->tecnico();
        $this->orden($user, 'Done', self::LAT, self::LNG);

        $this->assertSame([], $this->servicio()->redPara($user, $col)['puntos']);
    }

    public function test_el_radio_de_la_orden_sale_de_config(): void
    {
        $caja = $this->capa('service_box', 'CAJA-500', self::LAT + 0.0045, self::LNG); // ~500 m
        [$user, $col] = $this->tecnico();
        $this->orden($user, 'InProgress', self::LAT, self::LNG);

        $this->assertNotContains($caja, array_column($this->servicio()->redPara($user, $col)['puntos'], 0));

        config(['talento.mapa_campo.tarea_radio_m' => 700]);
        $this->assertContains($caja, array_column($this->servicio()->redPara($user, $col)['puntos'], 0));
    }

    public function test_la_cobertura_m_sale_de_config(): void
    {
        [$user, $col] = $this->tecnico();
        config(['talento.mapa_campo.cobertura_m' => 450]);

        $this->assertSame(450, $this->servicio()->redPara($user, $col)['cobertura_m']);
    }

    public function test_sin_frenos_o_con_admin_se_entrega_la_red_completa(): void
    {
        $lejos = $this->capa('service_box', 'CAJA-LEJOS', self::LAT + 0.010, self::LNG);
        [$user, $col] = $this->tecnico();

        config(['talento.mapa_campo.frenos' => false]);
        $res = $this->servicio()->redPara($user, $col);
        $this->assertSame('completa', $res['alcance']);
        $this->assertContains($lejos, array_column($res['puntos'], 0));

        config(['talento.mapa_campo.frenos' => true]);
        $this->assertSame('cobertura', $this->servicio()->redPara($user, $col)['alcance']);

        $user->assignRole(Role::findByName('super-administrator', 'web'));
        $this->assertTrue($this->servicio()->veRedCompleta($user, $col));
        $this->assertSame('completa', $this->servicio()->redPara($user->fresh(), $col)['alcance']);
    }

    public function test_ve_mapa_exige_colaborador_activo_y_del_area(): void
    {
        [$user, $col] = $this->tecnico();
        $this->assertTrue($this->servicio()->veMapa($user, $col));
        $this->assertTrue($this->servicio()->veCobertura($user, $col));
        $this->assertFalse($this->servicio()->veMapa(null, $col));
        $this->assertFalse($this->servicio()->veMapa($user, null));

        DB::table('talento_colaboradores')->where('id', $col->id)->update(['status' => 'inactive']);
        $this->assertFalse($this->servicio()->veMapa($user, $col->fresh()));
    }
}
