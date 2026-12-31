<?php

namespace Tests\Feature\Planes;

use App\Models\Custom;
use App\Models\User;
use App\Modules\Addons\Planes\Services\HistorialPrecioPlan;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/** #3697 — Historial de cambios de precio de planes (activity_log, log_name='planes'). Datos inventados, transacción que se deshace. */
class PlanesHistorialPrecioTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('customs') || !Schema::hasTable('activity_log')) {
            $this->markTestSkipped('Faltan tablas en la base de pruebas.');
        }
        DB::beginTransaction();
        app()['cache']->forget('spatie.permission.cache');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): User
    {
        $u = new User();
        $u->forceFill([
            'name' => 'Prueba 3697', 'login_user' => 'prueba.3697', 'email' => 'prueba.3697@ejemplo.test', 'password' => base64_encode('x'),
        ])->save();
        $u->assignRole('super-administrator');
        app()['cache']->forget('spatie.permission.cache');

        return $u;
    }

    private function plan(): Custom
    {
        return Custom::create([
            'title' => 'Prueba Custom 3697', 'service_name' => 'Prueba 3697', 'price' => '199.99', 'tax_include' => 1, 'tax' => 16,
            'priority' => '1', 'prepaid_period' => 'Mensual',
        ]);
    }

    private function datos(string $precio): array
    {
        return [
            'title' => 'Prueba Custom 3697', 'service_name' => 'Prueba 3697', 'price' => $precio, 'tax_include' => 1, 'tax' => 16,
            'types_of_billing' => [1], 'prepaid_period' => 'Mensual', 'priority' => '1', 'promotion_enable' => 0,
        ];
    }

    public function test_cambiar_el_precio_registra_anterior_y_nuevo_y_la_ficha_lo_muestra(): void
    {
        $plan = $this->plan();
        $u = $this->admin();
        $this->actingAs($u)->postJson('/custom/update/' . $plan->id, $this->datos('250.559'))->assertSuccessful();

        $c = HistorialPrecioPlan::ultimos($plan);
        $this->assertCount(1, $c);
        $this->assertSame('199.99', $c[0]['anterior']);
        $this->assertSame('250.55', $c[0]['nuevo']);
        $this->assertSame('Prueba 3697', $c[0]['usuario']);

        $this->actingAs($u)->get('/custom/editar/' . $plan->id)->assertSee('Últimos cambios de precio', false)->assertSee('250.55', false);
    }

    public function test_guardar_sin_cambiar_el_precio_no_registra_nada(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->admin())->postJson('/custom/update/' . $plan->id, $this->datos('199.99'))->assertSuccessful();

        $this->assertCount(0, HistorialPrecioPlan::ultimos($plan));
    }
}
