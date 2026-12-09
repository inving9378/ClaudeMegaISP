<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Controllers\DuctoTunelAltaRapidaController;
use App\Modules\Addons\MapaRed\Services\ZonaResolverService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2664 — la fecha DD/MM/YYYY de la zona va en ISO en el nombre de ducto/túnel nuevo.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class DuctoTunelNombreIsoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate([
            'name' => 'Prueba ducto ISO', 'login_user' => 'prueba_ducto_iso',
            'email' => 'prueba_ducto_iso@sistema.local', 'estado' => 'activo',
        ]);
        $u->assignRole(Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']));
        $this->actingAs($u);
    }

    public function test_zona_para_nombre(): void
    {
        $f = [DuctoTunelAltaRapidaController::class, 'zonaParaNombre'];
        $this->assertSame('2025-10-13', $f('13/10/2025'));
        $this->assertSame('2025-10-13 GUADALUPE', $f('13/10/2025 GUADALUPE'));
        $this->assertSame('2025-09-01', $f('1/9/2025'));
        $this->assertSame('Z56', $f('Z56'));
        $this->assertSame('1/2 PASEOS DEL LAGO', $f('1/2 PASEOS DEL LAGO'));
        $this->assertSame('31/02/2025', $f('31/02/2025'));
    }

    public function test_alta_usa_iso_y_el_correlativo_cuenta_el_prefijo_viejo(): void
    {
        $proyecto = DB::table('mapared_proyects')->insertGetId([
            'name' => '13/10/2025', 'classification' => 'project', 'level' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->mock(ZonaResolverService::class, function ($m) use ($proyecto) {
            $m->shouldReceive('resolverPorPunto')->andReturn(['zona' => '13/10/2025', 'proyecto_id' => $proyecto]);
        });
        $cuerpo = [
            'puntos' => [['lat' => 19.1, 'lng' => -99.1], ['lat' => 19.2, 'lng' => -99.2]],
            'subtipo' => 'ducto',
        ];

        // Un registro viejo con el formato anterior: no se renombra y cuenta para el correlativo.
        $viejo = $this->postJson('/mapa-red/api/elementos/ducto-tunel', $cuerpo)->assertCreated();
        DB::table('mapared_layers')->where('id', $viejo->json('layer.id'))->update(['text' => 'Ducto-13/10/2025-1']);

        $this->postJson('/mapa-red/api/elementos/ducto-tunel', $cuerpo)
            ->assertCreated()
            ->assertJsonPath('nombre_generado', 'Ducto-2025-10-13-2')
            ->assertJsonPath('zona', '13/10/2025');
        $this->postJson('/mapa-red/api/elementos/ducto-tunel', $cuerpo)
            ->assertJsonPath('nombre_generado', 'Ducto-2025-10-13-3');
        $this->assertSame('Ducto-13/10/2025-1', DB::table('mapared_layers')->where('id', $viejo->json('layer.id'))->value('text'));
    }
}
