<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkSite;
use App\Modules\Addons\Talento\Services\OrigenDeMarcaService;
use App\Modules\Addons\Talento\Support\DispositivoDeMarca;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 24-dic-2026: al marcar el inicio del día queda desde dónde, con qué aparato y desde qué red, y el supervisor lo ve en
 * Asistencia. No bloquea: señala. Datos sintéticos (direcciones IP de documentación, RFC 5737).
 */
class OrigenDeMarcaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
    private const CELULAR = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36';
    private const IP_OFICINA = '203.0.113.10';
    private const IP_CASA = '198.51.100.7';

    private TalentoWorkSite $oficina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config(['unificacion.interruptores.asistencia_app_servicio' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        TalentoWorkSite::query()->update(['active' => false]);
        $this->oficina = TalentoWorkSite::create(['name' => 'Oficina Sintética', 'type' => 'oficina', 'latitude' => 10, 'longitude' => 10,
            'radius_m' => 100, 'active' => true, 'networks' => [self::IP_OFICINA]]);
    }

    private function persona(array $permisos = [], ?string $rol = null): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::find($id);
        $u->givePermissionTo($permisos);
        if ($rol) {
            $u->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    /** Marca desde la ficha (web) y devuelve la fila que quedó. */
    private function marcarWeb(array $datos, string $ip, string $ua = self::PC): object
    {
        $c = $this->persona(['portal.colaborador']);
        // El controlador recuerda a la persona de la petición, y en una prueba la ruta lo reutiliza entre peticiones.
        app('router')->getRoutes()->getByName('talento.portal.asistencia.checkin')->flushController();
        $this->actingAs(User::find($c->user_id))->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', $ua)
            ->postJson('/talento/portal/asistencia/checkin', $datos)->assertCreated();

        return DB::table('talento_attendances')->where('colaborador_id', $c->id)->first();
    }

    /** Marca desde la app (con el camino que usa hoy). */
    private function marcarApp(array $datos, string $ip, array $cabeceras = []): object
    {
        $c = $this->persona();
        Sanctum::actingAs(User::find($c->user_id));
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['User-Agent' => 'okhttp/4.12.0'] + $cabeceras)
            ->postJson('/talento/api/asistencia/checkin', $datos)->assertCreated();

        return DB::table('talento_attendances')->where('colaborador_id', $c->id)->first();
    }

    /** Lo que ve en la lista quien supervisa. */
    private function comoLoVeElSupervisor(object $marca): array
    {
        $jefe = $this->persona(['talento.attendance.view', 'talento.attendance.manage']);
        $r = $this->actingAs(User::find($jefe->user_id))->getJson("/talento/api/asistencia?colaborador_id={$marca->colaborador_id}")->assertOk();
        $this->assertArrayNotHasKey('check_in_user_agent', $r->json('data.0'));
        $this->assertArrayNotHasKey('networks', $r->json('data.0.site') ?? []);
        $detalle = $this->getJson("/talento/api/asistencia/{$marca->id}")->assertOk()->json('desde_donde');
        $this->assertSame($detalle, $r->json('data.0.desde_donde'));

        return $detalle;
    }

    public function test_reconoce_el_aparato(): void
    {
        $casos = [
            [self::PC, 'pc', 'Windows', 'Chrome'],
            [self::PC . ' Edg/143.0.0.0', 'pc', 'Windows', 'Edge'],
            ['Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0', 'pc', 'Linux', 'Firefox'],
            ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', 'pc', 'Mac', 'Safari'],
            [self::CELULAR, 'celular', 'Android', 'Chrome'],
            ['Mozilla/5.0 (Linux; Android 14; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36', 'tablet', 'Android', 'Chrome'],
            ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/143.0 Mobile/15E148 Safari/604.1', 'celular', 'iPhone', 'Chrome'],
            ['okhttp/4.12.0', 'celular', 'Android', 'App Talento'],
            ['TalentoEquipo/164 CFNetwork/1568.100.1 Darwin/24.0.0', 'celular', 'iPhone', 'App Talento'],
            ['curl/8.0', null, null, null],
            [null, null, null, null],
        ];
        foreach ($casos as [$ua, $tipo, $sistema, $via]) {
            $this->assertSame(['check_in_device' => $tipo, 'check_in_os' => $sistema, 'check_in_via' => $via], DispositivoDeMarca::desde($ua), (string) $ua);
        }
    }

    public function test_pc_en_la_red_de_la_oficina_cuenta_como_estar_ahi_aunque_no_tenga_buen_gps(): void
    {
        // A unos 3 km, pero con 5 km de error: no contradice a la red.
        $m = $this->marcarWeb(['lat' => 10.027, 'lng' => 10, 'accuracy' => 5000], self::IP_OFICINA);

        $this->assertSame([$this->oficina->id, $this->oficina->id, 0, null], [$m->check_in_site_id, $m->check_in_network_site_id, $m->check_in_flagged, $m->check_in_flag_reason]);
        $v = $this->comoLoVeElSupervisor($m);
        $this->assertSame(['dentro', 'Oficina Sintética', 'PC · Windows · Chrome', 'pc', 'La de Oficina Sintética'], array_values($v));
    }

    public function test_pc_desde_su_casa_queda_senalada_con_la_distancia(): void
    {
        $m = $this->marcarWeb(['lat' => 10.0378, 'lng' => 10, 'accuracy' => 30], self::IP_CASA);

        $this->assertSame([null, null, 1], [$m->check_in_site_id, $m->check_in_network_site_id, $m->check_in_flagged]);
        $this->assertSame(self::IP_CASA, $m->check_in_ip);
        $v = $this->comoLoVeElSupervisor($m);
        $this->assertSame(['fuera', 'A 4.2 km de Oficina Sintética', 'PC · Windows · Chrome', 'pc', 'Otra red'], array_values($v));
    }

    public function test_escribir_la_direccion_de_la_oficina_ya_no_pasa_como_estar_ahi(): void
    {
        $aMano = ['lat' => 10, 'lng' => 10, 'location_source' => 'manual_address'];

        $casa = $this->marcarWeb($aMano, self::IP_CASA);
        $this->assertSame([1, 'Ubicación escrita a mano, sin GPS'], [$casa->check_in_flagged, $casa->check_in_flag_reason]);
        $this->assertSame(['escrita', 'Escribió que está en Oficina Sintética'], array_slice(array_values($this->comoLoVeElSupervisor($casa)), 0, 2));

        // Desde la red de la oficina sí se le cree.
        $oficina = $this->marcarWeb($aMano, self::IP_OFICINA);
        $this->assertSame([0, null, $this->oficina->id], [$oficina->check_in_flagged, $oficina->check_in_flag_reason, $oficina->check_in_site_id]);
        $this->assertSame('dentro', $this->comoLoVeElSupervisor($oficina)['estado']);

        // La app, al final: Sanctum cambia el guard por omisión del resto de la prueba.
        $app = $this->marcarApp($aMano, self::IP_CASA);
        $this->assertSame([1, 'Ubicación escrita a mano, sin GPS'], [$app->check_in_flagged, $app->check_in_flag_reason]);
    }

    public function test_la_red_de_la_oficina_con_el_gps_lejos_se_senala(): void
    {
        foreach (['marcarWeb', 'marcarApp'] as $marcar) {
            $m = $this->$marcar(['lat' => 10.072, 'lng' => 10, 'accuracy' => 20], self::IP_OFICINA);
            $this->assertSame([null, 1], [$m->check_in_site_id, $m->check_in_flagged], $marcar);
            $this->assertSame('Su internet es el de Oficina Sintética, pero la ubicación queda a 8.0 km', $m->check_in_flag_reason, $marcar);
            $v = $this->comoLoVeElSupervisor($m);
            $this->assertSame(['fuera', 'La de Oficina Sintética'], [$v['estado'], $v['red']], $marcar);
        }
    }

    public function test_la_app_guarda_el_aparato_y_lo_marcado_sin_senal_no_usa_la_red(): void
    {
        $m = $this->marcarApp(['lat' => 10, 'lng' => 10, 'accuracy' => 10], self::IP_CASA);
        $this->assertSame([$this->oficina->id, 0, 'celular', 'App Talento'], [$m->check_in_site_id, $m->check_in_flagged, $m->check_in_device, $m->check_in_via]);
        $this->assertSame(['dentro', 'Oficina Sintética', 'Celular · Android · App Talento'], array_slice(array_values($this->comoLoVeElSupervisor($m)), 0, 3));

        // La marcó hace dos horas sin señal y la subió ya en la oficina.
        $m = $this->marcarApp(['lat' => 10.0378, 'lng' => 10, 'accuracy' => 10], self::IP_OFICINA, ['X-Hecho-En' => now()->subHours(2)->toIso8601String()]);
        $this->assertSame([null, null, null, 1], [$m->check_in_ip, $m->check_in_network_site_id, $m->check_in_site_id, $m->check_in_flagged]);
    }

    public function test_con_el_interruptor_nuevo_de_la_app_queda_igual(): void
    {
        config(['unificacion.interruptores.asistencia_app_servicio' => true]);
        $m = $this->marcarApp(['lat' => 10, 'lng' => 10, 'location_source' => 'manual_address'], self::IP_CASA);
        $this->assertSame([1, 'Ubicación escrita a mano, sin GPS', 'celular', self::IP_CASA], [$m->check_in_flagged, $m->check_in_flag_reason, $m->check_in_device, $m->check_in_ip]);
    }

    public function test_durante_una_actualizacion_se_puede_marcar_antes_de_la_migracion(): void
    {
        Schema::partialMock()->shouldReceive('hasColumn')->with('talento_work_sites', 'networks')->andReturnFalse();
        foreach (['marcarWeb', 'marcarApp'] as $marcar) {
            $m = $this->$marcar(['lat' => 10, 'lng' => 10, 'accuracy' => 10], self::IP_OFICINA);
            $this->assertSame([$this->oficina->id, 0, null, null], [$m->check_in_site_id, $m->check_in_flagged, $m->check_in_device, $m->check_in_ip], $marcar);
        }
    }

    public function test_las_marcas_anteriores_se_ven_sin_aparato(): void
    {
        $c = $this->persona();
        $id = DB::table('talento_attendances')->insertGetId(['colaborador_id' => $c->id, 'check_in_at' => now()->subWeek(), 'check_in_lat' => 10,
            'check_in_lng' => 10, 'check_in_site_id' => $this->oficina->id, 'check_in_within_geofence' => 1, 'day_type' => 'worked', 'status' => 'closed',
            'created_at' => now(), 'updated_at' => now()]);
        $v = $this->comoLoVeElSupervisor((object) ['id' => $id, 'colaborador_id' => $c->id]);
        $this->assertSame(['dentro', 'Oficina Sintética', null, null, null], array_values($v));
    }

    public function test_solo_un_administrador_ve_y_cambia_la_red_de_la_oficina(): void
    {
        $permisos = ['talento.work_sites.view', 'talento.work_sites.manage'];
        $url = "/talento/api/sitios/{$this->oficina->id}";

        $this->actingAs(User::find($this->persona($permisos)->user_id));
        $this->putJson($url, ['networks' => [self::IP_CASA]])->assertForbidden();
        $this->postJson('/talento/api/sitios', ['name' => 'Mi casa', 'type' => 'oficina', 'latitude' => 1, 'longitude' => 1, 'radius_m' => 50, 'networks' => [self::IP_CASA]])->assertForbidden();
        $this->getJson('/talento/api/sitios/config/mi-red')->assertForbidden();
        $this->putJson($url, ['radius_m' => 120])->assertOk()->assertJsonMissingPath('networks');
        $this->assertStringNotContainsString(self::IP_OFICINA, $this->getJson('/talento/api/sitios')->assertOk()->getContent());
        $this->assertSame([self::IP_OFICINA], $this->oficina->fresh()->networks);

        $this->actingAs(User::find($this->persona($permisos, 'super-administrator')->user_id))->withServerVariables(['REMOTE_ADDR' => self::IP_OFICINA]);
        $this->getJson('/talento/api/sitios/config/mi-red')->assertOk()->assertJsonPath('sugerida', self::IP_OFICINA);
        $this->putJson($url, ['networks' => [self::IP_OFICINA, '10.20.0.0/22', self::IP_OFICINA]])->assertOk();
        $this->assertSame([self::IP_OFICINA, '10.20.0.0/22'], $this->oficina->fresh()->networks);
        $this->assertSame([self::IP_OFICINA, '10.20.0.0/22'], collect($this->getJson('/talento/api/sitios')->json())->firstWhere('id', $this->oficina->id)['networks']);
        $this->putJson($url, ['networks' => ['0.0.0.0/0']])->assertUnprocessable();
        $this->putJson($url, ['networks' => []])->assertOk();
        $this->assertNull($this->oficina->fresh()->networks);
    }

    public function test_redes_validas_y_red_sugerida(): void
    {
        foreach (['203.0.113.10', '10.20.0.0/22', '10.20.0.0/20', '2001:db8::1', '2001:db8:1::/64'] as $si) {
            $this->assertTrue(OrigenDeMarcaService::redValida($si), $si);
        }
        foreach (['10.0.0.0/8', '10.20.0.0/19', '0.0.0.0/0', '10.0.0.0/33', '300.1.1.1', 'oficina', '', null, ['x'], '2001:db8::/32', '10.0.0.1/'] as $no) {
            $this->assertFalse(OrigenDeMarcaService::redValida($no), json_encode($no));
        }

        $de = fn (string $ip) => app(OrigenDeMarcaService::class)->redDe(\Illuminate\Http\Request::create('/', 'GET', server: ['REMOTE_ADDR' => $ip]));
        $this->assertSame('10.20.3.0/24', $de('10.20.3.77')['sugerida']);
        $this->assertSame('203.0.113.10', $de('203.0.113.10')['sugerida']);
        $this->assertSame('2001:db8:1:2::/64', $de('2001:db8:1:2:3:4:5:6')['sugerida']);
        $this->assertNull($de('127.0.0.1')['sugerida']);
        $this->assertNotNull($de('127.0.0.1')['aviso']);
    }

    public function test_un_sitio_inactivo_o_sin_redes_no_cuenta(): void
    {
        $servicio = app(OrigenDeMarcaService::class);
        $this->assertSame($this->oficina->id, $servicio->sitioDeLaRed(self::IP_OFICINA)?->id);
        $this->oficina->update(['active' => false]);
        $this->assertNull($servicio->sitioDeLaRed(self::IP_OFICINA));
        $this->oficina->update(['active' => true, 'networks' => null]);
        $this->assertNull($servicio->sitioDeLaRed(self::IP_OFICINA));
        $this->assertNull($servicio->sitioDeLaRed(null));
    }
}
