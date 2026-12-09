<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2410 — GET/PUT /mapa-red/api/layers/{caja}/caja-info. Correr SOLO por nombre de archivo (megaisp_test). */
class CajaInfoTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja = 0;
    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CAJAINFO', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $mk = fn (string $dialog) => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'project_id' => $p,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->caja = $mk('junction_box');
        $this->site = $mk('site');
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba caja info', 'login_user' => "prueba_caja_info_{$n}",
            'email' => "prueba_caja_info_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_sin_ficha_devuelve_defaults_y_modelos(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $r = $this->getJson("/mapa-red/api/layers/{$this->caja}/caja-info")->assertOk();
        $this->assertSame('activa', $r->json('estado'));
        $this->assertNull($r->json('altura_m'));
        $this->assertIsArray($r->json('modelos'));
    }

    public function test_put_guarda_e_historial_y_404_si_no_es_caja(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_junction_box_edit']));
        $this->putJson("/mapa-red/api/layers/{$this->caja}/caja-info", ['estado' => 'en_construccion', 'montaje' => 'poste',
            'poste' => 'P-12', 'altura_m' => 6.5, 'fecha_instalacion' => '2026-12-01', 'responsable' => 'Equipo A'])
            ->assertOk()->assertJsonPath('estado', 'en_construccion')->assertJsonPath('fecha_instalacion', '2026-12-01');
        $this->assertSame(1, DB::table('mapared_caja_info')->where('layer_id', $this->caja)->count());
        $this->assertGreaterThanOrEqual(5, DB::table('mapared_historial')->where('entidad_id', $this->caja)->where('campo', 'like', 'caja_info.%')->count());
        $this->putJson("/mapa-red/api/layers/{$this->caja}/caja-info", ['estado' => 'activa', 'altura_m' => 'x'])->assertStatus(422);
        $this->getJson("/mapa-red/api/layers/{$this->site}/caja-info")->assertStatus(404);
    }

    public function test_put_sin_permiso_de_caja_es_403(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/layers/{$this->caja}/caja-info", ['estado' => 'activa'])->assertStatus(403);
    }
}
