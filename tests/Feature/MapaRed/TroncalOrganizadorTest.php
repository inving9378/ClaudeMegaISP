<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Support\TroncalesOrganizador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2037 — troncales ya conectadas a un organizador del site. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class TroncalOrganizadorTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->site = $this->capa('PRUEBA-SITE', 'site');
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba troncal', 'login_user' => "prueba_troncal_{$n}", 'email' => "prueba_troncal_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function fila(string $tabla, array $datos): int
    {
        $now = now()->toDateTimeString();

        return DB::table($tabla)->insertGetId($datos + ['created_at' => $now, 'updated_at' => $now]);
    }

    private function capa(string $nombre, string $dialogo = ''): int
    {
        $proyecto = $this->fila('mapared_proyects', ['name' => 'PRUEBA', 'classification' => 'project', 'level' => 1]);

        return $this->fila('mapared_layers', [
            'type' => $dialogo ? 'marker' : 'polyline', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => $dialogo, 'data' => json_encode(['name' => $nombre]), 'text' => $nombre,
        ]);
    }

    /** Organizador con `n` puertos traseros sin `vista` (como los datos reales). @return array{0:int,1:array<int,int>} */
    private function organizador(string $nombre, int $n = 24, ?int $site = null): array
    {
        $e = $this->fila('mapared_devices', ['name' => $nombre, 'type' => 'organizer', 'layer_id' => $site ?? $this->site]);
        $puertos = [];
        for ($i = 1; $i <= $n; $i++) {
            $puertos[$i] = $this->fila('mapared_devices_ports', ['name' => "P$i", 'type' => 'out', 'device_id' => $e]);
        }

        return [$e, $puertos];
    }

    /** Troncal que entra al site: ruta del mapa viejo + cable del mismo nombre ligado a una entrada. */
    private function troncal(string $nombre, int $buffers = 2, int $porBuffer = 12, bool $conCable = true): array
    {
        $capa = $this->capa($nombre);
        $this->fila('mapared_layers_routes', ['route_id' => $capa, 'layer_id' => $this->site]);
        $cable = $conCable ? $this->fila('mapared_cables', ['nombre' => $nombre, 'numero_hilos' => $buffers * $porBuffer, 'hilos_por_buffer' => $porBuffer]) : null;
        if ($cable) {
            DB::table('mapared_hilos')->where('cable_id', $cable)->delete();
        }
        $fibras = $hilos = [];
        for ($i = 0; $i < $buffers * $porBuffer; $i++) {
            $b = intdiv($i, $porBuffer) + 1;
            $n = ($i % $porBuffer) + 1;
            $fibras[] = $this->fila('mapared_fibers', ['fiber_id' => $capa, 'buffer' => $b, 'number' => $n, 'color' => 'x']);
            if ($cable) {
                $hilos[] = $this->fila('mapared_hilos', ['cable_id' => $cable, 'buffer' => $b, 'numero' => $n]);
            }
        }
        if ($cable) {
            $entrada = $this->fila('mapared_site_entradas', ['layer_id' => $this->site, 'cable_id' => $cable, 'nombre' => 'E', 'lado' => 'izquierda', 'posicion' => 10]);
            $this->fila('mapared_site_entrada_cables', ['layer_id' => $this->site, 'entrada_id' => $entrada, 'cable_id' => $cable, 'orden' => 1]);
        }

        return compact('capa', 'cable', 'fibras', 'hilos');
    }

    private function conectarViejo(int $fibra, int $puerto): void
    {
        $this->fila('mapared_devices_ports_connections', [
            'from_type' => MapaRedFiber::class, 'from_id' => $fibra, 'to_type' => MapaRedDevicePort::class, 'to_id' => $puerto,
            'from_element' => 'a', 'to_element' => 'b', 'layer_id' => $this->site,
        ]);
    }

    private function cableEnDucto(int $cable): array
    {
        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/entradas-cables")->assertOk()->json('entradas');

        return collect($r)->flatMap(fn ($e) => $e['cables'])->firstWhere('cable_id', $cable);
    }

    private function previa(int $cable, int $equipo, array $extra = [])
    {
        return $this->postJson("/mapa-red/api/layers/{$this->site}/conexion-trasera/previsualizar", ['cable_id' => $cable, 'equipo_id' => $equipo] + $extra)->assertOk();
    }

    public function test_hilos_del_mapa_viejo_salen_conectados_con_su_puerto_y_no_se_ofrecen(): void
    {
        [$org, $puertos] = $this->organizador('Organizador');
        $t = $this->troncal('RAMAL-A');
        foreach ([1, 2, 3] as $i) {
            $this->conectarViejo($t['fibras'][$i - 1], $puertos[$i]);
        }

        $c = $this->cableEnDucto($t['cable']);
        $this->assertSame(['Organizador', 3, 3, 0, 21], [$c['organizador'], $c['conectados'], $c['con_puerto'], $c['sin_puerto'], $c['libres']]);

        $d = $this->getJson("/mapa-red/api/layers/{$this->site}/entradas-detalle")->assertOk()->json('troncales_organizador.0');
        $this->assertSame([$t['capa'], $org, $puertos[1], 'P1'], [$d['capa_id'], $d['hilos'][0]['equipo_id'], $d['hilos'][0]['puerto_id'], $d['hilos'][0]['puerto']]);

        [$destino] = $this->organizador('Otro destino', 30);
        $this->assertSame(21, $this->previa($t['cable'], $destino)->json('hilos'));
        $this->previa($t['cable'], $destino, ['hilo_id' => $t['hilos'][0]])->assertJsonPath('cabe', false)->assertJsonPath('hilos', 0);
        $r = $this->postJson("/mapa-red/api/layers/{$this->site}/asignaciones", ['cable_id' => $t['cable'], 'equipo_id' => $destino])->assertOk();
        $this->assertSame(3, $r->json('ya_asignados'));
    }

    public function test_los_puertos_con_hilo_del_mapa_viejo_estan_ocupados(): void
    {
        [$org, $puertos] = $this->organizador('Organizador', 4);
        $a = $this->troncal('RAMAL-A', 1, 2);
        $b = $this->troncal('RAMAL-B', 1, 2);
        $this->conectarViejo($a['fibras'][0], $puertos[1]);

        $this->previa($b['cable'], $org, ['puerto_inicial_id' => $puertos[1]])->assertJsonPath('cabe', false)->assertJsonPath('puertos.0.estado', 'ocupado');
        // Sobre el cuerpo del equipo empieza en el primer puerto libre.
        $this->previa($b['cable'], $org)->assertJsonPath('cabe', true)->assertJsonPath('puertos.0.id', $puertos[2]);
    }

    public function test_mismo_nombre_normalizado_conecta_todo_el_cable_con_o_sin_puerto(): void
    {
        [$org, $puertos] = $this->organizador('ODF  Lugar Úno');
        $t = $this->troncal('T-LUGAR UNO FO24-1');
        $this->conectarViejo($t['fibras'][0], $puertos[5]);

        $c = $this->cableEnDucto($t['cable']);
        $this->assertSame([24, 1, 23, 0], [$c['conectados'], $c['con_puerto'], $c['sin_puerto'], $c['libres']]);
        $this->previa($t['cable'], $org)->assertJsonPath('cabe', false)->assertJsonPath('hilos', 0);
    }

    public function test_la_ruta_sin_cable_tambien_empata_por_nombre(): void
    {
        $this->organizador('ODF Lugar Dos');
        $t = $this->troncal('TRONCAL FO24 LUGAR DOS', 2, 12, false);

        $r = TroncalesOrganizador::delSite($this->site)['troncales'];
        $this->assertSame([$t['capa'], null, 24], [$r[0]['capa_id'], $r[0]['cable_id'], count($r[0]['hilos'])]);
    }

    public function test_sin_conexion_y_sin_empate_queda_libre(): void
    {
        $this->organizador('ODF Lugar Uno');
        $this->organizador('Organizador');
        $t = $this->troncal('T-ABREV FO24-1');

        $c = $this->cableEnDucto($t['cable']);
        $this->assertSame(0, $c['conectados']);
        $this->assertArrayNotHasKey('organizador', $c);
        $this->assertSame(['troncales' => [], 'avisos' => []], TroncalesOrganizador::delSite($this->site));
    }

    public function test_empate_ambiguo_queda_libre_con_aviso(): void
    {
        $this->organizador('ODF Lugar Uno');
        $a = $this->troncal('T-LUGAR UNO FO24-1');
        $this->troncal('T-LUGAR UNO FO24-2');

        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/entradas-cables")->assertOk();
        $this->assertCount(1, $r->json('avisos'));
        $this->assertSame(0, $this->cableEnDucto($a['cable'])['conectados']);

        $this->organizador('ODF Lugar Dos');
        $this->organizador('Organizador Lugar Dos');
        $c = $this->troncal('T-LUGAR DOS FO24-1');
        $this->assertSame(0, $this->cableEnDucto($c['cable'])['conectados']);
        $this->assertCount(2, TroncalesOrganizador::delSite($this->site)['avisos']);
    }

    public function test_los_organizadores_de_otro_site_no_cuentan(): void
    {
        $otro = $this->capa('PRUEBA-SITE-2', 'site');
        [, $puertos] = $this->organizador('ODF Lugar Uno', 24, $otro);
        $t = $this->troncal('T-LUGAR UNO FO24-1');
        $this->conectarViejo($t['fibras'][0], $puertos[1]);

        $this->assertSame(0, $this->cableEnDucto($t['cable'])['conectados']);
        [$destino] = $this->organizador('Organizador', 30);
        $this->assertSame(24, $this->previa($t['cable'], $destino)->json('hilos'));
    }

    public function test_las_consultas_no_crecen_con_los_hilos(): void
    {
        [, $puertos] = $this->organizador('ODF Lugar Uno', 96);
        $contar = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            TroncalesOrganizador::delSite($this->site);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $t = $this->troncal('T-LUGAR UNO FO96-1', 8, 12);
        $this->conectarViejo($t['fibras'][0], $puertos[1]);
        $con1 = $contar();
        foreach (range(2, 96) as $i) {
            $this->conectarViejo($t['fibras'][$i - 1], $puertos[$i]);
        }
        $this->assertSame($con1, $contar());
        $this->assertLessThanOrEqual(10, $con1);
    }

    public function test_normalizar_nombres(): void
    {
        foreach (['ODF Lugar Uno', 'T-LUGAR UNO FO96-1', 'TRONCAL FO96 Lugar  Úno', 'Organizador lugar uno', 'ODF FO12 LUGAR UNO'] as $n) {
            $this->assertSame('LUGAR UNO', TroncalesOrganizador::normalizar($n), $n);
        }
        $this->assertSame('', TroncalesOrganizador::normalizar('Organizador'));
        $this->assertSame('', TroncalesOrganizador::normalizar('Organizador 2'));
        $this->assertSame('TZUM', TroncalesOrganizador::normalizar('TZUM FO96-1'));
    }
}
