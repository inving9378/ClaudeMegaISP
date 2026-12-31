<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3847: las estadísticas de Vendedores validan startDate/endDate (Y-m-d) y responden 422.
 * Ejecutar: php artisan test tests/Feature/Vendedores/ValidacionFechasEstadisticasTest.php
 */
class ValidacionFechasEstadisticasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTAS = [
        '/vendedores/prospectos/statusProspects',
        '/vendedores/ventas/salesByMedium',
        '/vendedores/ventas/salesAndProspectsByDateRange',
        '/vendedores/ventas/rankingSales',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::forceCreate(['name' => 'Prueba fechas', 'login_user' => 'prueba_fechas_' . uniqid(), 'estado' => 'activo']);
        $user->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        $this->actingAs($user->fresh());
    }

    public function test_fecha_invalida_responde_422(): void
    {
        foreach (self::RUTAS as $ruta) {
            $this->getJson("$ruta/no-es-fecha/2001-01-31")->assertStatus(422)->assertJsonValidationErrors('startDate');
            $this->getJson("$ruta/2001-02-30/2001-03-31")->assertStatus(422)->assertJsonValidationErrors('startDate');
            $this->getJson("$ruta/2001-01-01/31-01-2001")->assertStatus(422)->assertJsonValidationErrors('endDate');
        }
    }

    public function test_rango_invertido_responde_422(): void
    {
        foreach (self::RUTAS as $ruta) {
            $this->getJson("$ruta/2001-02-01/2001-01-01")->assertStatus(422)->assertJsonValidationErrors('endDate');
        }
    }

    public function test_rango_valido_sigue_respondiendo_200(): void
    {
        foreach (self::RUTAS as $ruta) {
            $this->getJson("$ruta/2001-01-01/2001-01-31")->assertOk();
            $this->getJson("$ruta/2001-01-31/2001-01-31")->assertOk();
        }
    }
}
