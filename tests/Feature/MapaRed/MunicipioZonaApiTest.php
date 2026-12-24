<?php

namespace Tests\Feature\MapaRed;

use App\Models\Municipality;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3122 — lectura y asignación del municipio de las regiones-zona. Correr por nombre de archivo.
 * No extiende Tests\TestCase: solo usa transacciones, así no reconstruye la base en cada corrida.
 */
class MunicipioZonaApiTest extends TestCase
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
        $login = 'prueba_muni_' . uniqid();
        $u = User::forceCreate(['name' => 'Prueba municipio', 'login_user' => $login, 'email' => "{$login}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $u->givePermissionTo($permiso);
        }
        $this->actingAs($u);
    }

    private function capa(string $dialog = 'region'): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'polygon', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => $dialog,
            'data' => json_encode(['name' => 'Z1 sintética']), 'text' => 'Región', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function municipio(): int
    {
        return (int) Municipality::create(['name' => 'Municipio sintético', 'state_id' => 1])->getKey();
    }

    public function test_asigna_lee_y_quita_el_municipio_por_id(): void
    {
        $this->entrarCon('mapa_red_view', 'maps_region_edit');
        $zona = $this->capa();
        $muni = $this->municipio();

        $this->putJson(self::URL . "/{$zona}/municipio", ['municipality_id' => $muni])
            ->assertOk()->assertJsonPath('zona.municipality_id', $muni)->assertJsonPath('zona.nombre', 'Z1 sintética');

        $this->getJson(self::URL . "?municipality_id={$muni}")->assertOk()
            ->assertJsonCount(1, 'zonas')->assertJsonPath('zonas.0.id', $zona);
        $lista = collect($this->getJson(self::URL . '/municipios')->assertOk()->json('municipios'));
        $this->assertSame(1, (int) $lista->firstWhere('id', $muni)['zonas']);
        $this->assertDatabaseHas('mapared_historial', ['entidad_id' => $zona, 'campo' => 'municipality_id']);

        $this->putJson(self::URL . "/{$zona}/municipio", ['municipality_id' => null])
            ->assertOk()->assertJsonPath('zona.municipality_id', null);
    }

    public function test_el_catalogo_completo_incluye_municipios_sin_zonas(): void
    {
        $this->entrarCon('mapa_red_view');
        $muni = $this->municipio();

        $this->assertNull(collect($this->getJson(self::URL . '/municipios')->json('municipios'))->firstWhere('id', $muni));
        $todos = collect($this->getJson(self::URL . '/municipios?todos=1')->assertOk()->json('municipios'));
        $this->assertSame('Municipio sintético', $todos->firstWhere('id', $muni)['name']);
        $this->assertArrayHasKey('estado', $todos->firstWhere('id', $muni));
    }

    public function test_solo_ver_no_permite_asignar(): void
    {
        $this->entrarCon('mapa_red_view');
        $zona = $this->capa();

        $this->getJson(self::URL)->assertOk();
        $this->putJson(self::URL . "/{$zona}/municipio", ['municipality_id' => $this->municipio()])->assertForbidden();
        $this->assertNull(DB::table('mapared_layers')->where('id', $zona)->value('municipality_id'));
    }

    public function test_editar_otro_tipo_de_elemento_no_basta(): void
    {
        $this->entrarCon('mapa_red_view', 'maps_pole_edit');

        $this->putJson(self::URL . "/{$this->capa()}/municipio", ['municipality_id' => null])->assertForbidden();
    }

    public function test_rechaza_municipio_inexistente_y_elementos_que_no_son_zona(): void
    {
        $this->entrarCon('mapa_red_view', 'maps_region_edit');

        $this->putJson(self::URL . "/{$this->capa()}/municipio", ['municipality_id' => 999999999])->assertStatus(422);
        $this->putJson(self::URL . "/{$this->capa()}/municipio", [])->assertStatus(422);
        $this->putJson(self::URL . "/{$this->capa('pole')}/municipio", ['municipality_id' => $this->municipio()])->assertNotFound();
    }
}
