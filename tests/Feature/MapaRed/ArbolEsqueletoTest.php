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
 * Item #2225 — esqueleto del árbol del mapa (sin coordenadas ni datos) y detalle a pedido. Datos sintéticos.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class ArbolEsqueletoTest extends TestCase
{
    use DatabaseTransactions;

    private const ARBOL = '/mapa-red/api/projects';
    private const ESQUELETO = '/mapa-red/api/projects/esqueleto';
    private const DETALLE = '/mapa-red/api/projects/detalle';

    private int $raiz = 0;
    private int $hija = 0;
    private array $capas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->sembrar();
    }

    private function sembrar(): void
    {
        $now = now()->toDateTimeString();
        $this->raiz = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-A', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->hija = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-B', 'parent_id' => $this->raiz, 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        // En la raíz, en la hija (con y sin coordenadas) y en la copia «project» de la hija.
        $semilla = [
            [$this->raiz, 'network', ['lat' => 19.4, 'lng' => -99.1]],
            [$this->hija, 'network', ['lat' => 19.5, 'lng' => -99.2]],
            [$this->hija, 'network', null],
            [$this->hija, 'project', ['lat' => 19.6, 'lng' => -99.3]],
        ];
        foreach ($semilla as $i => [$proyecto, $clasificacion, $coords]) {
            $this->capas[$i] = DB::table('mapared_layers')->insertGetId([
                'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'level' => $i + 1,
                'project_id' => $proyecto, 'classification' => $clasificacion, 'coords' => json_encode($coords),
                'data' => json_encode(['name' => "SINT-CAPA-$i"]), 'text' => 'SINT', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        DB::table('client_main_information')->insert([
            'client_id' => 9000001, 'name' => 'SINT', 'father_last_name' => 'PRUEBA', 'mother_last_name' => 'DEMO',
            'estado' => 'Activo', 'geodata' => '19.41,-99.11', 'created_at' => $now, 'updated_at' => $now,
        ]);
        MapaRedProyectRepository::invalidateNodesCache();
    }

    private function entrar(array $permisos = ['mapa_red_view']): void
    {
        $usuario = User::forceCreate([
            'name' => 'Prueba árbol ligero', 'login_user' => 'prueba_arbol_ligero_' . count($permisos),
            'email' => 'prueba_arbol_ligero_' . count($permisos) . '@sistema.local', 'estado' => 'activo',
        ]);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        $usuario->givePermissionTo($permisos);
        $this->actingAs($usuario);
    }

    private function porClave(array $nodos): array
    {
        return array_column($nodos, null, 'key');
    }

    public function test_el_esqueleto_trae_los_mismos_nodos_sin_coordenadas_ni_datos(): void
    {
        $this->entrar();
        $completo = $this->getJson(self::ARBOL)->assertOk()->json();
        $esqueleto = $this->getJson(self::ESQUELETO)->assertOk()->json();

        $this->assertSame(array_column($completo, 'key'), array_column($esqueleto, 'key'), 'mismas claves y mismo orden');
        $ligeros = $this->porClave($esqueleto);
        foreach ($completo as $n) {
            $l = $ligeros[$n['key']];
            foreach (['coords', 'data', 'properties', 'weight', 'distance'] as $pesado) {
                $this->assertArrayNotHasKey($pesado, $l, "{$n['key']} no debe traer $pesado");
            }
            $this->assertSame(($n['coords'] ?? null) !== null, $l['has_coords'], "has_coords de {$n['key']}");
            // Todo lo demás (filtro, casillas, ?nodo=, rutas) es igual que en el árbol completo.
            foreach (array_diff_key($n, array_flip(['coords', 'data', 'properties', 'weight', 'distance'])) as $campo => $valor) {
                $this->assertSame($valor, $l[$campo] ?? null, "$campo de {$n['key']}");
            }
        }
        $this->assertSame(1, $ligeros["layer-{$this->capas[0]}"]['level']);
        $this->assertFalse($ligeros["layer-{$this->capas[2]}"]['has_coords']);
        $this->assertStringNotContainsString('19.4', json_encode($esqueleto), 'ninguna coordenada en el esqueleto');
    }

    public function test_el_detalle_por_claves_es_identico_al_arbol_completo(): void
    {
        $this->entrar();
        $completo = $this->porClave($this->getJson(self::ARBOL)->json());
        $cliente = collect(array_keys($completo))->first(fn ($k) => preg_match('/^client-\d+$/', $k));
        $keys = ["layer-{$this->capas[1]}", "layer-{$this->capas[0]}", $cliente, "project-{$this->raiz}", "network-{$this->hija}"];

        $nodos = $this->getJson(self::DETALLE . '?keys=' . implode(',', [...$keys, 'layer-999999999', 'basura', 'root-node']))
            ->assertOk()->json('nodes');

        $this->assertSame($keys, array_column($nodos, 'key'), 'solo lo pedido que existe, en el orden pedido');
        foreach ($nodos as $n) {
            $this->assertEquals($completo[$n['key']], $n, "mismo contenido en {$n['key']}");
        }
        $this->assertEquals(['lat' => 19.5, 'lng' => -99.2], $nodos[0]['coords']);
        $this->assertSame('SINT-CAPA-1', $nodos[0]['data']['name']);
    }

    public function test_el_detalle_por_rama_va_paginado(): void
    {
        $this->entrar();
        config(['mapared.arbol.detalle_max' => 2]);
        $url = self::DETALLE . "?rama=network-{$this->raiz}";

        $uno = $this->getJson($url)->assertOk()->json();
        $dos = $this->getJson("$url&page=2")->assertOk()->json();
        $this->assertSame([3, 2, 2], [$uno['total'], $uno['per_page'], $uno['last_page']]);
        $this->assertCount(2, $uno['nodes']);
        $this->assertCount(1, $dos['nodes']);
        $claves = array_column([...$uno['nodes'], ...$dos['nodes']], 'key');
        sort($claves);
        $esperadas = array_map(fn ($i) => "layer-{$this->capas[$i]}", [0, 1, 2]);
        sort($esperadas);
        $this->assertSame($esperadas, $claves, 'toda la rama network, sin la copia project');

        $this->getJson("$url&page=3")->assertOk()->assertJson(['nodes' => []]);
        $this->getJson(self::DETALLE . '?rama=basura')->assertOk()->assertJson(['nodes' => [], 'total' => 0]);
    }

    public function test_el_detalle_esta_acotado(): void
    {
        $this->entrar();
        config(['mapared.arbol.detalle_max' => 2]);
        $this->getJson(self::DETALLE)->assertStatus(422);
        $this->getJson(self::DETALLE . '?keys=layer-1,layer-2,layer-3')->assertStatus(422);
        $this->getJson(self::DETALLE . '?keys=layer-1&rama=root-node')->assertStatus(422);
        $this->getJson(self::DETALLE . '?rama=root-node&page=0')->assertStatus(422);
    }

    public function test_numero_de_consultas_acotado(): void
    {
        $this->entrar();
        // Primera petición: carga sesión y permisos, que no se cuentan.
        $this->getJson(self::ESQUELETO)->assertOk();
        $contar = function (string $url): int {
            MapaRedProyectRepository::invalidateNodesCache();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();
            return $n;
        };
        $todas = implode(',', array_map(fn ($id) => "layer-$id", $this->capas)) . ",project-{$this->raiz},client-1";
        $this->assertLessThanOrEqual(3, $contar(self::ESQUELETO), 'esqueleto');
        $this->assertLessThanOrEqual(3, $contar(self::DETALLE . "?keys=$todas"), 'detalle por claves');
        $this->assertLessThanOrEqual(6, $contar(self::DETALLE . '?rama=root-node'), 'detalle por rama');
    }

    public function test_permisos_iguales_al_arbol_completo(): void
    {
        $urls = [self::ARBOL, self::ESQUELETO, self::DETALLE . '?rama=root-node'];
        foreach ($urls as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        $this->entrar([]);
        foreach ($urls as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->entrar(['mapa_red_view']);
        foreach ($urls as $url) {
            $this->getJson($url)->assertOk();
        }
    }

    public function test_el_interruptor_viene_encendido(): void
    {
        $this->assertTrue(config('mapared.arbol.esqueleto'));
    }
}
