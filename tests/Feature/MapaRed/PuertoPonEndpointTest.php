<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1447 (M4 F1b) — GET /mapa-red/api/puertos-pon/{id}; datos sintéticos. Correr por nombre de archivo. */
class PuertoPonEndpointTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate([
            'name' => 'Prueba puerto pon', 'login_user' => "prueba_puerto_pon_{$n}",
            'email' => "prueba_puerto_pon_{$n}@sistema.local", 'estado' => 'activo',
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    public function test_puerto_sin_cajas_devuelve_estructura(): void
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'olt', 'type' => 'olt']);
        $pon = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'out', 'device_id' => $dev]);

        $r = $this->actingAs($this->usuario(['mapa_red_view']))->getJson("/mapa-red/api/puertos-pon/{$pon}");

        $r->assertOk()->assertJsonStructure(['puerto', 'olt', 'tarjeta', 'resumen', 'cajas']);
        $this->assertSame([], $r->json('cajas'));
    }

    public function test_sin_permiso_403(): void
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'olt', 'type' => 'olt']);
        $pon = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'out', 'device_id' => $dev]);

        $this->actingAs($this->usuario([]))->getJson("/mapa-red/api/puertos-pon/{$pon}")->assertForbidden();
    }

    public function test_puerto_inexistente_404(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']))->getJson('/mapa-red/api/puertos-pon/999999999')->assertNotFound();
    }
}
