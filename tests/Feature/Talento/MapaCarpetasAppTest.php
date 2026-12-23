<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Pestaña «Mapa» de la app (19-nov-2026): la red solo para ver, las órdenes de la persona con su
 * ubicación y las carpetas de pines que envía al encargado. Datos sintéticos en una transacción.
 */
class MapaCarpetasAppTest extends TestCase
{
    use CatalogoDeCarpetasDePrueba, CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private int $tecnicoId;

    private int $categoriaId;

    protected function setUp(): void
    {
        parent::setUp();
        // La foto del pin es lisa: la revisión de oscura/tapada/movida del pin se prueba en FotoPinRevisionYHoraTest.
        DB::table('settings')->updateOrInsert(['key' => 'talento_fotos_rechazar_malas'], ['value' => '0']);
        Storage::fake('local');
        $this->tecnicoId = $this->usuario();
        $this->categoriaId = (int) DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Categoría sintética ' . Str::random(6), 'severidad_sugerida' => 'alta', 'activo' => true, 'orden' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function usuario(string $departamento = 'Planta externa'): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($id)->assignRole(Role::findByName('TECNICO_PLANTA', 'web'));
        DB::table('talento_colaboradores')->insert([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'department' => $departamento,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function como(int $userId): void
    {
        Sanctum::actingAs(User::find($userId));
    }

    private function orden(string $status, array $extra = [], ?int $userId = null): int
    {
        $id = DB::table('tasks')->insertGetId($extra + [
            'title' => 'Orden de prueba', 'status' => $status, 'tipo' => 'campo', 'priority' => 'Alta',
            'start_date' => '2026-11-19', 'finish_at' => $status === 'Done' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $userId ?? $this->tecnicoId]);

        return $id;
    }

    private function capa(string $dialog, string $nombre, float $lat, float $lng, ?int $proyecto = null): int
    {
        $proyecto ??= DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO', 'classification' => 'network', 'level' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => json_encode(['lat' => $lat, 'lng' => $lng]), 'lat' => $lat, 'lng' => $lng, 'dialog' => $dialog,
            'data' => json_encode(['name' => $nombre]), 'text' => $nombre, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pin(int $carpetaId, array $datos = [])
    {
        return $this->post("/talento/api/carpetas/{$carpetaId}/pines", $datos + [
            'lat' => 19.7301, 'lng' => -99.0902, 'precision_m' => 6.4,
            'categoria_id' => $this->categoriaId, 'descripcion' => 'Caja caída en el poste', 'foto' => $this->fotoDePin(),
        ], ['Accept' => 'application/json']);
    }

    public function test_la_red_sale_compacta_sin_notas_ni_clientes_y_confirma_version(): void
    {
        $caja = $this->capa('service_box', 'CAJA-SINT', 19.73, -99.09);
        $nota = $this->capa('note', 'NOTA INTERNA', 19.74, -99.08);
        config(['talento.mapa_campo.frenos' => false]); // la red completa; los frenos se prueban abajo
        $this->como($this->tecnicoId);

        $red = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $puntos = collect($red['puntos'])->keyBy(0);
        $this->assertSame([$caja, 'caja', 'CAJA-SINT', 19.73, -99.09], $puntos[$caja]);
        $this->assertFalse($puntos->has($nota));

        $this->getJson('/talento/api/mapa/red?version=' . urlencode($red['version']))
            ->assertOk()->assertExactJson(['version' => $red['version'], 'sin_cambios' => true]);
    }

    /** 23-nov-2026: una copia vieja de la red en otra carpeta se encimaba sobre la vigente («líneas duplicadas»). */
    public function test_la_app_dibuja_solo_las_carpetas_de_la_red_vigente(): void
    {
        $raiz = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-RED VIGENTE', 'classification' => 'project', 'level' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $distrito = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-DISTRITO', 'parent_id' => $raiz, 'classification' => 'project', 'level' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $vigente = $this->capa('service_box', 'CAJA-VIGENTE', 19.73, -99.09, $distrito);
        $copia = $this->capa('service_box', 'CAJA-COPIA', 19.73, -99.09);
        config(['talento.mapa_campo.frenos' => false]);
        $this->como($this->tecnicoId);

        config(['talento.mapa_campo.carpetas_red' => ['sint-red vigente']]);
        $con = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertTrue(collect($con['puntos'])->pluck(0)->contains($vigente));
        $this->assertFalse(collect($con['puntos'])->pluck(0)->contains($copia));

        config(['talento.mapa_campo.carpetas_red' => ['NO EXISTE']]);
        $sin = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertNotSame($con['version'], $sin['version'], 'Al cambiar las carpetas la app vuelve a bajar la red.');
        $this->assertTrue(collect($sin['puntos'])->pluck(0)->contains($copia), 'Si ninguna carpeta existe se dibuja todo, como antes.');
    }

    /**
     * 10-dic-2026 (plática de la dirección): el técnico ya no ve toda la red. Ve la cobertura (el halo de cada caja, sin
     * líneas ni nombres) y, de sus órdenes abiertas, la zona; al cerrar la orden ya no.
     * 14-dic-2026: y la red a 300 m a la redonda de cada orden abierta: cajas, postes y la fibra recortada al círculo.
     */
    public function test_frenos_el_tecnico_ve_cobertura_y_la_red_a_300_m_de_sus_ordenes_abiertas(): void
    {
        config(['talento.mapa_campo.frenos' => true, 'talento.mapa_campo.tarea_radio_m' => 300]);
        $cerca = $this->capa('service_box', 'CAJA-CERCA', 19.7301, -99.0901);
        $lejos = $this->capa('service_box', 'CAJA-LEJOS', 19.80, -99.20);
        $poste = $this->capa('pole', 'POSTE-SINT', 19.7302, -99.0902);
        // A ~500 m de la orden: antes salía (3 cajas a menos de 1.5 km), con la regla de 300 m ya no.
        $a500 = $this->capa('service_box', 'CAJA-500M', 19.7350, -99.0905);
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO', 'classification' => 'network', 'level' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $ruta = DB::table('mapared_layers')->insertGetId([
            'type' => 'polyline', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => json_encode([['lat' => 19.73, 'lng' => -99.09], ['lat' => 19.74, 'lng' => -99.10]]), 'dialog' => 'route',
            'data' => json_encode(['name' => 'TRONCAL-SINT']), 'text' => 'TRONCAL-SINT', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rutaLejos = DB::table('mapared_layers')->insertGetId([
            'type' => 'polyline', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => json_encode([['lat' => 19.80, 'lng' => -99.20], ['lat' => 19.81, 'lng' => -99.21]]), 'dialog' => 'route',
            'data' => json_encode(['name' => 'RUTA-LEJOS']), 'text' => 'RUTA-LEJOS', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $zona = DB::table('mapared_layers')->insertGetId([
            'type' => 'polygon', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => json_encode([['lat' => 19.72, 'lng' => -99.10], ['lat' => 19.72, 'lng' => -99.08], ['lat' => 19.74, 'lng' => -99.08], ['lat' => 19.74, 'lng' => -99.10]]),
            'dialog' => 'region', 'data' => json_encode(['name' => 'ZONA-SINT']), 'text' => 'ZONA-SINT', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->como($this->tecnicoId);

        // Sin órdenes: solo la cobertura, sin rutas, sin cajas con nombre, sin zonas.
        $sin = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertSame('cobertura', $sin['alcance']);
        $this->assertSame([], $sin['rutas']);
        $this->assertSame([], $sin['puntos']);
        $this->assertSame([], $sin['zonas']);
        $this->assertContains([19.7301, -99.0901], $sin['cobertura']);
        $this->assertSame(300, $sin['cobertura_m']);
        $this->assertStringNotContainsString('CAJA-CERCA', json_encode($sin));

        // Con una orden abierta junto a la caja: lo que está a 300 m (caja, poste, la fibra recortada) y su zona.
        $orden = $this->orden('InProgress', ['geo_data' => '19.7305,-99.0905']);
        $con = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertSame([$cerca, $poste], array_column($con['puntos'], 0));
        $this->assertSame([$zona], array_column($con['zonas'], 0));
        $this->assertSame([$ruta], array_column($con['rutas'], 0), 'Solo la fibra que pasa por el círculo, en un tramo.');
        $tramo = $con['rutas'][0][3];
        $this->assertSame([19.73, -99.09], $tramo[0], 'La ruta arranca dentro del círculo.');
        $this->assertEqualsWithDelta(300, $this->metros([19.7305, -99.0905], end($tramo)), 2, 'Y se corta en el borde de los 300 m.');
        foreach ($tramo as $pt) {
            $this->assertLessThanOrEqual(301, $this->metros([19.7305, -99.0905], $pt));
        }
        $this->assertNotSame($sin['version'], $con['version'], 'Al abrir la orden la app vuelve a bajar la red.');

        // Dos órdenes cercanas sobre la misma ruta: un solo tramo (la unión de los círculos), sin repetir la fibra.
        $otra = $this->orden('ToDo', ['geo_data' => '19.7320,-99.0920']);
        $dos = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertSame([$ruta], array_column($dos['rutas'], 0));
        $this->assertEqualsWithDelta(300, $this->metros([19.7320, -99.0920], end($dos['rutas'][0][3])), 2);
        DB::table('tasks')->where('id', $otra)->update(['status' => 'Done', 'finish_at' => now()]);

        // Al cerrar la orden ya no las ve.
        DB::table('tasks')->where('id', $orden)->update(['status' => 'Done', 'finish_at' => now()]);
        $cerrada = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertSame([], $cerrada['puntos']);
        $this->assertSame([], $cerrada['rutas']);
        $this->assertSame($sin['version'], $cerrada['version']);

        // Quien revisa las carpetas (y el jefe de planta externa) ve la red completa.
        User::find($this->tecnicoId)->givePermissionTo('talento.recorridos.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->como($this->tecnicoId);
        $completa = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertSame('completa', $completa['alcance']);
        $this->assertTrue(collect($completa['puntos'])->pluck(0)->contains($lejos));
        $this->assertTrue(collect($completa['puntos'])->pluck(0)->contains($poste));
        $this->assertTrue(collect($completa['rutas'])->pluck(0)->contains($ruta));
        $this->assertTrue(collect($completa['rutas'])->pluck(0)->contains($rutaLejos));
        $this->assertTrue(collect($completa['puntos'])->pluck(0)->contains($a500));
    }

    private function metros(array $a, array $b): float
    {
        $dLat = deg2rad($b[0] - $a[0]);
        $dLng = deg2rad($b[1] - $a[1]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;

        return 2 * 6371000.0 * asin(min(1.0, sqrt($h)));
    }

    public function test_mis_ordenes_salen_con_su_ubicacion_y_solo_las_mias(): void
    {
        $info = DB::table('client_main_information')->insertGetId(['name' => 'Cliente sintético', 'client_id' => 990000 + random_int(1, 9999), 'geo_data' => '19.7123,-99.0456', 'created_at' => now(), 'updated_at' => now()]);
        $conCliente = $this->orden('ToDo', ['client_main_information_id' => $info]);
        $conGeo = $this->orden('InProgress', ['geo_data' => '19.70,-99.05']);
        $sinUbicacion = $this->orden('ToDo');
        $terminadaVieja = $this->orden('Done', ['geo_data' => '19.70,-99.05', 'finish_at' => now()->subDays(20)]);
        $ajena = $this->orden('ToDo', ['geo_data' => '19.70,-99.05'], $this->usuario());
        $this->como($this->tecnicoId);

        $r = $this->getJson('/talento/api/mapa/ordenes')->assertOk()->json();
        $porId = collect($r['ordenes'])->keyBy('id');

        $this->assertSame([19.7123, -99.0456], [$porId[$conCliente]['lat'], $porId[$conCliente]['lng']]);
        $this->assertSame('InProgress', $porId[$conGeo]['estado']);
        $this->assertSame('Alta', $porId[$conGeo]['prioridad']);
        $this->assertFalse($porId->has($sinUbicacion));
        $this->assertFalse($porId->has($terminadaVieja));
        $this->assertFalse($porId->has($ajena));
        $this->assertSame(1, $r['sin_ubicacion']);
    }

    public function test_carpeta_con_pines_y_foto_se_envia_al_encargado(): void
    {
        $this->como($this->tecnicoId);
        $carpeta = $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal norte'])->assertCreated()->json('carpeta');
        $this->assertSame('borrador', $carpeta['estado']);

        $this->pin($carpeta['id'], ['foto' => UploadedFile::fake()->image('caja.jpg', 2400, 1800)])->assertCreated();
        $r = $this->pin($carpeta['id'], ['descripcion' => 'Fibra colgada'])->assertCreated()->json('carpeta');

        $this->assertCount(2, $r['pines']);
        $this->assertSame(1, $r['pines'][0]['fotos']);
        $h = DB::table('talento_hallazgos')->find($r['pines'][0]['id']);
        $this->assertSame(['alta', 'gps', 6], [$h->severidad, $h->fuente_ubicacion, (int) $h->precision_m]);
        $foto = DB::table('talento_hallazgo_fotos')->where('hallazgo_id', $h->id)->first();
        $this->assertSame(1600, (int) $foto->ancho);

        $this->postJson("/talento/api/carpetas/{$carpeta['id']}/enviar")->assertOk()->assertJsonPath('carpeta.estado', 'enviado');
        $this->pin($carpeta['id'])->assertStatus(422);
    }

    public function test_pin_sin_descripcion_o_de_carpeta_ajena_no_entra(): void
    {
        $this->como($this->tecnicoId);
        $carpeta = $this->postJson('/talento/api/carpetas')->assertCreated()->json('carpeta');
        $this->pin($carpeta['id'], ['descripcion' => ''])->assertStatus(422)->assertJsonValidationErrors('descripcion');
        $this->postJson("/talento/api/carpetas/{$carpeta['id']}/enviar")->assertStatus(422)->assertJsonPath('message', 'La carpeta no tiene pines ni ruta grabada.');

        $this->como($this->usuario());
        $this->pin($carpeta['id'])->assertNotFound();
        $this->assertSame([], $this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'));
    }

    public function test_quitar_pin_de_un_borrador(): void
    {
        $this->como($this->tecnicoId);
        $carpeta = $this->postJson('/talento/api/carpetas')->json('carpeta');
        $pin = $this->pin($carpeta['id'])->json('carpeta.pines.0.id');

        $this->deleteJson("/talento/api/carpetas/{$carpeta['id']}/pines/{$pin}")->assertOk()->assertJsonCount(0, 'carpeta.pines');
        $this->assertSoftDeleted('talento_hallazgos', ['id' => $pin]);
    }

    /** 25-nov-2026, pedido del jefe de planta externa: «¿Qué encontraste?» son cuatro carpetas con sus actividades. */
    public function test_las_actividades_del_pin_salen_en_sus_cuatro_carpetas(): void
    {
        $this->sembrarCatalogoDeCarpetas();
        $this->como($this->tecnicoId);
        $categorias = collect($this->getJson('/talento/api/carpetas/categorias')->assertOk()->json('categorias'));

        $this->assertSame([
            'Implementación de red' => 8,
            'Implementación de cierres de empalme / NAP' => 6,
            'Mantenimiento preventivo y correctivo' => 9,
            'Obra civil' => 7,
        ], $categorias->whereNotNull('grupo')->groupBy('grupo')->map->count()->all());
        $this->assertContains('Corte de FO', $categorias->pluck('nombre'));
        $this->assertNotContains('Poste dañado o inclinado', $categorias->pluck('nombre'), 'Las nueve de antes ya no se ofrecen');
        $this->assertDatabaseHas('talento_hallazgo_categorias', ['nombre' => 'Poste dañado o inclinado', 'activo' => false]);
    }

    /** 25-nov-2026: el pin se pintaba verde en cuanto tenía orden; ahora sigue a la orden hasta que se hace y se valida. */
    public function test_el_pin_lleva_el_estado_de_su_orden(): void
    {
        $this->como($this->tecnicoId);
        $carpeta = $this->postJson('/talento/api/carpetas')->json('carpeta');
        $pinId = $this->pin($carpeta['id'])->json('carpeta.pines.0.id');
        $pinDe = fn () => collect($this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'))
            ->firstWhere('id', $carpeta['id'])['pines'][0];

        $this->assertNull($pinDe()['orden']);

        $orden = $this->orden('ToDo', ['priority' => 'Media']);
        DB::table('talento_hallazgo_ordenes')->insert(['hallazgo_id' => $pinId, 'tarea_id' => $orden, 'created_at' => now(), 'updated_at' => now()]);
        // 27-nov-2026: además trae a quién se asignó y quién la cerró (CarpetasArchivarYVariosAppTest).
        $this->assertSame(['estado' => 'ToDo', 'prioridad' => 'Media', 'validada' => false],
            array_intersect_key($pinDe()['orden'], array_flip(['estado', 'prioridad', 'validada'])));

        DB::table('tasks')->where('id', $orden)->update(['status' => 'InProgress']);
        $this->assertSame('InProgress', $pinDe()['orden']['estado']);

        DB::table('tasks')->where('id', $orden)->update(['status' => 'Done', 'finish_at' => now()]);
        $this->assertSame(['Done', false], [$pinDe()['orden']['estado'], $pinDe()['orden']['validada']]);

        DB::table('tasks')->where('id', $orden)->update(['validated_at' => now()]);
        $this->assertTrue($pinDe()['orden']['validada']);
    }

    public function test_el_mapa_es_solo_de_planta_externa_y_de_quien_revisa_las_carpetas(): void
    {
        $this->como($this->tecnicoId);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_mapa', true);

        $this->como($this->usuario('Planta interna'));
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_mapa', false);
        $this->getJson('/talento/api/mapa/red')->assertForbidden();
        $this->getJson('/talento/api/carpetas')->assertForbidden();
        $this->postJson('/talento/api/carpetas')->assertForbidden();

        $supervisor = $this->usuario('Supervisión');
        User::find($supervisor)->givePermissionTo('talento.recorridos.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->como($supervisor);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_mapa', true);
        $this->getJson('/talento/api/mapa/ordenes')->assertOk();
    }

    /**
     * 12-dic-2026 (plática de la dirección: la cobertura «es para vendedores y para técnicos»): el vendedor tiene la
     * pestaña «Cobertura» (la red solo para ver: el halo, sin líneas, sin cajas, aunque tenga órdenes) y no el mapa de
     * trabajo de planta externa (carpetas, pines, órdenes).
     */
    public function test_el_vendedor_ve_solo_la_cobertura_y_no_el_mapa_de_planta_externa(): void
    {
        config(['talento.mapa_campo.frenos' => true]);
        $this->capa('service_box', 'CAJA-VENTAS', 19.7301, -99.0901);
        Permission::firstOrCreate(['name' => 'crm_add_crm', 'guard_name' => 'web']);
        $vendedor = $this->usuario('Ventas');
        User::find($vendedor)->removeRole('TECNICO_PLANTA');
        User::find($vendedor)->assignRole(Role::findOrCreate('Vendedor', 'web'));
        User::find($vendedor)->givePermissionTo('crm_add_crm');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->orden('ToDo', ['geo_data' => '19.7305,-99.0905'], $vendedor);
        $this->como($vendedor);

        $this->getJson('/talento/api/me')->assertOk()
            ->assertJsonPath('ve_mapa', false)->assertJsonPath('app.mapa', false)->assertJsonPath('app.cobertura', true)
            ->assertJsonPath('es_planta_externa', false);
        $red = $this->getJson('/talento/api/mapa/red')->assertOk()->json();
        $this->assertSame('cobertura', $red['alcance']);
        $this->assertSame([], $red['rutas']);
        $this->assertSame([], $red['puntos'], 'El vendedor no ve cajas, aunque tenga una orden junto a una.');
        $this->assertSame([], $red['zonas']);
        $this->assertContains([19.7301, -99.0901], $red['cobertura']);
        $this->assertStringNotContainsString('CAJA-VENTAS', json_encode($red));
        $this->getJson('/talento/api/carpetas')->assertForbidden();
        $this->getJson('/talento/api/mapa/ordenes')->assertForbidden();

        // Planta externa sigue con las dos: su mapa de trabajo y la cobertura.
        $this->como($this->tecnicoId);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.mapa', true)->assertJsonPath('app.cobertura', true)
            ->assertJsonPath('es_planta_externa', true);

        // Quien no es de planta externa ni vendedor no tiene ninguna.
        $this->como($this->usuario('Planta interna'));
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('app.cobertura', false);
        $this->getJson('/talento/api/mapa/red')->assertForbidden();
    }

    /** 30-nov-2026 (Irving): el encargado de planta interna también tiene el mapa, para ver dónde va su gente. */
    public function test_el_encargado_con_gente_a_cargo_tiene_el_mapa_aunque_no_sea_de_planta_externa(): void
    {
        $encargado = $this->usuario('Planta interna');
        $tecnico = $this->usuario('Planta interna');
        $colEncargado = DB::table('talento_colaboradores')->where('user_id', $encargado)->value('id');
        DB::table('talento_colaboradores')->where('user_id', $tecnico)->update(['supervisor_id' => $colEncargado]);

        $this->como($encargado);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_mapa', true)->assertJsonPath('ve_gente', true)
            ->assertJsonPath('app.mapa', true);
        $this->getJson('/talento/api/mapa/red')->assertOk();
        $this->getJson('/talento/api/equipo/ubicaciones')->assertOk();

        // Su técnico, sin gente a cargo, sigue sin mapa.
        $this->como($tecnico);
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_mapa', false)->assertJsonPath('ve_gente', false);
    }
}
