<?php

namespace Tests\Feature\IA;

use App\Models\Client;
use App\Models\User;
use App\Modules\Addons\IA\Controllers\IAConocimientoModulosController;
use App\Modules\Addons\IA\Controllers\IAHijasController;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAHijaSeccion;
use App\Modules\Addons\IA\Models\IAModulo;
use App\Modules\Addons\IA\Services\Conocimiento\Lectores\LectorClientes;
use App\Modules\Addons\IA\Services\Conocimiento\ModulosConocimiento;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\Marketing\Services\AiAgentService;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppIAService;
use App\Services\Asistente\AsistenteService;
use App\Services\Asistente\RegistroHerramientas;
use App\Services\Asistente\Sistema\CatalogoFunciones;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/**
 * Módulos del sistema en la Base de conocimiento (corrección de Irving, 2026-12-10): todos los
 * módulos entran a la base, cada hija consulta solo los que se le dan (y nunca los de nivel más
 * alto que el suyo), y la IA los lee en vivo. De los datos de clientes, solo el que habla.
 *
 * Sin RefreshDatabase: las migraciones corren una vez; cada prueba va en una transacción que se
 * deshace.
 */
class ModulosEnLaBaseTest extends TestCase
{
    use CreatesApplication;

    private ?int $autor = null;

    private const MIGRACIONES = [
        'app/Modules/Addons/IA/migrations/2026_12_03_100000_create_ia_base_conocimiento_tables.php',
        'app/Modules/Addons/IA/migrations/2026_12_03_100100_create_ia_chats_tables.php',
        'app/Modules/Addons/IA/migrations/2026_12_10_110000_ia_modulos_en_la_base.php',
    ];

    /** Los módulos «instalados» en estas pruebas. */
    private const REGISTRO = [
        'addon-planes' => 'Planes',
        'core-clientes' => 'Clientes',
        'addon-tickets' => 'Tickets',
        'core-crm' => 'CRM',
        'addon-flotas' => 'Flotas',
        'addon-finanzas' => 'Finanzas',
        'core-localizacion' => 'Localización',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('ia_chat_mensajes') || !Schema::hasColumn('ia_hijas', 'modulos')) {
            Artisan::call('migrate', ['--path' => array_map(fn ($m) => base_path($m), self::MIGRACIONES), '--realpath' => true, '--force' => true]);
        }
        DB::beginTransaction();
        IAHijaSeccion::query()->delete();
        IAHija::query()->delete();
        IAModulo::query()->delete();
        DB::table('module_registry')->delete();
        foreach (self::REGISTRO as $slug => $nombre) {
            DB::table('module_registry')->insert(['slug' => $slug, 'name' => $nombre, 'active' => true]);
        }
        DB::table('internets')->delete();
        Cache::forget('ia.modulos.planes_a_la_venta');
        $this->olvidar();
        app(ModulosConocimiento::class)->sincronizar();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        $this->olvidar();
        parent::tearDown();
    }

    private function olvidar(): void
    {
        IA::olvidarHayHijas();
        Orquestador::olvidar();
    }

    /** Una hija de fábrica (por su slug) atendiendo sus secciones. */
    private function hija(string $slug, array $cambios = [], bool $conSecciones = true): IAHija
    {
        $f = config("ia_hijas.fabrica.{$slug}");
        $hija = IAHija::create($cambios + [
            'slug' => $slug, 'nombre' => $f['nombre'] ?? $slug, 'canal' => $f['canal'] ?? 'chat_interno', 'nivel' => $f['nivel'] ?? 'interno',
            'usar_conocimiento' => false, 'activa' => true, 'de_fabrica' => true,
        ]);
        foreach ($conSecciones ? (array) ($f['secciones'] ?? []) : [] as $clave) {
            IAHijaSeccion::create(['clave' => $clave, 'ia_hija_id' => $hija->id]);
        }
        $this->olvidar();

        return $hija->fresh();
    }

    private function cliente(float $saldo = -350.5): int
    {
        $autor = $this->autor ??= $this->sinPermisos()->id;
        $id = DB::table('clients')->insertGetId([
            'created_by' => $autor, 'updated_by' => $autor, 'fecha_pago' => '2026-12-15 00:00:00', 'fecha_corte' => '2026-12-20 00:00:00', 'created_at' => '2024-03-01 10:00:00',
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => 'Cliente', 'father_last_name' => 'De Prueba', 'estado' => 'Activo', 'password' => 'secreto-web-123',
        ]);
        DB::table('client_internet_services')->insert([
            'client_id' => $id, 'pay_period' => 'Periodo 1', 'description' => 'Prueba Básico 50', 'price' => 349, 'estado' => 'Activo',
        ]);
        DB::table('balances')->insert(['balanceable_id' => $id, 'balanceable_type' => Client::class, 'amount' => $saldo]);
        DB::table('payments')->insert([
            'payment_method_id' => 1, 'date' => '2026-11-14', 'amount' => 349, 'receipt' => 'R-PRUEBA', 'add_by' => $autor,
            'paymentable_id' => $id, 'paymentable_type' => Client::class,
        ]);
        DB::table('tickets')->insert([
            ['customer_lead' => $id, 'topic' => 'Sin internet en la sala', 'estado' => 'Nuevo', 'hidden' => 0, 'created_at' => '2026-12-09 09:00:00'],
            ['customer_lead' => $id, 'topic' => 'Cambio de contraseña del módem', 'estado' => 'Cerrado', 'hidden' => 0, 'created_at' => '2026-11-01 09:00:00'],
        ]);

        return $id;
    }

    private function plan(string $titulo, float $precio, bool $aLaVenta = true): void
    {
        DB::table('internets')->insert([
            'title' => $titulo, 'service_name' => $titulo, 'price' => $precio, 'tax_include' => 1, 'tax' => 16,
            'download_speed' => 51200, 'upload_speed' => 10240, 'guaranteed_speed_limit' => 100, 'priority' => 'Normal',
            'aggregation' => 1, 'burst' => 0, 'a_la_venta' => $aLaVenta, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(): User
    {
        $u = new User();
        $u->forceFill(['name' => 'Prueba módulos', 'login_user' => 'prueba.modulos', 'email' => 'prueba.modulos@ejemplo.test', 'password' => base64_encode('x')])->save();
        $u->assignRole('super-administrator');

        return $u;
    }

    private function sinPermisos(): User
    {
        $u = new User();
        $u->forceFill(['name' => 'Sin permisos', 'login_user' => 'prueba.modulos.no', 'email' => 'prueba.modulos.no@ejemplo.test', 'password' => base64_encode('x')])->save();

        return $u;
    }

    private function privado(object $objeto, string $metodo, array $args = []): mixed
    {
        $m = new \ReflectionMethod($objeto, $metodo);
        $m->setAccessible(true);

        return $m->invoke($objeto, ...$args);
    }

    // ── La base ────────────────────────────────────────────────────────────────────────────────

    public function test_todos_los_modulos_instalados_entran_a_la_base_con_su_nivel(): void
    {
        $base = IAModulo::pluck('nivel', 'slug')->all();

        $this->assertEqualsCanonicalizing(array_keys(self::REGISTRO), array_keys($base), 'todos, por defecto');
        $this->assertTrue(IAModulo::where('incluido', false)->doesntExist(), 'todos incluidos');
        $this->assertSame('publico', $base['addon-planes']);
        $this->assertSame('clientes', $base['core-clientes']);
        $this->assertSame('clientes', $base['addon-tickets']);
        $this->assertSame('confidencial', $base['addon-finanzas']);
        $this->assertSame('interno', $base['addon-flotas'], 'los demás, interno');
    }

    public function test_sincronizar_agrega_los_nuevos_y_respeta_lo_que_se_ajusto(): void
    {
        IAModulo::where('slug', 'addon-flotas')->update(['nivel' => 'confidencial', 'incluido' => false, 'notas' => 'No hablar de unidades']);
        DB::table('module_registry')->where('slug', 'addon-flotas')->update(['name' => 'Flotas y unidades']);
        DB::table('module_registry')->insert(['slug' => 'addon-nuevo', 'name' => 'Nuevo', 'active' => true]);
        DB::table('module_registry')->insert(['slug' => 'addon-apagado', 'name' => 'Apagado', 'active' => false]);

        $this->assertSame(1, app(ModulosConocimiento::class)->sincronizar());

        $flotas = IAModulo::where('slug', 'addon-flotas')->first();
        $this->assertSame(['confidencial', false, 'No hablar de unidades', 'Flotas y unidades'], [$flotas->nivel, $flotas->incluido, $flotas->notas, $flotas->nombre]);
        $this->assertTrue(IAModulo::where('slug', 'addon-nuevo')->where('incluido', true)->where('nivel', 'interno')->exists());
        $this->assertFalse(IAModulo::where('slug', 'addon-apagado')->exists(), 'solo los activos');
        $this->assertSame(0, app(ModulosConocimiento::class)->sincronizar(), 'la segunda vez no hay nuevos');
    }

    // ── Qué consulta cada hija ─────────────────────────────────────────────────────────────────

    public function test_de_fabrica_cada_hija_consulta_lo_de_su_tipo(): void
    {
        $m = app(ModulosConocimiento::class);
        $jarvis = $this->hija('jarvis');
        $copia = $this->hija('jarvis', ['slug' => 'jarvis_claude_haiku_4_5'], false);
        $soporte = $this->hija('soporte_whatsapp');
        $ventas = $this->hija('ventas_whatsapp');
        $maria = $this->hija('maria');
        $lectora = $this->hija('lectora');
        $aMano = IAHija::create(['slug' => 'hecha_a_mano', 'nombre' => 'A mano', 'canal' => 'chat_interno', 'nivel' => 'confidencial', 'usar_conocimiento' => false, 'activa' => true, 'de_fabrica' => false]);

        $this->assertSame(ModulosConocimiento::TODOS, $m->acceso($jarvis));
        $this->assertTrue($m->tieneTodos($jarvis));
        $this->assertSame(ModulosConocimiento::TODOS, $m->acceso($copia), 'la copia por modelo de JARVIS, igual');
        $this->assertEqualsCanonicalizing(['addon-planes', 'core-clientes', 'addon-tickets'], $m->permitidos($soporte));
        $this->assertEqualsCanonicalizing(['addon-planes', 'core-clientes', 'addon-tickets'], $m->permitidos($maria));
        $this->assertSame(['addon-planes'], $m->permitidos($ventas));
        $this->assertSame([], $m->permitidos($lectora), 'la que no conversa, ninguno');
        $this->assertSame([], $m->permitidos($aMano), 'una hecha a mano empieza sin módulos');
    }

    public function test_nunca_consulta_un_modulo_de_nivel_mas_alto_que_el_suyo(): void
    {
        $ventas = $this->hija('ventas_whatsapp', ['modulos' => ['addon-planes', 'core-clientes', 'addon-tickets']]);
        $cliente = $this->cliente();

        $this->assertSame(['addon-planes'], app(ModulosConocimiento::class)->permitidos($ventas), 'Ventas es de nivel Público');
        $this->assertNull(Orquestador::modulo('whatsapp.ventas', 'core-clientes', ['cliente_id' => $cliente]), 'nunca le llegan datos de un cliente');

        IAModulo::where('slug', 'addon-planes')->update(['nivel' => 'interno']);
        ModulosConocimiento::olvidar();
        $this->assertSame([], app(ModulosConocimiento::class)->permitidos($ventas), 'subir el nivel del módulo se lo quita');
    }

    public function test_un_modulo_fuera_de_la_base_no_lo_consulta_nadie_y_jarvis_pierde_las_consultas_libres(): void
    {
        $jarvis = $this->hija('jarvis');
        $soporte = $this->hija('soporte_whatsapp');
        $this->plan('Prueba Básico 50', 349);

        IAModulo::where('slug', 'addon-planes')->update(['incluido' => false]);
        ModulosConocimiento::olvidar();
        $m = app(ModulosConocimiento::class);

        $this->assertFalse($m->permite($soporte, 'addon-planes'));
        $this->assertFalse($m->permite($jarvis, 'addon-planes'));
        $this->assertFalse($m->tieneTodos($jarvis), 'ya no consulta todos');
        $this->assertNull(Orquestador::modulo('whatsapp.soporte', 'addon-planes'));
    }

    public function test_una_hija_apagada_o_una_seccion_sin_hija_no_lee_nada(): void
    {
        $this->plan('Prueba Básico 50', 349);
        $this->hija('soporte_whatsapp', ['activa' => false]);

        $this->assertNull(Orquestador::modulo('whatsapp.soporte', 'addon-planes'));
        $this->assertSame('', Orquestador::datos('whatsapp.soporte'));
        $this->assertNull(Orquestador::modulo('whatsapp.ventas', 'addon-planes'), 'sin hija, la sección no funciona');
        $this->assertFalse(Orquestador::puedeModulo('whatsapp.ventas', 'addon-planes'));
    }

    // ── Lo que leen ────────────────────────────────────────────────────────────────────────────

    public function test_soporte_lee_solo_al_cliente_que_habla_con_su_saldo_bien_dicho_y_sin_contrasena(): void
    {
        $this->hija('soporte_whatsapp');
        $debe = $this->cliente(-350.5);
        $aFavor = $this->cliente(120);
        $servicio = app(WhatsAppIAService::class);

        $texto = $this->privado($servicio, 'infoCliente', [$debe, 'hola']);
        $this->assertStringContainsString('Cliente De Prueba', $texto);
        $this->assertStringContainsString('debe $350.50 MXN', $texto);
        $this->assertStringContainsString('Prueba Básico 50 ($349.00 MXN al mes)', $texto);
        $this->assertStringContainsString('Fecha de pago: 15/12/2026', $texto);
        $this->assertStringContainsString('Último pago: $349.00 MXN el 14/11/2026', $texto, 'el último pago de verdad, no la fecha de pago');
        $this->assertStringContainsString('Tiene 1 reporte abierto', $texto, 'antes decía siempre 0');
        $this->assertStringContainsString('Sin internet en la sala', $texto);
        $this->assertStringNotContainsString('Cambio de contraseña del módem', $texto, 'los cerrados no');
        $this->assertStringNotContainsString('secreto-web-123', $texto, 'nunca la contraseña');

        $texto = $this->privado($servicio, 'infoCliente', [$aFavor, 'hola']);
        $this->assertStringContainsString('tiene $120.00 MXN a favor (no debe nada)', $texto, 'antes lo ponía como deuda');
        $this->assertStringNotContainsString('debe $', $texto);
    }

    public function test_sin_cliente_identificado_no_ve_ninguna_cuenta_y_junta_datos_para_el_prospecto(): void
    {
        $this->hija('soporte_whatsapp');
        $this->cliente();

        $texto = $this->privado(app(WhatsAppIAService::class), 'infoCliente', [null, 'quiero contratar']);

        $this->assertSame(LectorClientes::desconocido(), $texto);
        $this->assertStringContainsString('no puedes ver datos de ninguna cuenta', $texto);
        $this->assertStringContainsString('darlo de alta como prospecto', $texto);
        $this->assertStringNotContainsString('Cliente De Prueba', $texto);
    }

    public function test_sin_el_modulo_clientes_soporte_no_sabe_de_cuentas_y_sin_planes_no_da_precios(): void
    {
        $this->hija('soporte_whatsapp', ['modulos' => []]);
        $cliente = $this->cliente();
        $this->plan('Prueba Básico 50', 349);

        $texto = $this->privado(app(WhatsAppIAService::class), 'infoCliente', [$cliente, 'cuánto debo']);
        $this->assertStringContainsString('No tienes acceso a los datos de los clientes', $texto);
        $this->assertStringNotContainsString('350', $texto);
        $this->assertNull(Orquestador::modulo('whatsapp.soporte', 'addon-planes'), 'el bot usa entonces «un asesor te informará»');
    }

    public function test_los_planes_solo_los_que_estan_a_la_venta_y_las_notas_del_equipo(): void
    {
        $this->hija('ventas_whatsapp');
        $this->plan('Prueba Básico 50', 349);
        $this->plan('Prueba EMPLEADOS', 200, false);
        IAModulo::where('slug', 'addon-planes')->update(['notas' => 'La instalación es gratis este mes.']);
        ModulosConocimiento::olvidar();

        $texto = Orquestador::modulo('whatsapp.ventas', 'addon-planes');

        $this->assertStringContainsString('Prueba Básico 50', $texto);
        $this->assertStringNotContainsString('EMPLEADOS', $texto);
        $this->assertStringEndsWith('Lo que el equipo dice de esto: La instalación es gratis este mes.', $texto);
    }

    public function test_al_cambiar_un_plan_las_ias_lo_ven_en_su_siguiente_mensaje(): void
    {
        $this->hija('ventas_whatsapp');
        $this->plan('Prueba Básico 50', 349);
        $this->assertStringContainsString('349', Orquestador::modulo('whatsapp.ventas', 'addon-planes'));

        $plan = \App\Models\Internet::where('title', 'Prueba Básico 50')->first();
        $plan->price = 399;
        $plan->save();

        $texto = Orquestador::modulo('whatsapp.ventas', 'addon-planes');
        $this->assertStringContainsString('399', $texto, 'sin esperar los 5 min de memoria');
        $this->assertStringNotContainsString('349', $texto);
    }

    public function test_marketing_no_tiene_la_herramienta_de_planes_sin_el_modulo(): void
    {
        $this->hija('marketing_whatsapp');
        $servicio = app(AiAgentService::class);
        $this->assertTrue($this->privado($servicio, 'herramientaPermitida', ['query_plans']));
        $this->assertTrue($this->privado($servicio, 'herramientaPermitida', ['check_coverage']));

        IAHija::where('slug', 'marketing_whatsapp')->update(['modulos' => json_encode([])]);
        $this->olvidar();
        $this->assertFalse($this->privado($servicio, 'herramientaPermitida', ['query_plans']));
        $this->assertTrue($this->privado($servicio, 'herramientaPermitida', ['check_coverage']), 'la cobertura no es de un módulo');
    }

    public function test_los_datos_juntos_traen_cliente_primero_y_vista_previa_sin_cuentas(): void
    {
        $soporte = $this->hija('soporte_whatsapp');
        $cliente = $this->cliente();
        $this->plan('Prueba Básico 50', 349);

        $datos = Orquestador::datos('whatsapp.soporte', ['cliente_id' => $cliente]);
        $this->assertStringStartsWith('# Datos del sistema (en vivo)', $datos);
        $this->assertLessThan(strpos($datos, '## Planes de internet a la venta'), strpos($datos, '## Información del cliente'));

        $armado = (new Orquestador())->armar($soporte, 'hola');
        $this->assertEqualsCanonicalizing(['addon-planes', 'core-clientes', 'addon-tickets'], $armado['modulos']);
        $this->assertStringNotContainsString('Cliente De Prueba', $armado['datos'], 'la vista previa no muestra cuentas');
        $this->assertStringContainsString('Prueba Básico 50', $armado['datos']);
    }

    // ── JARVIS ─────────────────────────────────────────────────────────────────────────────────

    public function test_el_catalogo_de_jarvis_se_arma_igual_fuera_de_una_peticion_web(): void
    {
        // Como en artisan o en una cola: el router aún no conoce «web» ni «auth».
        $router = app('router');
        foreach (['middlewareGroups' => [], 'middleware' => []] as $prop => $vacio) {
            $r = new \ReflectionProperty($router, $prop);
            $r->setAccessible(true);
            $r->setValue($router, $vacio);
        }
        $estatico = new \ReflectionProperty(CatalogoFunciones::class, 'rutas');
        $estatico->setAccessible(true);
        $estatico->setValue(null, null);
        \Illuminate\Support\Facades\Cache::flush();

        $catalogo = app(CatalogoFunciones::class);
        $this->assertNotEmpty($catalogo->rutas(), 'el catálogo no sale vacío');
        $this->assertNotNull($catalogo->encontrar('GET', '/internet/catalogo'));
        $this->assertNotEmpty($router->getMiddlewareGroups(), 'el router ya conoce los grupos de la web');
    }

    public function test_jarvis_sin_un_modulo_no_ve_sus_funciones_ni_sus_herramientas(): void
    {
        $jarvis = $this->hija('jarvis');
        $u = $this->admin();
        $catalogo = app(CatalogoFunciones::class);
        $planes = $catalogo->encontrar('GET', '/internet/catalogo');
        $registro = fn () => array_keys((new RegistroHerramientas(app(\App\Services\Asistente\ConocimientoAsistente::class)))->disponiblesPara($u));
        $this->assertNotNull($planes);
        $this->assertTrue($catalogo->puedeUsar($u, $planes));
        $this->assertContains('consultar_datos', $registro(), 'con todos, consultas libres');
        $this->assertContains('buscar_cliente', $registro());

        $todos = array_keys(self::REGISTRO);
        $this->assertSame([ModulosConocimiento::TODOS], app(ModulosConocimiento::class)->normalizar($jarvis, $todos), 'marcar todos = «todos»');
        $jarvis->update(['modulos' => array_values(array_diff($todos, ['addon-planes', 'core-clientes']))]);
        $this->olvidar();

        $this->assertFalse($catalogo->puedeUsar($u, $planes), 'ni el administrador: la hija no lo tiene');
        $this->assertStringContainsString('no tiene permitido consultar el módulo «Planes»', $catalogo->porQueNo($u, $planes));
        $this->assertNotContains('consultar_datos', $registro(), 'sin todos, sin consultas libres');
        $this->assertNotContains('buscar_cliente', $registro());
        $this->assertContains('listar_tickets', $registro(), 'las de otros módulos siguen');
        $busqueda = app(\App\Services\Asistente\Herramientas\BuscarFunciones::class)->ejecutar($u, ['buscar' => 'planes de internet precios']);
        $this->assertNotContains('/internet/catalogo', array_column($busqueda['funciones'], 'ruta'));
        $this->assertContains('Planes', $busqueda['modulos_sin_permiso'] ?? [], 'al buscar, sabe que es de un módulo que no tiene');
        $this->assertStringContainsString('no tiene permitido consultar ese módulo', $busqueda['nota']);
        $general = ['controlador' => 'App\\Http\\Controllers\\HomeController'];
        $this->assertTrue(app(ModulosConocimiento::class)->permiteRuta($jarvis->fresh(), $general), 'las generales del sistema, sí');
    }

    // ── Pantallas ──────────────────────────────────────────────────────────────────────────────

    public function test_las_rutas_piden_su_permiso(): void
    {
        $permisos = fn (string $metodo, string $uri) => collect(Route::getRoutes()->match(Request::create($uri, $metodo))->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))->values()->all();

        $this->assertContains('permission:ia_view_conocimiento', $permisos('GET', '/ia/conocimiento/modulos'));
        $this->assertContains('permission:ia_view_conocimiento', $permisos('GET', '/ia/conocimiento/modulos/1/vista-previa'));
        $this->assertContains('permission:ia_manage_conocimiento', $permisos('POST', '/ia/conocimiento/modulos/1'));
        $this->assertContains('permission:ia_manage_hijas', $permisos('POST', '/ia/conocimiento/modulos/1/hijas'));
    }

    public function test_la_pantalla_guarda_nivel_incluido_notas_y_hijas(): void
    {
        $this->actingAs($this->admin());
        $jarvis = $this->hija('jarvis');
        $soporte = $this->hija('soporte_whatsapp');
        $ventas = $this->hija('ventas_whatsapp');
        $this->hija('lectora');
        $c = app(IAConocimientoModulosController::class);
        $tickets = IAModulo::where('slug', 'addon-tickets')->first();
        $flotas = IAModulo::where('slug', 'addon-flotas')->first();

        $lista = $c->lista()->getData(true)['data'];
        $this->assertCount(count(self::REGISTRO), $lista['modulos']);
        $this->assertNotContains('lectora', array_column($lista['hijas'], 'nombre'), 'la que no conversa no sale');
        $fila = collect($lista['modulos'])->firstWhere('slug', 'addon-tickets');
        $this->assertEqualsCanonicalizing([$jarvis->id, $soporte->id], $fila['hijas']);
        $this->assertNotNull($fila['lectura']);

        $r = $c->guardar(Request::create('/', 'POST', ['nivel' => 'interno', 'incluido' => true, 'notas' => 'Sólo reportes abiertos']), $tickets->id)->getData(true)['data'];
        $this->assertSame(['interno', 'Sólo reportes abiertos'], [$r['nivel'], $r['notas']]);
        $this->assertSame([$jarvis->id], $r['hijas'], 'Soporte (nivel Clientes) ya no lo alcanza');

        // Quitarle a JARVIS un módulo le guarda todos los demás; a Ventas no se le puede dar Flotas (no tiene lectura).
        $r = $c->hijas(Request::create('/', 'POST', ['hijas' => [$ventas->id]]), $flotas->id)->getData(true)['data'];
        $this->assertSame([], $r['hijas']);
        $guardado = $jarvis->fresh()->modulos;
        $this->assertNotContains('addon-flotas', $guardado);
        $this->assertContains('addon-planes', $guardado);
        $this->assertFalse(app(ModulosConocimiento::class)->tieneTodos($jarvis->fresh()));

        $r = $c->hijas(Request::create('/', 'POST', ['hijas' => [$jarvis->id]]), $flotas->id)->getData(true)['data'];
        $this->assertSame([$jarvis->id], $r['hijas']);
        $this->assertSame([ModulosConocimiento::TODOS], $jarvis->fresh()->modulos, 'devolverle el que faltaba = «todos» otra vez');

        $vista = $c->vistaPrevia(IAModulo::where('slug', 'core-clientes')->value('id'))->getData(true)['data'];
        $this->assertTrue($vista['por_cliente']);
        $this->assertSame(LectorClientes::desconocido(), $vista['texto'], 'sin datos de ninguna cuenta');
    }

    public function test_al_editar_una_hija_se_guardan_sus_modulos_validados(): void
    {
        $this->actingAs($this->admin());
        $soporte = $this->hija('soporte_whatsapp');
        $c = app(IAHijasController::class);
        $base = ['nombre' => $soporte->nombre, 'canal' => 'whatsapp', 'nivel' => 'clientes', 'usar_conocimiento' => false, 'activa' => true];

        $r = $c->guardar(Request::create('/', 'POST', $base + ['modulos' => ['addon-planes', 'addon-flotas', 'no-existe']]), $soporte->id)->getData(true)['data'];
        $this->assertSame(['addon-planes'], $r['modulos'], 'sin lectura (Flotas) o inexistentes, no se guardan');
        $this->assertSame(['addon-planes'], $r['modulos_permitidos']);

        $r = $c->guardar(Request::create('/', 'POST', $base + ['modulos' => '*']), $soporte->id)->getData(true)['data'];
        $this->assertEqualsCanonicalizing(['addon-planes', 'core-clientes', 'addon-tickets'], $r['modulos'], 'a una de WhatsApp, «todos» = los que tienen lectura');

        $r = $c->guardar(Request::create('/', 'POST', $base), $soporte->id)->getData(true)['data'];
        $this->assertEqualsCanonicalizing(['addon-planes', 'core-clientes', 'addon-tickets'], $r['modulos'], 'si no viene, no se toca');

        $r = $c->guardar(Request::create('/', 'POST', $base + ['modulos' => null]), $soporte->id)->getData(true)['data'];
        $this->assertEqualsCanonicalizing(['addon-planes', 'core-clientes', 'addon-tickets'], $r['modulos'], 'null = los de fábrica');
        $this->assertNull($soporte->fresh()->modulos);

        $lista = $c->lista()->getData(true)['data'];
        $this->assertCount(count(self::REGISTRO), $lista['modulos'], 'el editor trae los módulos');
    }
}
