<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1582 (F3 de #1565) — PUT /mapa-red/api/device-ports/{id}/encendido: la lámpara del puerto de la
 * placa se enciende y se apaga («Deshacer» = el mismo PUT con el valor anterior) y viaja en el
 * acercamiento. Quien solo ve el mapa no la cambia. Datos sintéticos en transacción; correr SOLO por
 * nombre de archivo (megaisp_test).
 */
class LamparaEncendidoPuertoTest extends TestCase
{
    use DatabaseTransactions;

    private int $site;
    private int $equipo;
    private int $puerto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proy = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-LAMPARA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proy, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'S']), 'text' => 'S', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $rack = DB::table('mapared_devices')->insertGetId(['name' => 'Rack', 'type' => 'rack', 'layer_id' => $this->site, 'data' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        $this->equipo = DB::table('mapared_devices')->insertGetId([
            'name' => 'Switch 24', 'type' => 'switch', 'parent_id' => $rack, 'rack_u' => 1, 'alto_u' => 1, 'layer_id' => $this->site, 'data' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->puerto = DB::table('mapared_devices_ports')->insertGetId([
            'name' => '01', 'type' => 'out', 'device_id' => $this->equipo, 'vista' => 'frente', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba lámpara', 'login_user' => "prueba_lampara_{$n}", 'email' => "prueba_lampara_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function encendido(): bool
    {
        return (bool) DB::table('mapared_devices_ports')->where('id', $this->puerto)->value('encendido');
    }

    public function test_nace_apagada_se_enciende_y_deshacer_la_regresa(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->assertFalse($this->encendido(), 'La lámpara nace apagada (gris)');

        $this->putJson("/mapa-red/api/device-ports/{$this->puerto}/encendido", ['encendido' => true])
            ->assertOk()->assertExactJson(['id' => $this->puerto, 'encendido' => true]);
        $this->assertTrue($this->encendido());

        // Viaja en el acercamiento del equipo.
        $this->getJson("/mapa-red/api/layers/{$this->site}/equipos/{$this->equipo}/acercamiento")
            ->assertOk()->assertJsonPath('puertos.0.encendido', true);

        // «Deshacer»: el mismo PUT con el valor anterior.
        $this->putJson("/mapa-red/api/device-ports/{$this->puerto}/encendido", ['encendido' => false])
            ->assertOk()->assertJsonPath('encendido', false);
        $this->assertFalse($this->encendido());
    }

    public function test_dato_invalido_y_puerto_inexistente(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        $this->putJson("/mapa-red/api/device-ports/{$this->puerto}/encendido", [])->assertStatus(422);
        $this->putJson("/mapa-red/api/device-ports/{$this->puerto}/encendido", ['encendido' => 'quizá'])->assertStatus(422);
        $this->putJson('/mapa-red/api/device-ports/999999999/encendido', ['encendido' => true])->assertNotFound();
        $this->assertFalse($this->encendido());
    }

    public function test_quien_solo_ve_el_mapa_no_la_cambia(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->putJson("/mapa-red/api/device-ports/{$this->puerto}/encendido", ['encendido' => true])->assertForbidden();
        $this->assertFalse($this->encendido());
    }
}
