<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Activar / desactivar MegaFamilia desde /portal/servicios (plan Demo, sin cobro).
 * Datos inventados; rollback por transacción.
 */
class MegaFamiliaActivacionTest extends PortalTestCase
{
    private function planPrueba(): int
    {
        return DB::table('parental_plans')->min('id') ?? DB::table('parental_plans')->insertGetId([
            'name' => 'Plan prueba', 'slug' => 'plan-prueba-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Cliente del portal con su cuenta `users` (mismo login_user, sin roles). */
    private function clienteConUsuario(): array
    {
        $this->usuarioBase();
        $login = 'tmf' . uniqid();
        $cmi = $this->crearClientePortal(['user' => $login]);
        $userId = DB::table('users')->insertGetId([
            'name'       => 'Prueba ' . $login,
            'login_user' => $login,
            'email'      => $login . '@example.test',
            'password'   => 'x',
            'client_id'  => $cmi->client_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$cmi, $userId];
    }

    /** La base de pruebas puede no traer usuarios: crearClientePortal necesita uno (FK). */
    private function usuarioBase(): void
    {
        if (DB::table('users')->exists()) {
            return;
        }
        DB::table('users')->insert([
            'name' => 'Base prueba', 'login_user' => 'base' . uniqid(),
            'email' => 'base' . uniqid() . '@example.test', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function cuentas(int $userId)
    {
        return DB::table('parental_accounts')->where('user_id', $userId);
    }

    public function test_activar_crea_una_cuenta_activa_y_no_duplica(): void
    {
        $this->planPrueba();
        [$cmi, $userId] = $this->clienteConUsuario();
        $this->actingAs($cmi, 'cliente');

        $this->post('/portal/servicios/megafamilia/activar')->assertStatus(302);
        $this->assertSame(1, $this->cuentas($userId)->count());
        $cuenta = $this->cuentas($userId)->first();
        $this->assertSame('active', $cuenta->status);
        $this->assertSame((int) $cmi->client_id, (int) $cuenta->client_isp_id);

        $this->post('/portal/servicios/megafamilia/activar')->assertStatus(302);
        $this->assertSame(1, $this->cuentas($userId)->count());
    }

    public function test_desactivar_suspende_sin_borrar_y_reactivar_la_vuelve_activa(): void
    {
        $this->planPrueba();
        [$cmi, $userId] = $this->clienteConUsuario();
        $this->actingAs($cmi, 'cliente');

        $this->post('/portal/servicios/megafamilia/activar');
        $antes = $this->cuentas($userId)->first();

        $this->post('/portal/servicios/megafamilia/desactivar')->assertStatus(302);
        $susp = $this->cuentas($userId)->first();
        $this->assertSame('suspended', $susp->status);
        $this->assertSame($antes->id, $susp->id);
        $this->assertSame($antes->client_isp_id, $susp->client_isp_id);
        $this->assertSame($antes->plan_id, $susp->plan_id);

        $this->post('/portal/servicios/megafamilia/activar')->assertStatus(302);
        $this->assertSame(1, $this->cuentas($userId)->count());
        $this->assertSame('active', $this->cuentas($userId)->value('status'));
        $this->assertSame($antes->id, $this->cuentas($userId)->value('id'));
    }

    public function test_cliente_sin_users_regresa_con_errores_y_deja_log(): void
    {
        $this->usuarioBase();
        $cmi = $this->crearClientePortal(['user' => 'sinusers' . uniqid()]);
        $cuentasAntes = DB::table('parental_accounts')->count();
        $this->actingAs($cmi, 'cliente');

        $this->post('/portal/servicios/megafamilia/activar')
            ->assertStatus(302)
            ->assertSessionHasErrors('error');

        $this->assertSame($cuentasAntes, DB::table('parental_accounts')->count());
        $this->assertSame(1, DB::table('client_logs')
            ->where('client_id', $cmi->client_id)
            ->where('description', 'like', '%MegaFamilia: no se encontró users.id%')->count());
    }

    public function test_activar_y_desactivar_no_tocan_al_cliente_b(): void
    {
        $this->planPrueba();
        [$cmiA] = $this->clienteConUsuario();
        [, $userB] = $this->clienteConUsuario();
        $this->actingAs($cmiA, 'cliente');

        $this->post('/portal/servicios/megafamilia/activar');
        $this->post('/portal/servicios/megafamilia/desactivar');

        $this->assertSame(0, $this->cuentas($userB)->count());
    }
}
