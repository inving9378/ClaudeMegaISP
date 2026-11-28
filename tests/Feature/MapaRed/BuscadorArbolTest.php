<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\BuscadorArbolService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2057 — buscador único del árbol (absorbe las pruebas de #1446 y #1563). Datos sintéticos en
 * transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class BuscadorArbolTest extends TestCase
{
    use DatabaseTransactions;

    private int $distrito = 0;
    private int $sector = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->distrito = $this->carpeta('ZZQ Distrito', null);
        $this->sector = $this->carpeta('Sector hondo', $this->distrito);
    }

    private function carpeta(string $nombre, ?int $padre, string $clase = 'network'): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_proyects')->insertGetId([
            'name' => $nombre, 'parent_id' => $padre, 'classification' => $clase, 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function capa(string $nombre, string $dialog, bool $conCoords = true): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'project_id' => $this->sector,
            'classification' => 'network', 'coords' => $conCoords ? json_encode(['lat' => 19.4, 'lng' => -99.1]) : '[]',
            'data' => json_encode(['name' => $nombre]), 'text' => $nombre, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function equipo(string $tipo, string $nombre, int $capa): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_devices')->insertGetId(['type' => $tipo, 'name' => $nombre, 'layer_id' => $capa, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function cliente(int $numero, string $nombre, ?string $geo = '19.5,-99.2'): int
    {
        $now = now()->toDateTimeString();

        return DB::table('client_main_information')->insertGetId([
            'client_id' => $numero, 'name' => $nombre, 'father_last_name' => 'PRUEBA', 'mother_last_name' => 'DEMO',
            'estado' => 'Activo', 'geodata' => $geo, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate([
            'name' => 'Prueba buscador', 'login_user' => "prueba_buscador_{$n}",
            'email' => "prueba_buscador_{$n}@sistema.local", 'estado' => 'activo',
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function buscar(string $q, array $permisos = ['mapa_red_view', 'client_view_client'], array $extra = []): array
    {
        return $this->actingAs($this->usuario($permisos))
            ->getJson('/mapa-red/api/buscar?'.http_build_query(['q' => $q] + $extra))->assertOk()->json();
    }

    private function grupo(array $r, string $grupo): array
    {
        return array_values(array_filter($r['resultados'], fn ($x) => $x['grupo'] === $grupo));
    }

    public function test_orden_por_tipo_y_camino_en_niveles_no_cargados(): void
    {
        $site = $this->capa('ZZQ Site', 'site');
        $caja = $this->capa('ZZQ Caja', 'service_box');
        $this->capa('ZZQ Mufa', 'junction_box');
        $this->capa('ZZQ Troncal', 'route');
        $this->capa('ZZQ Poste', 'pole');
        $this->equipo('olt', 'ZZQ OLT', $site);
        $this->equipo('switch', 'ZZQ Switch', $site);
        $this->equipo('charole', 'ZZQ Charola', $caja);
        $this->equipo('client', 'ZZQ Puerto de cliente', $caja);
        $this->cliente(8100001, 'ZZQ');

        $r = $this->buscar('zzq');

        $this->assertSame(
            ['site', 'olt', 'caja', 'mufa', 'troncal', 'equipo', 'otros', 'cliente'],
            array_values(array_unique(array_column($r['resultados'], 'grupo')))
        );
        $nombres = array_column($r['resultados'], 'nombre');
        $this->assertNotContains('ZZQ Charola', $nombres);
        $this->assertNotContains('ZZQ Puerto de cliente', $nombres);

        $c = $this->grupo($r, 'caja')[0];
        $this->assertSame("layer-{$caja}", $c['clave']);
        $this->assertSame('Caja', $c['etiqueta']);
        $this->assertSame(['Red', 'ZZQ Distrito', 'Sector hondo'], $c['camino']);
        $this->assertSame(['root-node', 'network-root', "network-{$this->distrito}", "network-{$this->sector}"], $c['ramas']);
        $this->assertTrue($c['ubicado']);

        $olt = $this->grupo($r, 'olt')[0];
        $this->assertSame("layer-{$site}", $olt['clave'], 'un equipo se abre en su site');
        $this->assertSame(['Red', 'ZZQ Distrito', 'Sector hondo', 'ZZQ Site'], $olt['camino']);

        $carpeta = array_values(array_filter($this->grupo($r, 'otros'), fn ($x) => $x['tipo'] === 'folder'))[0];
        $this->assertSame("network-{$this->distrito}", $carpeta['clave']);
        $this->assertSame(['Red'], $carpeta['camino']);
    }

    public function test_las_ramas_existen_en_el_arbol_por_pedido(): void
    {
        $caja = $this->capa('ZZQ Caja', 'service_box');
        $r = $this->grupo($this->buscar('zzq caja'), 'caja')[0];
        $ultima = end($r['ramas']);
        $hijos = app(\App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository::class)->getChildren($ultima);
        $this->assertContains("layer-{$caja}", array_column($hijos, 'key'));
    }

    public function test_sin_mapa_no_entra_y_sin_permiso_de_clientes_no_salen(): void
    {
        $this->cliente(8100002, 'ZZQ');
        $this->capa('ZZQ Caja', 'service_box');

        $this->actingAs($this->usuario([]))->getJson('/mapa-red/api/buscar?q=zzq')->assertStatus(403);

        $sin = $this->buscar('zzq', ['mapa_red_view']);
        $this->assertSame([], $this->grupo($sin, 'cliente'));
        $this->assertCount(1, $this->grupo($sin, 'caja'));
        $this->assertSame([], $this->buscar('8100002', ['mapa_red_view'])['resultados']);
    }

    public function test_clientes_por_nombre_y_numero_con_limite_de_diez_y_paginas(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            $this->cliente(8200000 + $i, "ZZQCLI{$i}");
        }
        $sinPunto = $this->cliente(8300001, 'ZZQSOLO', null);

        $r = $this->buscar('zzqcli');
        $this->assertCount(BuscadorArbolService::POR_GRUPO, $this->grupo($r, 'cliente'));
        $this->assertContains('cliente', $r['mas']);
        $dos = $this->buscar('zzqcli', extra: ['grupo' => 'cliente', 'page' => 2]);
        $this->assertCount(3, $dos['resultados']);
        $this->assertNotContains('cliente', $dos['mas']);
        $this->assertSame([], array_intersect(array_column($r['resultados'], 'id'), array_column($dos['resultados'], 'id')));

        $porNumero = $this->grupo($this->buscar('08200007'), 'cliente');
        $this->assertSame([8200007], array_column($porNumero, 'numero'));
        $this->assertSame(['root-node', 'client-root', 'client-Activo'], $porNumero[0]['ramas']);
        $this->assertSame($porNumero[0]['clave'], $porNumero[0]['nodo']['key']);
        $this->assertSame(['Clientes', 'Activo'], $porNumero[0]['camino']);

        $this->assertCount(1, $this->grupo($this->buscar('zzqcli13 prueba'), 'cliente'), 'nombre y apellido');

        $solo = $this->grupo($this->buscar('zzqsolo'), 'cliente')[0];
        $this->assertSame($sinPunto, $solo['id']);
        $this->assertFalse($solo['ubicado']);
        $this->assertNull($solo['clave']);
    }

    public function test_nodo_sin_coordenadas_puertos_pon_y_prefijo_primero(): void
    {
        $this->capa('xx ZZQ dentro', 'service_box');
        $this->capa('ZZQ prefijo', 'service_box', false);
        $site = $this->capa('Site de prueba', 'site');
        $olt = $this->equipo('olt', 'ZZQ OLT', $site);
        $now = now()->toDateTimeString();
        $pon = DB::table('mapared_devices_ports')->insertGetId(['device_id' => $olt, 'name' => 'PON-1', 'type' => 'out', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_devices_ports')->insert(['device_id' => $olt, 'name' => 'UPLINK', 'type' => 'in', 'created_at' => $now, 'updated_at' => $now]);

        $r = $this->buscar('zzq');
        $cajas = $this->grupo($r, 'caja');
        $this->assertSame(['ZZQ prefijo', 'xx ZZQ dentro'], array_column($cajas, 'nombre'));
        $this->assertFalse($cajas[0]['ubicado']);
        $equipos = $this->grupo($r, 'equipo');
        $this->assertSame([$pon], array_column($equipos, 'id'));
        $this->assertSame('puerto_pon', $equipos[0]['tipo']);
    }

    public function test_sin_resultados_texto_corto_y_comodines(): void
    {
        $this->capa('ZZQ Caja', 'service_box');
        $this->assertSame([], $this->buscar('qqqqnoexiste')['resultados']);
        $this->assertSame([], $this->buscar('z')['resultados']);
        $this->assertSame([], $this->buscar('%%')['resultados'], '% se busca como texto');
        $this->assertNotEmpty($this->buscar('zz')['resultados'], 'dos letras bastan');
    }

    public function test_consultas_constantes(): void
    {
        $this->capa('ZZQ Caja', 'service_box');
        $contar = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(BuscadorArbolService::class)->buscar('zzq', true);

            return count(DB::getQueryLog());
        };
        $con1 = $contar();
        for ($i = 0; $i < 9; $i++) {
            $this->capa("ZZQ Caja {$i}", 'service_box');
            $this->cliente(8400000 + $i, "ZZQ{$i}");
        }
        $this->assertLessThanOrEqual($con1, $contar(), 'sin N+1');
        $this->assertLessThanOrEqual(13, $con1);
    }
}
