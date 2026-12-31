<?php

namespace Tests\Feature\Clientes;

use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientBillingPause;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3701: pausa de cobro (ClientBillingPauseController + BillingPauseService).
 * Clientes inventados creados aquí; la pausa programada se crea en la base de pruebas y se revierte.
 * Ejecutar: php artisan test tests/Feature/Clientes/PausaCobroClienteTest.php
 */
class PausaCobroClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::create(['name' => 'Prueba 3701', 'login_user' => 'prueba_3701_' . uniqid()])->fresh();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->admin->fresh());
    }

    private function cliente(string $estado = 'Activo'): Client
    {
        $u = $this->admin->id;
        $id = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
            'fecha_corte' => now()->addDays(5)->toDateString(),
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => 'Cliente Inventado 3701', 'estado' => $estado,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Client::findOrFail($id);
    }

    private function crear(Client $c, array $extra = [])
    {
        return $this->postJson("/cliente/billing/pause/crear/{$c->id}", $extra + ['tipo' => 'sin_cuota', 'meses' => 2]);
    }

    public function test_estado_sin_pausa(): void
    {
        $c = $this->cliente();

        $this->getJson("/cliente/billing/pause/estado/{$c->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pausa_viva', null)
            ->assertJsonPath('elegibilidad.elegible', true);
    }

    public function test_crear_pausa_valida_queda_programada(): void
    {
        $c = $this->cliente();

        $this->crear($c)->assertOk()->assertJsonPath('success', true)->assertJsonPath('pausa.estado', 'programada');

        $this->getJson("/cliente/billing/pause/estado/{$c->id}")
            ->assertOk()
            ->assertJsonPath('pausa_viva.estado', 'programada')
            ->assertJsonPath('elegibilidad.elegible', false);
    }

    public function test_duracion_invalida_da_422(): void
    {
        $c = $this->cliente();

        $this->crear($c, ['meses' => 0])->assertStatus(422);
        $this->crear($c, ['meses' => 7])->assertStatus(422);
        $this->crear($c, ['tipo' => 'otro'])->assertStatus(422);
        // Válido para el controlador pero sobre el tope de sin_cuota (3): lo rechaza el servicio.
        $this->crear($c, ['meses' => 4])->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(0, ClientBillingPause::where('client_id', $c->id)->count());
    }

    public function test_cliente_no_activo_o_con_pausa_viva_da_422(): void
    {
        $this->crear($this->cliente('Suspendido'))->assertStatus(422);

        $c = $this->cliente();
        $this->crear($c)->assertOk();
        $this->crear($c)->assertStatus(422);
    }

    public function test_cancelar_pausa_programada(): void
    {
        $c = $this->cliente();
        $pausaId = $this->crear($c)->json('pausa.id');

        $this->postJson("/cliente/billing/pause/cancelar/{$c->id}/{$pausaId}")
            ->assertOk()
            ->assertJsonPath('pausa.estado', 'cancelada');

        $this->getJson("/cliente/billing/pause/estado/{$c->id}")->assertJsonPath('pausa_viva', null);
        // Ya cancelada: no se puede cancelar de nuevo.
        $this->postJson("/cliente/billing/pause/cancelar/{$c->id}/{$pausaId}")->assertStatus(422);
    }

    public function test_reanudar_solo_si_esta_en_curso(): void
    {
        $c = $this->cliente();
        $pausaId = $this->crear($c)->json('pausa.id');

        // Programada (aún no inicia): reanudar se rechaza.
        $this->postJson("/cliente/billing/pause/reanudar/{$c->id}/{$pausaId}")->assertStatus(422);

        // En curso: reanudar cambia el estado.
        DB::table('client_billing_pauses')->where('id', $pausaId)->update(['estado' => 'en_curso']);
        $this->postJson("/cliente/billing/pause/reanudar/{$c->id}/{$pausaId}")
            ->assertOk()
            ->assertJsonPath('pausa.estado', 'reanudada_anticipada');
    }

    public function test_un_cliente_ajeno_no_se_ve_afectado(): void
    {
        $a = $this->cliente();
        $b = $this->cliente();
        $pausaId = $this->crear($a)->json('pausa.id');

        // Anti-IDOR: la pausa de A no se alcanza por la URL de B.
        $this->postJson("/cliente/billing/pause/cancelar/{$b->id}/{$pausaId}")->assertNotFound();
        $this->postJson("/cliente/billing/pause/reanudar/{$b->id}/{$pausaId}")->assertNotFound();
        $this->assertSame('programada', ClientBillingPause::find($pausaId)->estado);

        $this->getJson("/cliente/billing/pause/estado/{$b->id}")
            ->assertOk()
            ->assertJsonPath('pausa_viva', null)
            ->assertJsonPath('elegibilidad.elegible', true);
    }
}
