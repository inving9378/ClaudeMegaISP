<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedCoverageArea;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2530 (Z2) — vista de SOLO zonas de cobertura publicadas (/zonas-cobertura) con su propio permiso
 * `mapared.zona_cobertura.view`: el vendedor ve zonas publicadas y no borradores, la respuesta no trae
 * ningún campo de la red, el mapa de red le sigue dando 403, sin el permiso recibe 403, y la migración
 * solo agrega el permiso a sus roles sin cambiar el acceso de ningún otro. Datos genéricos.
 * Correr SOLO por nombre de archivo.
 */
class ZonasCoberturaVistaTest extends TestCase
{
    use DatabaseTransactions;

    private const PERMISO = 'mapared.zona_cobertura.view';

    private const MIGRACION = 'app/Modules/Addons/MapaRed/migrations/2026_12_06_160000_crea_permiso_zona_cobertura_view.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['mapa_red_view', 'maps_view_maps', self::PERMISO] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        DB::table('mapared_coverage_areas')->update(['deleted_at' => now()]);
    }

    private function usuario(string $login, array $permisos = []): User
    {
        $u = User::forceCreate(['name' => 'Prueba zonas vista', 'login_user' => $login, 'email' => "{$login}@sistema.local", 'estado' => 'activo']);
        if ($permisos) {
            $u->givePermissionTo($permisos);
        }

        return $u;
    }

    private function zona(array $extra = []): MapaRedCoverageArea
    {
        return MapaRedCoverageArea::create(array_merge([
            'nombre' => 'Zona A', 'tipo_tecnologia' => 'ftth', 'activo' => true,
            'polygon' => [[20.0, -100.0], [20.0, -99.99], [20.01, -99.99]],
        ], $extra));
    }

    public function test_vendedor_ve_solo_zonas_publicadas_sin_campos_de_red(): void
    {
        $this->zona(['nombre' => 'Zona publicada', 'publicada' => true, 'estado' => 'en_construccion', 'color' => '#1E88E5']);
        $this->zona(['nombre' => 'Zona borrador', 'publicada' => false]);
        $this->zona(['nombre' => 'Zona inactiva', 'publicada' => true, 'activo' => false]);

        $this->actingAs($this->usuario('prueba_zonas_vendedor', [self::PERMISO]));
        $this->get('/zonas-cobertura')->assertOk();

        $r = $this->getJson('/zonas-cobertura/api/zonas')->assertOk();
        $features = $r->json('features');
        $this->assertSame(['Zona publicada'], collect($features)->pluck('properties.nombre')->all());

        // Lista blanca: la respuesta trae solo type/geometry y nombre/estado/color; nada de la red.
        $f = $features[0];
        $this->assertSame(['geometry', 'properties', 'type'], collect(array_keys($f))->sort()->values()->all());
        $this->assertSame(['color', 'estado', 'nombre'], collect(array_keys($f['properties']))->sort()->values()->all());
        $this->assertSame('en_construccion', $f['properties']['estado']);
        $crudo = $r->getContent();
        foreach (['"id"', 'origen_region_id', 'caja', 'hilo', 'puerto', 'troncal', 'cliente', 'region', 'created_by', 'tipo_tecnologia'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $crudo, "la respuesta no debe contener «{$prohibido}»");
        }
    }

    public function test_consulta_de_cobertura_contesta_solo_cobertura_y_distancia(): void
    {
        $this->actingAs($this->usuario('prueba_zonas_vendedor', [self::PERMISO]));

        $r = $this->getJson('/zonas-cobertura/api/consultar?lat=20.005&lng=-99.995')->assertOk();
        $this->assertSame(['cobertura', 'distancia_m'], collect(array_keys($r->json()))->sort()->values()->all());
        $this->getJson('/zonas-cobertura/api/consultar?lat=abc')->assertStatus(422);
    }

    public function test_vendedor_no_entra_al_mapa_de_red(): void
    {
        $this->actingAs($this->usuario('prueba_zonas_vendedor', [self::PERMISO]));

        foreach (['/mapa-red', '/mapa-red/api/cobertura-declarada', '/mapa-red/api/cobertura/consultar?lat=20&lng=-100'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_sin_el_permiso_recibe_403(): void
    {
        $this->actingAs($this->usuario('prueba_zonas_sin_permiso', ['mapa_red_view']));

        foreach (['/zonas-cobertura', '/zonas-cobertura/api/zonas', '/zonas-cobertura/api/consultar?lat=20&lng=-100'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_migracion_solo_agrega_el_permiso_a_sus_roles_y_su_rollback_lo_quita(): void
    {
        Permission::where('name', self::PERMISO)->delete();
        foreach (['super-administrator', 'DESARROLLADOR', 'Vendedor', 'Mostrador', 'TECNICO'] as $nombre) {
            Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
        }
        $admin = Role::where('name', 'super-administrator')->first();
        $admin->givePermissionTo('mapa_red_view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $foto = fn () => Role::with('permissions')->orderBy('id')->get()
            ->mapWithKeys(fn (Role $r) => [$r->name => $r->permissions->pluck('name')->sort()->values()->all()])->all();
        $antes = $foto();

        $migracion = require base_path(self::MIGRACION);
        $migracion->up();
        $migracion->up(); // idempotente
        $despues = $foto();

        foreach ($antes as $rol => $permisos) {
            $esperado = in_array($rol, ['super-administrator', 'DESARROLLADOR', 'Vendedor'], true)
                ? collect($permisos)->push(self::PERMISO)->sort()->values()->all()
                : $permisos;
            $this->assertSame($esperado, $despues[$rol], "el rol {$rol} solo cambia si es de los tres asignados");
        }
        $this->assertContains('mapa_red_view', $despues['super-administrator'], 'el administrador conserva lo que tenía');

        $migracion->down();
        $this->assertSame($antes, $foto(), 'el rollback deja todo como estaba');
    }
}
