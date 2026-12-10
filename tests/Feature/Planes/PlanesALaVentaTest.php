<?php

namespace Tests\Feature\Planes;

use App\Models\User;
use App\Modules\Addons\IA\Services\Conocimiento\Lectores\LectorPlanes;
use App\Modules\Addons\Planes\Services\CatalogoPlanesInternet;
use App\Services\Asistente\Herramientas\BuscarFunciones;
use App\Services\Asistente\Herramientas\ConsultarFuncion;
use App\Services\Asistente\Sistema\CatalogoFunciones;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/**
 * #2363 — JARVIS decía «no encontré planes» y, cuando los encontraba, ofrecía también los internos.
 * Interruptor «A la venta» por plan (decisión de Irving, 10-dic) + consulta de catálogo para JARVIS.
 *
 * Sin RefreshDatabase: la migración (cambia la tabla, y eso cierra cualquier transacción) corre una vez
 * antes; cada prueba va dentro de una transacción que se deshace.
 */
class PlanesALaVentaTest extends TestCase
{
    use CreatesApplication;

    private const MIGRACION = 'app/Modules/Addons/Planes/migrations/2026_12_10_100000_planes_internet_a_la_venta.php';

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasColumn('internets', 'a_la_venta')) {
            Artisan::call('migrate', ['--path' => base_path(self::MIGRACION), '--realpath' => true, '--force' => true]);
        }
        DB::beginTransaction();
        DB::table('internets')->delete();
        Cache::forget(LectorPlanes::CACHE);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function plan(string $titulo, float $precio, bool $aLaVenta = true, int $bajadaKbps = 51200): int
    {
        return DB::table('internets')->insertGetId([
            'title' => $titulo, 'service_name' => $titulo, 'price' => $precio, 'tax_include' => 1, 'tax' => 16,
            'download_speed' => $bajadaKbps, 'upload_speed' => 10240, 'guaranteed_speed_limit' => 100, 'priority' => 'Normal',
            'aggregation' => 1, 'burst' => 0, 'a_la_venta' => $aLaVenta, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(): User
    {
        $u = new User();
        $u->forceFill(['name' => 'Prueba 2363', 'login_user' => 'prueba.2363', 'email' => 'prueba.2363@ejemplo.test', 'password' => base64_encode('x')])->save();
        $u->assignRole('super-administrator');

        return $u;
    }

    private function migracion(): object
    {
        return require base_path(self::MIGRACION);
    }

    public function test_al_instalarse_quedan_a_la_venta_los_que_tienen_precio_menos_los_de_empleados(): void
    {
        $basico = $this->plan('Prueba Básico 50', 349);
        $empleados = $this->plan('Prueba EMPLEADOS', 200);
        $empleadoTel = $this->plan('50 MB + TEL empleados prueba', 270);
        $administracion = $this->plan('prueba administracion', 0);
        $dedicado = $this->plan('Prueba Dedicado 200MB', 27029.16);

        $this->migracion()->marcarIniciales();

        $venta = DB::table('internets')->pluck('a_la_venta', 'id')->map(fn ($v) => (bool) $v);
        $this->assertTrue($venta[$basico]);
        $this->assertTrue($venta[$dedicado], 'los dedicados se quedan encendidos: Irving los apaga si no se ofrecen');
        $this->assertFalse($venta[$empleados]);
        $this->assertFalse($venta[$empleadoTel], 'EMPLEADO en minúsculas también');
        $this->assertFalse($venta[$administracion], 'los de $0 no se venden');
    }

    public function test_el_formulario_y_la_lista_de_planes_traen_la_casilla(): void
    {
        $modulo = DB::table('modules')->where('name', 'Internet')->value('id');
        $campo = DB::table('field_modules')->where('module_id', $modulo)->where('name', 'a_la_venta')->first();
        $this->assertNotNull($campo, 'la casilla está en el formulario del plan');
        $this->assertSame('16', (string) $campo->type, 'es casilla, como «IVA Incluido»');
        $this->assertSame('1', (string) $campo->default_value, 'un plan nuevo nace a la venta');
        $this->assertTrue(DB::table('column_datatable_modules')->where('module_id', $modulo)->where('name', 'a_la_venta')->exists(), 'y es columna de la lista');
    }

    public function test_el_catalogo_separa_los_que_se_venden_de_los_internos(): void
    {
        $this->plan('Prueba GAMER 100', 599, true, 102400);
        $this->plan('Prueba Básico 50', 349, true, 51200);
        $this->plan('Prueba EMPLEADOS', 200, false);
        $this->plan('prueba administracion', 0, true);

        $r = app(CatalogoPlanesInternet::class)->resumen();

        $this->assertSame(['Prueba Básico 50', 'Prueba GAMER 100'], array_column($r['a_la_venta'], 'plan'), 'solo los que se venden, del más barato al más caro');
        $this->assertSame(50.0, $r['a_la_venta'][0]['bajada_mbps']);
        $this->assertSame(349.0, $r['a_la_venta'][0]['precio_mensual']);
        $this->assertTrue($r['a_la_venta'][0]['iva_incluido']);
        $this->assertEqualsCanonicalizing(['Prueba EMPLEADOS', 'prueba administracion'], array_column($r['no_se_venden'], 'plan'), 'un plan en $0 no se vende aunque tenga la casilla');
        $this->assertStringContainsString('a_la_venta', $r['nota']);
    }

    public function test_los_bots_de_whatsapp_solo_ofrecen_los_planes_a_la_venta(): void
    {
        $this->plan('Prueba Básico 50', 349);
        $this->plan('Prueba EMPLEADOS', 200, false);
        $this->plan('Prueba Club', 30, false);

        // Los dos bots leen los planes del módulo Planes de la base (ModulosEnLaBaseTest prueba que
        // cada uno lo lea según su hija).
        $texto = app(LectorPlanes::class)->leer(['cliente_id' => null, 'consulta' => '', 'canal' => 'whatsapp']);

        $this->assertStringContainsString('Prueba Básico 50', $texto);
        $this->assertStringNotContainsString('EMPLEADOS', $texto, 'no ofrece el plan de empleados');
        $this->assertStringNotContainsString('Prueba Club', $texto);
        foreach (['WhatsAppAgent/Services/WhatsAppIAService.php', 'WhatsAppAgent/Services/AgenteVentas/AgenteVentasIAService.php'] as $archivo) {
            $this->assertStringContainsString("Orquestador::modulo(self::CLAVE_IA, 'addon-planes'", file_get_contents(app_path("Modules/Addons/{$archivo}")), $archivo);
        }
    }

    public function test_jarvis_encuentra_primero_el_catalogo_y_le_regresa_los_planes(): void
    {
        $this->plan('Prueba Básico 50', 349);
        $this->plan('Prueba EMPLEADOS', 200, false);
        $u = $this->admin();

        $f = app(CatalogoFunciones::class)->encontrar('GET', '/internet/catalogo');
        $this->assertNotNull($f, 'la consulta está disponible para JARVIS');
        $this->assertSame('consulta', $f['tipo'], 'la corre directo, sin pedir el «sí»');

        foreach (['planes de internet precios', 'planes internet', 'catálogo de planes'] as $buscar) {
            $encontradas = app(BuscarFunciones::class)->ejecutar($u, ['buscar' => $buscar])['funciones'];
            $this->assertSame('/internet/catalogo', $encontradas[0]['ruta'], "«{$buscar}» la encuentra primero");
        }

        $r = app(ConsultarFuncion::class)->ejecutar($u, ['ruta' => '/internet/catalogo']);
        $this->assertTrue($r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame(['Prueba Básico 50'], array_column($r['resultado']['a_la_venta'], 'plan'));
        $this->assertSame(['Prueba EMPLEADOS'], array_column($r['resultado']['no_se_venden'], 'plan'));
    }

    public function test_quien_ve_los_planes_puede_usar_el_catalogo_y_quien_no_no(): void
    {
        $f = app(CatalogoFunciones::class)->encontrar('GET', '/internet/catalogo');

        $conPermiso = new User();
        $conPermiso->forceFill(['name' => 'Ve planes', 'login_user' => 'prueba.2363.ve', 'email' => 'prueba.2363.ve@ejemplo.test', 'password' => base64_encode('x')])->save();
        $conPermiso->givePermissionTo('plan_view_internet');
        $sinPermiso = new User();
        $sinPermiso->forceFill(['name' => 'No ve planes', 'login_user' => 'prueba.2363.no', 'email' => 'prueba.2363.no@ejemplo.test', 'password' => base64_encode('x')])->save();

        $this->assertTrue(app(CatalogoFunciones::class)->puedeUsar($conPermiso->fresh(), $f));
        $this->assertFalse(app(CatalogoFunciones::class)->puedeUsar($sinPermiso->fresh(), $f));
    }

    public function test_una_tabla_vacia_por_no_mandar_columnas_ya_no_parece_que_no_hay_nada(): void
    {
        $this->plan('Prueba Básico 50', 349);
        $u = $this->admin();

        $r = app(ConsultarFuncion::class)->ejecutar($u, ['ruta' => '/internet/table', 'metodo' => 'POST']);

        $this->assertSame(0, $r['resultado']['recordsTotal'], 'la tabla de la pantalla sin columnas regresa vacía');
        $this->assertStringContainsString('NO quiere decir que no haya registros', $r['nota'] ?? '', 'y JARVIS sabe que tiene que buscar de otra forma');

        $conColumnas = app(ConsultarFuncion::class)->ejecutar($u, ['ruta' => '/internet/table', 'metodo' => 'POST', 'datos_json' => json_encode(['data' => ['columns' => [['data' => 'title']]], 'limits' => 10])]);
        $this->assertArrayNotHasKey('nota', $conColumnas, 'con columnas no hay aviso');
        $this->assertSame('Sí', $conColumnas['resultado']['data'][0]['a_la_venta'] ?? null, 'la lista dice «Sí»/«No»');
    }
}
