<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1608 — liga OPCIONAL de un equipo OLT del mapa con su OLT del módulo OLTs (columna olt_id, nullable):
 * sugerencia por nombre, nunca automática; los datos de la OLT salen del contrato FuenteDatosOlt (hoy
 * alimentado por las tablas que sincroniza SmartOLT). Datos sintéticos genéricos en transacción; correr
 * SOLO por nombre de archivo (megaisp_test).
 */
class OltLigaTest extends TestCase
{
    use DatabaseTransactions;

    private int $oltNorte;
    private int $oltSur;
    private int $equipo;
    private int $switch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $this->oltNorte = DB::table('olts')->insertGetId(['name' => 'OLT NORTE', 'olt_hardware_version' => 'MODELO-A', 'created_at' => $now, 'updated_at' => $now]);
        $this->oltSur = DB::table('olts')->insertGetId(['name' => 'OLT SUR', 'olt_hardware_version' => 'MODELO-B', 'created_at' => $now, 'updated_at' => $now]);
        foreach ([[0, 'GPON-16'], [1, 'GPON-16'], [3, 'CONTROL']] as [$slot, $tipo]) {
            DB::table('olt_cards')->insert(['olt_id' => $this->oltNorte, 'slot' => $slot, 'type' => $tipo, 'real_type' => $tipo, 'ports' => $tipo === 'CONTROL' ? '2' : '16', 'status' => 'Normal', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([[0, 0], [0, 1], [1, 0]] as [$b, $p]) {
            DB::table('olt_pon_ports')->insert(['olt_id' => $this->oltNorte, 'board' => $b, 'pon_port' => $p, 'operational_status' => 'Up', 'onus_count' => 2, 'online_onus_count' => 1, 'tx_power' => '5.1', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([['PRUEBA0001', 0, 1, '-21.5'], ['PRUEBA0002', 0, 1, '-24.0'], ['PRUEBA0003', 1, 0, null]] as [$sn, $b, $p, $rx]) {
            DB::table('olt_onus')->insert(['olt_id' => $this->oltNorte, 'sn' => $sn, 'board' => $b, 'port' => $p, 'onu' => '1', 'status' => 'Online', 'signal_1490' => $rx, 'created_at' => $now, 'updated_at' => $now]);
        }
        $proy = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-LIGA-OLT', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proy, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'SITE A']), 'text' => 'SITE A', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->equipo = DB::table('mapared_devices')->insertGetId([
            'name' => 'Olt Norte (rack)', 'type' => 'olt', 'layer_id' => $site, 'rack_u' => 1, 'alto_u' => 2,
            'data' => json_encode(['service_cards' => [['order' => 'asc', 'ports' => 16]], 'wan_ports' => 1, 'console_ports' => 1]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->switch = DB::table('mapared_devices')->insertGetId(['name' => 'Switch', 'type' => 'switch', 'layer_id' => $site, 'data' => '[]', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba liga OLT', 'login_user' => "prueba_liga_olt_{$n}", 'email' => "prueba_liga_olt_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_sugiere_por_nombre_sin_ligar_nada(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $r = $this->getJson("/mapa-red/api/devices/{$this->equipo}/olt")->assertOk();
        $r->assertJsonPath('olt_id', null)->assertJsonPath('olt', null)->assertJsonPath('origen', 'smartolt');
        $this->assertSame($this->oltNorte, $r->json('sugerencias.0.id'), 'La más parecida por nombre va primero');
        $this->assertGreaterThan($r->json('sugerencias.1.puntaje'), $r->json('sugerencias.0.puntaje'));
        $this->assertNull(DB::table('mapared_devices')->where('id', $this->equipo)->value('olt_id'), 'Sugerir no liga');
    }

    public function test_ligar_con_confirmacion_trae_tarjetas_del_contrato_y_se_puede_quitar(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $r = $this->putJson("/mapa-red/api/devices/{$this->equipo}/olt", ['olt_id' => $this->oltNorte, 'primera_tarjeta' => 0])->assertOk();
        $r->assertJsonPath('olt.nombre', 'OLT NORTE')->assertJsonPath('primera_tarjeta', 0)->assertJsonPath('primera_sugerida', 0);
        // Solo las tarjetas con puertos PON (la de control no), en orden de slot, con su tipo real.
        $this->assertSame([['slot' => 0, 'tipo' => 'GPON-16', 'puertos' => 16, 'estado' => 'Normal'], ['slot' => 1, 'tipo' => 'GPON-16', 'puertos' => 16, 'estado' => 'Normal']], $r->json('tarjetas'));
        $this->assertSame(3, count($r->json('puertos_pon')));
        $this->assertSame($this->oltNorte, (int) DB::table('mapared_devices')->where('id', $this->equipo)->value('olt_id'));
        $this->assertTrue(DB::table('mapared_historial')->where('entidad_id', $this->equipo)->where('campo', 'olt_id')->exists(), 'Queda en el historial');

        $this->putJson("/mapa-red/api/devices/{$this->equipo}/olt", ['olt_id' => null])->assertOk()->assertJsonPath('olt', null);
        $this->assertNull(DB::table('mapared_devices')->where('id', $this->equipo)->value('olt_id'));
    }

    public function test_la_carga_estimada_cuenta_onus_activas_por_puerto(): void
    {
        config(['mapared.carga_olt.onus_por_puerto' => 4]);
        DB::table('olt_onus')->where('sn', 'PRUEBA0002')->update(['status' => 'Offline']);
        DB::table('mapared_devices')->where('id', $this->equipo)->update(['olt_id' => $this->oltNorte]);
        $this->actingAs($this->usuario(['mapa_red_view']));
        $c = $this->getJson("/mapa-red/api/devices/{$this->equipo}/olt")->assertOk()->json('carga');
        $this->assertSame([2, 3, 12], [$c['activas'], $c['registradas'], $c['capacidad']]);
        $this->assertEquals(16.7, $c['pct']);
        $this->assertSame([[0, 1, 1, 2], [1, 0, 1, 1], [0, 0, 0, 0]], array_map(fn ($p) => [$p['slot'], $p['puerto'], $p['activas'], $p['registradas']], $c['puertos']));
        $this->assertNull(app(\App\Modules\Addons\MapaRed\Services\CargaOltService::class)->estimar($this->oltSur), 'Sin puertos no hay estimación');
    }

    public function test_rechaza_equipos_que_no_son_olt_y_olts_inexistentes(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/devices/{$this->switch}/olt", ['olt_id' => $this->oltNorte])->assertStatus(422);
        $this->putJson("/mapa-red/api/devices/{$this->equipo}/olt", ['olt_id' => 999999])->assertStatus(422);
        $this->putJson("/mapa-red/api/devices/{$this->equipo}/olt", ['olt_id' => $this->oltNorte, 'primera_tarjeta' => 2])->assertStatus(422);
    }

    public function test_quien_solo_ve_el_mapa_no_liga(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->putJson("/mapa-red/api/devices/{$this->equipo}/olt", ['olt_id' => $this->oltNorte])->assertStatus(403);
        $this->assertNull(DB::table('mapared_devices')->where('id', $this->equipo)->value('olt_id'));
    }

    public function test_el_contrato_filtra_onus_por_slot_y_puerto(): void
    {
        $f = app(FuenteDatosOlt::class);
        $this->assertSame('smartolt', $f->origen());
        $onus = $f->onus($this->oltNorte, 0, 1);
        $this->assertSame(['PRUEBA0001', 'PRUEBA0002'], array_column($onus, 'sn'));
        $this->assertSame(-21.5, $onus[0]['rx_dbm']);
        $this->assertNull($f->onus($this->oltNorte, 1, 0)[0]['rx_dbm']);
        $this->assertNull($f->olt(999999));
    }
}
