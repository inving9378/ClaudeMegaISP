<?php

namespace Tests\Feature\CRM;

use App\Events\ProspectRegistered;
use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\CreatesApplication;

/**
 * #3706: si guardar un prospecto falla por dentro, la petición JSON recibe 422 con `message`
 * (antes una redirección que el formulario Vue no entendía). Datos sintéticos, BD de pruebas.
 * Ejecutar: php artisan test tests/Feature/CRM/ErroresAltaEdicionJsonTest.php
 */
class ErroresAltaEdicionJsonTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        $this->actingAs(User::forceCreate([
            'name' => 'Prueba errores CRM', 'login_user' => 'prueba_err_' . uniqid(), 'estado' => 'activo',
        ]));
    }

    private function prospecto(): int
    {
        Event::listen(ProspectRegistered::class, fn () => throw new \RuntimeException('falla sintetica'));
        $crm = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        DB::table('crm_main_information')->insert(['crm_id' => $crm, 'name' => 'Sintetico Prueba']);
        DB::table('crm_lead_information')->insert(['crm_id' => $crm, 'crm_status' => 'Nuevo', 'owner_id' => 1]);

        return $crm;
    }

    private function datos(): array
    {
        return [
            'name' => 'Sintetico Prueba', 'father_last_name' => 'Prueba', 'mother_last_name' => 'Prueba',
            'phone' => '5550000000', 'crm_status' => 'Nuevo', 'owner_id' => 1, 'colony_id' => 1,
            'nif_pasaport' => 'XAXX010101000',
        ];
    }

    public function test_alta_con_fallo_interno_devuelve_422_con_mensaje(): void
    {
        Event::listen(ProspectRegistered::class, fn () => throw new \RuntimeException('falla sintetica'));

        $this->postJson('/crm/add', $this->datos())
            ->assertStatus(422)
            ->assertJsonPath('message', 'falla sintetica');
    }

    public function test_edicion_con_fallo_interno_devuelve_422_con_mensaje(): void
    {
        $crm = $this->prospecto();

        $this->postJson('/crm/update/' . $crm, $this->datos())
            ->assertStatus(422)
            ->assertJsonPath('message', 'falla sintetica');
    }

    public function test_sin_json_sigue_redirigiendo_con_error(): void
    {
        $crm = $this->prospecto();

        $this->post('/crm/update/' . $crm, $this->datos())->assertRedirect();
        $this->assertStringContainsString('falla sintetica', (string) session('error'));
    }
}
