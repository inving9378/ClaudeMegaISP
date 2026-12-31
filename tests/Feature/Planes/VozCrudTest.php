<?php

namespace Tests\Feature\Planes;

use App\Models\Voise;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #4046 (fase 1 de #3678) — Pruebas del CRUD de planes de Voz (VozController, rutas /voz/*), solo alta y edición.
 *
 * Sin RefreshDatabase: cada prueba va dentro de una transacción que se deshace; los datos son inventados.
 * El permiso del personal sin rol de administrador se prueba con un usuario de prueba con permisos directos.
 */
class VozCrudTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('voises')) {
            $this->markTestSkipped('La base de pruebas no tiene la tabla voises.');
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
            'name' => 'Prueba 4046 ' . $sufijo, 'login_user' => 'prueba.4046.' . $sufijo,
            'email' => 'prueba.4046.' . $sufijo . '@ejemplo.test', 'password' => base64_encode('x'),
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

    private function plan(string $titulo = 'Prueba Voz 4046'): Voise
    {
        return Voise::create([
            'title' => $titulo, 'service_name' => $titulo, 'price' => '199.99', 'tax_include' => 1, 'tax' => 16,
            'priority' => '1', 'prepaid_period' => 'Mensual', 'type' => 'VoIP',
        ]);
    }

    private function datosAlta(array $extra = []): array
    {
        return array_merge([
            'title' => 'Prueba Voz 4046', 'service_name' => 'Servicio prueba 4046', 'price' => '499.9999',
            'tax_include' => 1, 'tax' => 16, 'type' => 'VoIP', 'types_of_billing' => [1], 'prepaid_period' => 'Mensual', 'priority' => '1',
        ], $extra);
    }

    public function test_alta_valida_crea_el_plan_y_trunca_el_precio_sin_redondear(): void
    {
        $r = $this->actingAs($this->usuario('alta', [], true))->postJson('/voz/add', $this->datosAlta());

        $r->assertSuccessful();
        $plan = Voise::where('title', 'Prueba Voz 4046')->first();
        $this->assertNotNull($plan);
        $this->assertSame('499.99', (string) $plan->price, '499.9999 se trunca a 499.99, no se redondea a 500');
    }

    public function test_alta_sin_campos_obligatorios_responde_422_y_no_crea_nada(): void
    {
        $antes = Voise::count();
        $r = $this->actingAs($this->usuario('alta-mala', [], true))->postJson('/voz/add', ['title' => 'Solo titulo 4046']);

        $r->assertStatus(422)->assertJsonValidationErrors(['service_name', 'price', 'type', 'tax_include', 'tax', 'types_of_billing', 'prepaid_period', 'priority']);
        $this->assertSame($antes, Voise::count());
    }

    public function test_alta_con_periodo_diario_exige_amount_days(): void
    {
        $r = $this->actingAs($this->usuario('diario', [], true))
            ->postJson('/voz/add', $this->datosAlta(['prepaid_period' => 'Diario']));

        $r->assertStatus(422)->assertJsonValidationErrors(['amount_days']);
    }

    /**
     * VozController::update busca el módulo por ucfirst('voz') = 'Voz', pero el catálogo trae 'Voise' (Module::PLAN_VOZ_MODULE_NAME):
     * sin fila 'Voz' la edición revienta con 500. Se crea aquí (se deshace con la transacción) para probar el resto del flujo.
     */
    private function moduloVoz(): void
    {
        if (!DB::table('modules')->where('name', 'Voz')->exists()) {
            $m = new \App\Models\Module();
            $m->forceFill(['name' => 'Voz'])->save();
        }
    }

    public function test_edicion_actualiza_el_plan_y_trunca_el_precio(): void
    {
        $this->moduloVoz();
        $plan = $this->plan();
        $r = $this->actingAs($this->usuario('edit', [], true))->postJson('/voz/update/' . $plan->id, $this->datosAlta([
            'title' => 'Prueba Voz 4046 editado', 'price' => '250.559', 'promotion_enable' => 0,
        ]));

        $r->assertSuccessful();
        $plan->refresh();
        $this->assertSame('Prueba Voz 4046 editado', $plan->title);
        $this->assertSame('250.55', (string) $plan->price);
    }

    public function test_edicion_invalida_responde_422_y_no_cambia_el_plan(): void
    {
        $this->moduloVoz();
        $plan = $this->plan();
        $r = $this->actingAs($this->usuario('edit-mala', [], true))->postJson('/voz/update/' . $plan->id, ['title' => '']);

        $r->assertStatus(422);
        $this->assertSame('Prueba Voz 4046', $plan->fresh()->title);
    }

    public function test_tabla_responde_para_quien_tiene_plan_view_voz(): void
    {
        $this->plan('Prueba Voz 4047 tabla');
        $r = $this->actingAs($this->usuario('tabla', ['plan_view_voz']))->post('/voz/table', ['draw' => 1, 'start' => 0, 'length' => 10]);

        $r->assertSuccessful();
    }

    public function test_tabla_sin_permiso_responde_403(): void
    {
        $this->actingAs($this->usuario('tabla-sin', ['plan_view_custom']))
            ->postJson('/voz/table', ['draw' => 1, 'start' => 0, 'length' => 10])->assertForbidden();
    }

    public function test_baja_con_administrador_elimina_el_plan(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->usuario('baja', [], true))->post('/voz/destroy/' . $plan->id)->assertRedirect();

        $this->assertNull(Voise::find($plan->id));
    }

    public function test_baja_de_un_id_inexistente_responde_404(): void
    {
        $this->actingAs($this->usuario('baja-404', [], true))->post('/voz/destroy/99999999')->assertNotFound();
    }

    public function test_baja_sin_permiso_no_elimina_el_plan(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->usuario('sin-permiso', ['plan_view_voz']))->postJson('/voz/destroy/' . $plan->id)->assertForbidden();

        $this->assertNotNull(Voise::find($plan->id));
    }

    public function test_el_permiso_plan_delete_voz_si_abre_la_baja(): void
    {
        $this->assertSame(['/voz/destroy/{id}'], config('route_permission.plan_delete_voz'));

        $plan = $this->plan();
        $this->actingAs($this->usuario('con-permiso', ['plan_delete_voz']))->post('/voz/destroy/' . $plan->id)->assertRedirect();

        $this->assertNull(Voise::find($plan->id));
    }
}
