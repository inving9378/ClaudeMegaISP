<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3251 — puerto PON de las regiones-zona, por id. Correr por nombre de archivo.
 * No extiende Tests\TestCase: solo usa transacciones, así no reconstruye la base en cada corrida.
 */
class RegionPuertoPonApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const URL = '/mapa-red/api/regiones-zona';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function entrarCon(string ...$permisos): void
    {
        $login = 'prueba_pon_' . uniqid();
        $u = User::forceCreate(['name' => 'Prueba puerto', 'login_user' => $login, 'email' => "{$login}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $u->givePermissionTo($permiso);
        }
        $this->actingAs($u);
    }

    private function capa(string $dialog, array $data): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'polygon', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => $dialog,
            'data' => json_encode($data), 'text' => $data['name'], 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** @return array{0:int,1:int} puerto PON y uplink de una OLT sintética. */
    private function puertos(): array
    {
        $now = now()->toDateTimeString();
        $site = $this->capa('site', ['name' => 'SITE A', 'zonas' => ['codigo' => 'S1', 'prefijo' => 'Z']]);
        $olt = DB::table('mapared_devices')->insertGetId([
            'name' => 'OLT 1', 'type' => 'olt', 'layer_id' => $site, 'rack_u' => 1, 'alto_u' => 2, 'data' => '{}',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $puerto = fn (string $tipo) => DB::table('mapared_devices_ports')->insertGetId([
            'name' => '00', 'type' => $tipo, 'card' => 1, 'zone' => 'Z1', 'device_id' => $olt, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return [$puerto('out'), $puerto('in')];
    }

    public function test_liga_lee_cambia_y_quita_el_puerto_por_id(): void
    {
        $this->entrarCon('mapa_red_view', 'maps_region_edit');
        $region = $this->capa('region', ['name' => 'Z1 sintética']);
        [$pon] = $this->puertos();
        [$otro] = $this->puertos();

        $this->getJson(self::URL . "/{$region}/puerto-pon")->assertOk()->assertExactJson(['puerto' => null]);
        $this->assertNotNull(collect($this->getJson(self::URL . '/puertos-pon')->assertOk()->json('puertos'))->firstWhere('id', $pon));

        $this->putJson(self::URL . "/{$region}/puerto-pon", ['device_port_id' => $pon])
            ->assertOk()->assertJsonPath('puerto.id', $pon)->assertJsonPath('puerto.zona', 'S1Z1')->assertJsonPath('puerto.site', 'SITE A');
        $this->putJson(self::URL . "/{$region}/puerto-pon", ['device_port_id' => $otro])->assertOk()->assertJsonPath('puerto.id', $otro);
        $this->assertSame(1, DB::table('mapared_layer_pon_port')->where('layer_id', $region)->count());
        $this->assertDatabaseHas('mapared_historial', ['entidad_id' => $region, 'campo' => 'device_port_id']);

        $this->putJson(self::URL . "/{$region}/puerto-pon", ['device_port_id' => null])->assertOk()->assertExactJson(['puerto' => null]);
        $this->assertDatabaseMissing('mapared_layer_pon_port', ['layer_id' => $region]);
    }

    public function test_solo_puertos_pon_y_solo_regiones(): void
    {
        $this->entrarCon('mapa_red_view', 'maps_region_edit');
        $region = $this->capa('region', ['name' => 'Z1 sintética']);
        [$pon, $uplink] = $this->puertos();

        $this->putJson(self::URL . "/{$region}/puerto-pon", ['device_port_id' => $uplink])->assertStatus(422);
        $poste = $this->capa('pole', ['name' => 'Poste']);
        $this->putJson(self::URL . "/{$poste}/puerto-pon", ['device_port_id' => $pon])->assertNotFound();
        $this->assertSame(0, DB::table('mapared_layer_pon_port')->count());
    }

    public function test_solo_ver_no_permite_ligar(): void
    {
        $this->entrarCon('mapa_red_view');
        $region = $this->capa('region', ['name' => 'Z1 sintética']);
        [$pon] = $this->puertos();

        $this->getJson(self::URL . "/{$region}/puerto-pon")->assertOk();
        $this->putJson(self::URL . "/{$region}/puerto-pon", ['device_port_id' => $pon])->assertForbidden();
        $this->assertSame(0, DB::table('mapared_layer_pon_port')->count());
    }
}
