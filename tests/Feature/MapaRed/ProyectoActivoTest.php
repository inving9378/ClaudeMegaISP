<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\ProyectoActivoService;
use App\Modules\Addons\MapaRed\Services\ZonaResolverService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2534 — proyecto activo del usuario y destino de lo que se dibuja en el mapa de red.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ProyectoActivoTest extends TestCase
{
    use DatabaseTransactions;

    private const NO_EXISTE = 999999999;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->usuario = $this->usuarioNuevo('a');
        $this->actingAs($this->usuario);
    }

    private function usuarioNuevo(string $sufijo): User
    {
        $u = User::forceCreate([
            'name' => 'Prueba proyecto activo', 'login_user' => "prueba_proyecto_activo_{$sufijo}",
            'email' => "prueba_proyecto_activo_{$sufijo}@sistema.local", 'estado' => 'activo',
        ]);
        $u->assignRole(Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']));

        return $u;
    }

    private function carpeta(string $nombre): int
    {
        return DB::table('mapared_proyects')->insertGetId([
            'name' => $nombre, 'classification' => 'project', 'level' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function poste(array $extra = []): array
    {
        return array_merge([
            'type' => 'marker', 'dialog' => 'pole', 'route' => 'poles', 'icon' => 'mdi-map-marker',
            'label' => 'name', 'text' => 'PRUEBA-POSTE', 'level' => 1,
            'coords' => ['lat' => 19.1, 'lng' => -99.1], 'data' => ['name' => 'PRUEBA-POSTE'],
        ], $extra);
    }

    public function test_sin_proyecto_activo_ni_carpeta_pide_elegir_proyecto(): void
    {
        $antes = DB::table('mapared_layers')->count();

        $this->getJson('/mapa-red/api/proyecto-activo')->assertOk()->assertJsonPath('proyecto', null);
        $this->postJson('/mapa-red/api/layers', $this->poste())
            ->assertStatus(422)
            ->assertJsonPath('message', ProyectoActivoService::MENSAJE_SIN_PROYECTO);

        $this->assertSame($antes, DB::table('mapared_layers')->count());
    }

    public function test_con_proyecto_activo_el_alta_sin_carpeta_nace_en_el(): void
    {
        $activo = $this->carpeta('PRUEBA-ACTIVO');
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $activo])
            ->assertOk()->assertJsonPath('proyecto.id', $activo)->assertJsonPath('proyecto.name', 'PRUEBA-ACTIVO');

        $id = $this->postJson('/mapa-red/api/layers', $this->poste())->assertOk()->json('id');

        $fila = DB::table('mapared_layers')->where('id', $id)->first();
        $this->assertSame($activo, (int) $fila->project_id);
        $this->assertSame('project', $fila->classification);
    }

    public function test_la_carpeta_elegida_gana_al_proyecto_activo(): void
    {
        $activo = $this->carpeta('PRUEBA-ACTIVO');
        $otra = $this->carpeta('PRUEBA-OTRA');
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $activo])->assertOk();

        $id = $this->postJson('/mapa-red/api/layers', $this->poste(['project_id' => $otra]))->assertOk()->json('id');

        $this->assertSame($otra, (int) DB::table('mapared_layers')->where('id', $id)->value('project_id'));
    }

    public function test_proyecto_activo_borrado_se_trata_como_vacio(): void
    {
        $activo = $this->carpeta('PRUEBA-BORRADA');
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $activo])->assertOk();
        DB::table('mapared_proyects')->where('id', $activo)->delete();

        $this->getJson('/mapa-red/api/proyecto-activo')->assertOk()->assertJsonPath('proyecto', null);
        $this->postJson('/mapa-red/api/layers', $this->poste())
            ->assertStatus(422)
            ->assertJsonPath('message', ProyectoActivoService::MENSAJE_SIN_PROYECTO);
    }

    public function test_project_id_invalido_se_rechaza(): void
    {
        $activo = $this->carpeta('PRUEBA-ACTIVO');
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $activo])->assertOk();
        $antes = DB::table('mapared_layers')->count();

        foreach ([self::NO_EXISTE, 'project-' . self::NO_EXISTE, 'cualquier-cosa', -5] as $malo) {
            $this->postJson('/mapa-red/api/layers', $this->poste(['project_id' => $malo]))
                ->assertStatus(422)
                ->assertJsonPath('message', ProyectoActivoService::MENSAJE_INVALIDO);
        }
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => self::NO_EXISTE])->assertStatus(422);

        $this->assertSame($antes, DB::table('mapared_layers')->count());
        $this->getJson('/mapa-red/api/proyecto-activo')->assertJsonPath('proyecto.id', $activo);
    }

    public function test_la_carpeta_del_arbol_de_red_se_resuelve_al_proyecto(): void
    {
        $carpeta = $this->carpeta('PRUEBA-AMBOS-ARBOLES');

        foreach (["network-{$carpeta}", "project-{$carpeta}", (string) $carpeta] as $clave) {
            $id = $this->postJson('/mapa-red/api/layers', $this->poste(['project_id' => $clave]))->assertOk()->json('id');
            $fila = DB::table('mapared_layers')->where('id', $id)->first();
            $this->assertSame($carpeta, (int) $fila->project_id, $clave);
            $this->assertSame('project', $fila->classification, $clave);
        }
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => "network-{$carpeta}"])
            ->assertOk()->assertJsonPath('proyecto.id', $carpeta);
    }

    public function test_cada_usuario_tiene_el_suyo_y_se_puede_limpiar(): void
    {
        $mia = $this->carpeta('PRUEBA-MIA');
        $suya = $this->carpeta('PRUEBA-SUYA');
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $mia])->assertOk();

        $otro = $this->usuarioNuevo('b');
        $this->actingAs($otro)->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $suya, 'user_id' => $this->usuario->id])
            ->assertOk()->assertJsonPath('proyecto.id', $suya);

        $this->actingAs($this->usuario)->getJson('/mapa-red/api/proyecto-activo')->assertJsonPath('proyecto.id', $mia);
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => null])->assertOk()->assertJsonPath('proyecto', null);
        $this->actingAs($otro)->getJson('/mapa-red/api/proyecto-activo')->assertJsonPath('proyecto.id', $suya);
    }

    public function test_alta_rapida_sigue_tomando_la_carpeta_del_cable_cercano(): void
    {
        $activo = $this->carpeta('PRUEBA-ACTIVO');
        $deLaZona = $this->carpeta('PRUEBA-ZONA');
        $this->putJson('/mapa-red/api/proyecto-activo', ['proyecto_id' => $activo])->assertOk();
        $this->mock(ZonaResolverService::class, function ($m) use ($deLaZona) {
            $m->shouldReceive('resolverPorPunto')->andReturn(['zona' => 'PZ', 'proyecto_id' => $deLaZona]);
        });

        $respuesta = $this->postJson('/mapa-red/api/elementos/ducto-tunel', [
            'puntos' => [['lat' => 19.1, 'lng' => -99.1], ['lat' => 19.2, 'lng' => -99.2]],
            'subtipo' => 'ducto',
        ])->assertCreated();

        $this->assertSame($deLaZona, (int) $respuesta->json('layer.project_id'));
    }
}
