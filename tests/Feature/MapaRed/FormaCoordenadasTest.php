<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Support\FormaCoordenadas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2239 — la forma de `coords` según el tipo se revisa al guardar, y un guardado rechazado no deja nada a medias.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class FormaCoordenadasTest extends TestCase
{
    use DatabaseTransactions;

    private const PUNTO = ['lat' => 19.1, 'lng' => -99.1];
    private const LINEA = [['lat' => 19.1, 'lng' => -99.1], ['lat' => 19.2, 'lng' => -99.2]];
    private const NUEVA = [['lat' => 20.1, 'lng' => -98.1], ['lat' => 20.2, 'lng' => -98.2]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate([
            'name' => 'Prueba forma coords', 'login_user' => 'prueba_forma_coords',
            'email' => 'prueba_forma_coords@sistema.local', 'estado' => 'activo',
        ]);
        $u->assignRole(Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']));
        $this->actingAs($u);
    }

    private function capa(string $type, string $dialog, array $coords): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => $type, 'dialog' => $dialog, 'classification' => 'project', 'text' => 'PRUEBA',
            'route' => 'routes', 'label' => 'name', 'icon' => 'mdi-map-marker', 'level' => 1,
            'coords' => json_encode($coords), 'data' => json_encode(['name' => 'PRUEBA-FORMA']),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function coords(int $id): mixed
    {
        return json_decode(DB::table('mapared_layers')->where('id', $id)->value('coords'), true);
    }

    private function poste(array $extra = []): array
    {
        return array_merge([
            'type' => 'marker', 'dialog' => 'pole', 'coords' => self::PUNTO, 'text' => 'PRUEBA', 'route' => 'poles',
            'label' => 'name', 'icon' => 'mdi-map-marker', 'level' => 1, 'data' => ['name' => 'PRUEBA-POSTE'],
        ], $extra);
    }

    public function test_la_regla_acepta_las_formas_guardadas_y_rechaza_las_demas(): void
    {
        $validas = [
            ['marker', 'pole', self::PUNTO],
            ['marker', 'client', ['lat' => '19.1', 'lng' => '-99.1']],
            ['polyline', 'route', self::LINEA],
            ['polygon', 'region', self::LINEA],
            ['polygon', 'region', [self::LINEA]],
            ['circle', 'region', []],
        ];
        foreach ($validas as [$type, $dialog, $coords]) {
            $this->assertNull(FormaCoordenadas::error($type, $dialog, $coords), json_encode([$type, $coords]));
        }
        $invalidas = [
            ['marker', 'pole', []], ['marker', 'pole', null], ['marker', 'pole', self::LINEA],
            ['marker', 'pole', ['lat' => 91, 'lng' => 0]], ['marker', 'pole', ['lat' => 0, 'lng' => 181]],
            ['marker', 'pole', ['lat' => 'x', 'lng' => 0]], ['marker', 'route', self::PUNTO],
            ['polyline', 'route', [self::PUNTO]], ['polyline', 'route', self::PUNTO], ['polyline', 'route', [self::PUNTO, []]],
            ['polygon', 'region', []], ['polygon', 'region', [[]]], ['polygon', 'region', self::PUNTO],
        ];
        foreach ($invalidas as [$type, $dialog, $coords]) {
            $this->assertNotNull(FormaCoordenadas::error($type, $dialog, $coords), json_encode([$type, $dialog, $coords]));
        }
    }

    public function test_alta_rechaza_la_forma_invalida_sin_crear_nada(): void
    {
        $ruta = $this->capa('polyline', 'route', self::LINEA);
        $antes = DB::table('mapared_layers')->count();

        $this->postJson('/mapa-red/api/layers', $this->poste(['coords' => []]))
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ubicación del punto'));
        $this->postJson('/mapa-red/api/layers', $this->poste(['dialog' => 'route']))->assertStatus(422);
        // El elemento es válido pero la ruta elegida no: no se crea ni se toca la ruta.
        $this->postJson('/mapa-red/api/layers', $this->poste(['selected_routes' => [[
            'route' => $ruta, 'coords' => [self::PUNTO], 'input' => 1,
            'calculate_distance' => 0, 'real_distance' => 0, 'total_distance' => 0,
        ]]]))->assertStatus(422);

        $this->assertSame($antes, DB::table('mapared_layers')->count());
        $this->assertEquals(self::LINEA, $this->coords($ruta));
        // #2534: el alta válida necesita carpeta destino (ya no cuelga de la raíz).
        $carpeta = DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-FORMA-CARPETA', 'classification' => 'project', 'level' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/mapa-red/api/layers', $this->poste(['project_id' => $carpeta]))->assertOk();
    }

    public function test_editar_y_mover_revisan_la_forma_antes_de_escribir(): void
    {
        $poste = $this->capa('marker', 'pole', self::PUNTO);
        $ruta = $this->capa('polyline', 'route', self::LINEA);

        $this->putJson("/mapa-red/api/layers/{$poste}", ['coords' => []])->assertStatus(422);
        $this->putJson("/mapa-red/api/layers/{$poste}", ['data' => ['name' => 'SIN-COORDS']])->assertOk();
        $this->postJson("/mapa-red/api/layers/coords/{$poste}", [
            'coords' => ['lat' => 19.5, 'lng' => -99.5], 'distance' => 0,
            'updatesRoutes' => [['id' => $ruta, 'coords' => [self::PUNTO], 'distance' => 1]],
        ])->assertStatus(422);
        $this->assertEquals(self::PUNTO, $this->coords($poste));
        $this->assertEquals(self::LINEA, $this->coords($ruta));

        $this->postJson("/mapa-red/api/layers/coords/{$poste}", [
            'coords' => ['lat' => 19.5, 'lng' => -99.5], 'distance' => 0,
            'updatesRoutes' => [['id' => $ruta, 'coords' => self::NUEVA, 'distance' => 1]],
        ])->assertOk();
        $this->assertEquals(['lat' => 19.5, 'lng' => -99.5], $this->coords($poste));
        $this->assertEquals(self::NUEVA, $this->coords($ruta));
    }

    public function test_agregar_entrada_cambia_el_trazo_del_cable_y_no_la_ubicacion_de_la_caja(): void
    {
        $caja = $this->capa('marker', 'pole', self::PUNTO);
        $ruta = $this->capa('polyline', 'route', self::LINEA);
        $base = ['route' => $ruta, 'inputs' => 3, 'update_layer' => true, 'total_distance' => 5,
            'calculate_distance' => 0, 'real_distance' => 0];

        $this->postJson("/mapa-red/api/layers/create-input/{$caja}", $base + ['coords' => [self::PUNTO]])->assertStatus(422);
        $this->assertSame(0, DB::table('mapared_layers_routes')->where('layer_id', $caja)->count());

        $this->postJson("/mapa-red/api/layers/create-input/{$caja}", $base + ['coords' => self::NUEVA])->assertOk();
        $this->assertEquals(self::PUNTO, $this->coords($caja));
        $this->assertEquals(self::NUEVA, $this->coords($ruta));
    }
}
