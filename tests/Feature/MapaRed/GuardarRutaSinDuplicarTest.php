<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #3211 — reintentar el guardado de una ruta no la crea dos veces y una falla a medias no deja nada.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class GuardarRutaSinDuplicarTest extends TestCase
{
    use DatabaseTransactions;

    private const LINEA = [['lat' => 19.1, 'lng' => -99.1], ['lat' => 19.2, 'lng' => -99.2]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        $u = User::forceCreate([
            'name' => 'Prueba guardar ruta', 'login_user' => 'prueba_guardar_ruta',
            'email' => 'prueba_guardar_ruta@sistema.local', 'estado' => 'activo',
        ]);
        $u->assignRole(Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']));
        $this->actingAs($u);
    }

    private function ruta(array $extra = []): array
    {
        $carpeta = DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-CARPETA', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return array_merge([
            'type' => 'polyline', 'dialog' => 'route', 'coords' => self::LINEA, 'text' => 'Ruta', 'route' => 'routes',
            'label' => 'name', 'icon' => 'mdi-chart-timeline-variant', 'color' => '#1E88E5', 'weight' => 3,
            'project_id' => $carpeta, 'data' => ['name' => 'PRUEBA-RUTA', 'fibers_amount' => 12],
        ], $extra);
    }

    private function rutasCreadas(): int
    {
        return DB::table('mapared_layers')->where('data->name', 'PRUEBA-RUTA')->count();
    }

    public function test_reintentar_con_la_misma_clave_devuelve_la_misma_ruta(): void
    {
        $datos = $this->ruta(['clave_alta' => 'prueba-clave-0001']);

        $primero = $this->postJson('/mapa-red/api/layers', $datos)->assertOk()->json('id');
        $segundo = $this->postJson('/mapa-red/api/layers', $datos)->assertOk()->json('id');

        $this->assertSame($primero, $segundo);
        $this->assertSame(1, $this->rutasCreadas());
        $this->assertSame(12, DB::table('mapared_fibers')->where('fiber_id', $primero)->count());
    }

    public function test_capturas_distintas_crean_rutas_distintas(): void
    {
        $datos = $this->ruta(['clave_alta' => 'prueba-clave-0002']);

        $this->postJson('/mapa-red/api/layers', $datos)->assertOk();
        $this->postJson('/mapa-red/api/layers', array_merge($datos, ['clave_alta' => 'prueba-clave-0003']))->assertOk();

        $this->assertSame(2, $this->rutasCreadas());
    }

    public function test_una_falla_a_medias_no_deja_nada_y_el_reintento_crea_una_sola(): void
    {
        $datos = $this->ruta(['clave_alta' => 'prueba-clave-0004']);
        // Ruta real sin el dato `input`: truena después de haber insertado el elemento.
        $otra = $this->postJson('/mapa-red/api/layers', $this->ruta(['data' => ['name' => 'PRUEBA-OTRA', 'fibers_amount' => 12]]))->json('id');
        $rota = array_merge($datos, ['selected_routes' => [['route' => $otra, 'coords' => self::LINEA]]]);

        $this->postJson('/mapa-red/api/layers', $rota)->assertStatus(500);
        $this->assertSame(0, $this->rutasCreadas());

        $this->postJson('/mapa-red/api/layers', $datos)->assertOk();
        $this->assertSame(1, $this->rutasCreadas());
    }
}
