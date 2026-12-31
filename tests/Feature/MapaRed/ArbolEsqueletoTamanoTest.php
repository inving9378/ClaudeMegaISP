<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #4209 — con el interruptor del esqueleto encendido, /projects/esqueleto no trae geometrías pesadas
 * y su cuerpo es mucho menor que el de /projects. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ArbolEsqueletoTamanoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['mapared.arbol.esqueleto' => true]);

        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-T', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 0; $i < 30; $i++) {
            $ruta = array_map(fn ($j) => ['lat' => 19.4 + $j / 1000, 'lng' => -99.1 - $j / 1000], range(0, 24));
            DB::table('mapared_layers')->insert([
                'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'level' => 1,
                'project_id' => $proyecto, 'classification' => 'network', 'coords' => json_encode($ruta),
                'data' => json_encode(['name' => "SINT-TAM-$i", 'nota' => str_repeat('x', 200)]),
                'text' => 'SINT', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        MapaRedProyectRepository::invalidateNodesCache();

        $usuario = User::forceCreate([
            'name' => 'Prueba tamaño esqueleto', 'login_user' => 'prueba_esqueleto_tamano',
            'email' => 'prueba_esqueleto_tamano@sistema.local', 'estado' => 'activo',
        ]);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $usuario->givePermissionTo('mapa_red_view');
        $this->actingAs($usuario);
    }

    public function test_el_esqueleto_no_trae_geometrias_y_pesa_mucho_menos_que_el_arbol(): void
    {
        $this->assertTrue(config('mapared.arbol.esqueleto'));

        $completo = $this->get('/mapa-red/api/projects')->assertOk()->getContent();
        $esqueleto = $this->get('/mapa-red/api/projects/esqueleto')->assertOk()->getContent();

        foreach (json_decode($esqueleto, true) as $nodo) {
            foreach (['coords', 'data', 'properties'] as $pesado) {
                $this->assertArrayNotHasKey($pesado, $nodo);
            }
        }
        $this->assertStringNotContainsString('xxxxxxxxxx', $esqueleto, 'ningún dato pesado en el esqueleto');
        $this->assertStringNotContainsString('19.4', $esqueleto, 'ninguna coordenada en el esqueleto');
        $this->assertStringContainsString('19.4', $completo);
        $this->assertLessThan(strlen($completo) / 3, strlen($esqueleto), 'el esqueleto debe pesar menos de un tercio del árbol completo');
    }
}
