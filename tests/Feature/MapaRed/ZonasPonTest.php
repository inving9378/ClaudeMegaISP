<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1615 — zonas por puerto PON: se guardan en mapared_devices_ports.zone, únicas por site, solo en puertos
 * PON de una OLT (uplink/WAN y consola no); en lote (proponer/reproponer); código y prefijo del site en
 * data.zonas, que la edición genérica del site no borra. Quien solo ve el mapa no cambia nada.
 * Datos sintéticos genéricos en transacción; correr SOLO por nombre de archivo (megaisp_test).
 */
class ZonasPonTest extends TestCase
{
    use DatabaseTransactions;

    private int $site;
    private int $otroSite;
    private array $pon = [];
    private int $uplink;
    private int $consola;
    private int $ponOtroSite;
    private int $puertoSwitch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proy = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-ZONAS', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $site = fn (string $n) => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proy, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => $n]), 'text' => $n, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = $site('SITE A');
        $this->otroSite = $site('SITE B');
        $equipo = fn (int $layer, string $tipo) => DB::table('mapared_devices')->insertGetId([
            'name' => strtoupper($tipo) . ' 1', 'type' => $tipo, 'layer_id' => $layer, 'rack_u' => 1, 'alto_u' => 2,
            'data' => json_encode(['service_cards' => [['order' => 'asc', 'ports' => 16]], 'wan_ports' => 1, 'console_ports' => 1]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $puerto = fn (int $dev, string $tipo, string $nombre, ?int $card = null) => DB::table('mapared_devices_ports')->insertGetId([
            'name' => $nombre, 'type' => $tipo, 'card' => $card, 'device_id' => $dev, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $olt = $equipo($this->site, 'olt');
        for ($i = 0; $i < 4; $i++) {
            $this->pon[] = $puerto($olt, 'out', sprintf('%02d', $i), 1);
        }
        $this->uplink = $puerto($olt, 'in', '01');
        $this->consola = $puerto($olt, 'console', '01');
        $this->ponOtroSite = $puerto($equipo($this->otroSite, 'olt'), 'out', '00', 1);
        $this->puertoSwitch = $puerto($equipo($this->site, 'switch'), 'out', '01');
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba zonas', 'login_user' => "prueba_zonas_{$n}", 'email' => "prueba_zonas_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function zona(int $port): ?string
    {
        return DB::table('mapared_devices_ports')->where('id', $port)->value('zone');
    }

    public function test_zona_de_un_puerto_pon_unica_por_site_y_con_historial(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        $this->putJson("/mapa-red/api/device-ports/{$this->pon[0]}/zona", ['zona' => 'z1'])
            ->assertOk()->assertExactJson(['id' => $this->pon[0], 'zone' => 'Z1']);
        $this->assertSame('Z1', $this->zona($this->pon[0]));
        $this->assertTrue(DB::table('mapared_historial')->where('entidad_id', $this->pon[0])->where('campo', 'zone')->where('valor_nuevo', 'Z1')->exists(), 'Queda en el historial');

        // Repetida en el mismo site → 422; la misma zona en OTRO site sí se puede.
        $this->putJson("/mapa-red/api/device-ports/{$this->pon[1]}/zona", ['zona' => 'Z1'])->assertStatus(422);
        $this->putJson("/mapa-red/api/device-ports/{$this->ponOtroSite}/zona", ['zona' => 'Z1'])->assertOk();

        // Uplink, consola y puertos de otro equipo no llevan zona; formato inválido → 422.
        $this->putJson("/mapa-red/api/device-ports/{$this->uplink}/zona", ['zona' => 'Z9'])->assertStatus(422);
        $this->putJson("/mapa-red/api/device-ports/{$this->consola}/zona", ['zona' => 'Z9'])->assertStatus(422);
        $this->putJson("/mapa-red/api/device-ports/{$this->puertoSwitch}/zona", ['zona' => 'Z9'])->assertStatus(422);
        $this->putJson("/mapa-red/api/device-ports/{$this->pon[1]}/zona", ['zona' => '1Z'])->assertStatus(422);

        // Quitar la zona.
        $this->putJson("/mapa-red/api/device-ports/{$this->pon[0]}/zona", ['zona' => null])->assertOk()->assertJsonPath('zone', null);
        $this->assertNull($this->zona($this->pon[0]));
    }

    public function test_zonas_en_lote_validan_site_y_repetidas(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        // Dos puertos con la misma zona vieja (dato heredado): no impiden guardar OTRAS zonas.
        DB::table('mapared_devices_ports')->whereIn('id', [$this->pon[2], $this->pon[3]])->update(['zone' => 'Z7']);

        $this->postJson("/mapa-red/api/layers/{$this->site}/zonas", ['asignaciones' => [
            ['port_id' => $this->pon[0], 'zona' => 'Z1'],
            ['port_id' => $this->pon[1], 'zona' => 'Z2'],
        ]])->assertOk()->assertJsonPath('cambiados', 2);
        $this->assertSame(['Z1', 'Z2'], [$this->zona($this->pon[0]), $this->zona($this->pon[1])]);

        // Un puerto de otro site o un uplink → 422 y nada cambia.
        $this->postJson("/mapa-red/api/layers/{$this->site}/zonas", ['asignaciones' => [['port_id' => $this->ponOtroSite, 'zona' => 'Z3']]])->assertStatus(422);
        $this->postJson("/mapa-red/api/layers/{$this->site}/zonas", ['asignaciones' => [['port_id' => $this->uplink, 'zona' => 'Z3']]])->assertStatus(422);
        // Una zona nueva que choca con una guardada → 422.
        $this->postJson("/mapa-red/api/layers/{$this->site}/zonas", ['asignaciones' => [['port_id' => $this->pon[2], 'zona' => 'Z1']]])->assertStatus(422);
        $this->assertSame('Z7', $this->zona($this->pon[2]));

        // Reproponer todo el site deja zonas únicas aunque antes hubiera repetidas.
        $this->postJson("/mapa-red/api/layers/{$this->site}/zonas", ['asignaciones' => [
            ['port_id' => $this->pon[0], 'zona' => 'Z4'], ['port_id' => $this->pon[1], 'zona' => 'Z3'],
            ['port_id' => $this->pon[2], 'zona' => 'Z2'], ['port_id' => $this->pon[3], 'zona' => 'Z1'],
        ]])->assertOk()->assertJsonPath('cambiados', 4);
        $this->assertSame(['Z4', 'Z3', 'Z2', 'Z1'], array_map(fn ($p) => $this->zona($p), $this->pon));
    }

    public function test_codigo_y_prefijo_del_site_y_la_edicion_generica_no_los_borra(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/layers/{$this->site}/zonas-config", ['codigo' => 's1', 'prefijo' => 'z'])
            ->assertOk()->assertJsonPath('zonas', ['codigo' => 'S1', 'prefijo' => 'Z']);
        $this->putJson("/mapa-red/api/layers/{$this->site}/zonas-config", ['codigo' => 'S-1', 'prefijo' => 'Z'])->assertStatus(422);

        // Editar el site desde el árbol manda su «data» sin «zonas»: la configuración se conserva.
        $this->putJson("/mapa-red/api/layers/{$this->site}", ['data' => ['name' => 'SITE A2', 'description' => null]])->assertOk();
        $data = json_decode((string) DB::table('mapared_layers')->where('id', $this->site)->value('data'), true);
        $this->assertSame('SITE A2', $data['name']);
        $this->assertSame(['codigo' => 'S1', 'prefijo' => 'Z'], $data['zonas']);
    }

    public function test_quien_solo_ve_el_mapa_no_cambia_zonas(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->putJson("/mapa-red/api/device-ports/{$this->pon[0]}/zona", ['zona' => 'Z1'])->assertStatus(403);
        $this->postJson("/mapa-red/api/layers/{$this->site}/zonas", ['asignaciones' => [['port_id' => $this->pon[0], 'zona' => 'Z1']]])->assertStatus(403);
        $this->putJson("/mapa-red/api/layers/{$this->site}/zonas-config", ['codigo' => 'S1', 'prefijo' => 'Z'])->assertStatus(403);
        $this->assertNull($this->zona($this->pon[0]));
    }
}
