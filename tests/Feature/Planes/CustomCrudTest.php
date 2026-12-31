<?php

namespace Tests\Feature\Planes;

use App\Models\Custom;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #3680 — Pruebas del CRUD de planes Custom (CustomController, rutas /custom/*).
 *
 * Sin RefreshDatabase: cada prueba va dentro de una transacción que se deshace; los datos son inventados.
 * El permiso del personal sin rol de administrador se prueba con un usuario de prueba con permisos directos.
 */
class CustomCrudTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('customs')) {
            $this->markTestSkipped('La base de pruebas no tiene la tabla customs.');
        }
        DB::beginTransaction();
        app()['cache']->forget('spatie.permission.cache');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function usuario(string $sufijo, array $permisos = [], bool $admin = false): User
    {
        $u = new User();
        $u->forceFill([
            'name' => 'Prueba 3680 ' . $sufijo, 'login_user' => 'prueba.3680.' . $sufijo,
            'email' => 'prueba.3680.' . $sufijo . '@ejemplo.test', 'password' => base64_encode('x'),
        ])->save();
        if ($admin) {
            $u->assignRole('super-administrator');
        }
        foreach ($permisos as $p) {
            Permission::findOrCreate($p, 'web');
            $u->givePermissionTo($p);
        }
        app()['cache']->forget('spatie.permission.cache');

        return $u;
    }

    private function plan(string $titulo = 'Prueba Custom 3680'): Custom
    {
        return Custom::create([
            'title' => $titulo, 'service_name' => $titulo, 'price' => '199.99', 'tax_include' => 1, 'tax' => 16,
            'priority' => '1', 'prepaid_period' => 'Mensual',
        ]);
    }

    private function datosAlta(array $extra = []): array
    {
        return array_merge([
            'title' => 'Prueba Custom 3680', 'service_name' => 'Servicio prueba 3680', 'price' => '499.9999',
            'tax_include' => 1, 'tax' => 16, 'types_of_billing' => [1], 'prepaid_period' => 'Mensual', 'priority' => '1',
        ], $extra);
    }

    public function test_alta_valida_crea_el_plan_y_trunca_el_precio_sin_redondear(): void
    {
        $r = $this->actingAs($this->usuario('alta', [], true))->postJson('/custom/add', $this->datosAlta());

        $r->assertSuccessful();
        $plan = Custom::where('title', 'Prueba Custom 3680')->first();
        $this->assertNotNull($plan);
        $this->assertSame('499.99', (string) $plan->price, '499.9999 se trunca a 499.99, no se redondea a 500');
    }

    public function test_alta_sin_campos_obligatorios_responde_422_y_no_crea_nada(): void
    {
        $antes = Custom::count();
        $r = $this->actingAs($this->usuario('alta-mala', [], true))->postJson('/custom/add', ['title' => 'Solo titulo 3680']);

        $r->assertStatus(422)->assertJsonValidationErrors(['service_name', 'price', 'tax_include', 'tax', 'prepaid_period', 'priority']);
        $this->assertSame($antes, Custom::count());
    }

    public function test_alta_con_periodo_diario_exige_amount_days(): void
    {
        $r = $this->actingAs($this->usuario('diario', [], true))
            ->postJson('/custom/add', $this->datosAlta(['prepaid_period' => 'Diario']));

        $r->assertStatus(422)->assertJsonValidationErrors(['amount_days']);
    }

    public function test_edicion_actualiza_el_plan_y_trunca_el_precio(): void
    {
        $plan = $this->plan();
        $r = $this->actingAs($this->usuario('edit', [], true))->postJson('/custom/update/' . $plan->id, $this->datosAlta([
            'title' => 'Prueba Custom 3680 editado', 'price' => '250.559', 'promotion_enable' => 0,
        ]));

        $r->assertSuccessful();
        $plan->refresh();
        $this->assertSame('Prueba Custom 3680 editado', $plan->title);
        $this->assertSame('250.55', (string) $plan->price);
    }

    public function test_edicion_invalida_responde_422_y_no_cambia_el_plan(): void
    {
        $plan = $this->plan();
        $r = $this->actingAs($this->usuario('edit-mala', [], true))->postJson('/custom/update/' . $plan->id, ['title' => '']);

        $r->assertStatus(422);
        $this->assertSame('Prueba Custom 3680', $plan->fresh()->title);
    }

    public function test_tabla_responde_para_quien_tiene_plan_view_custom(): void
    {
        $this->plan('Prueba Custom 3680 tabla');
        $r = $this->actingAs($this->usuario('tabla', ['plan_view_custom']))->post('/custom/table', ['draw' => 1, 'start' => 0, 'length' => 10]);

        $r->assertSuccessful();
    }

    public function test_baja_con_administrador_elimina_el_plan(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->usuario('baja', [], true))->post('/custom/destroy/' . $plan->id)->assertRedirect();

        $this->assertNull(Custom::find($plan->id));
    }

    public function test_baja_de_un_id_inexistente_responde_404(): void
    {
        $this->actingAs($this->usuario('baja-404', [], true))->post('/custom/destroy/99999999')->assertNotFound();
    }

    public function test_baja_sin_permiso_no_elimina_el_plan(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->usuario('sin-permiso', ['plan_view_custom']))->postJson('/custom/destroy/' . $plan->id)->assertForbidden();

        $this->assertNotNull(Custom::find($plan->id));
    }

    /**
     * Fija el mapeo ACTUAL de config/route_permission.php: `plan_delete_custom => ['/custom/destroy']` (sin `/{id}`),
     * así que la ruta real `/custom/destroy/{id}` NO queda cubierta por ese permiso (decisión #3680: solo prueba,
     * sin tocar el mapeo). Si alguien corrige el mapeo a `/custom/destroy/{id}`, esta prueba falla a propósito:
     * se invierte la aserción y queda como prueba de que el permiso sí abre la baja.
     */
    public function test_el_permiso_plan_delete_custom_hoy_no_cubre_la_ruta_destroy_con_id(): void
    {
        $this->assertSame(['/custom/destroy'], config('route_permission.plan_delete_custom'));

        $plan = $this->plan();
        $this->actingAs($this->usuario('con-permiso', ['plan_delete_custom']))->postJson('/custom/destroy/' . $plan->id)->assertForbidden();

        $this->assertNotNull(Custom::find($plan->id), 'con el mapeo actual el plan sigue ahí');
    }
}
