<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4386: POST /vendedores/{id}/update (Vendors\SellerController::update) con un usuario que SÍ
 * tiene permiso: cambia estado y tipo del vendedor y deja lo demás igual. Parte 1 (solo con
 * permiso); el caso sin permiso y la validación límite van en la parte 2.
 * Datos sintéticos en megaisp_test; DatabaseTransactions: nada queda escrito.
 */
class ActualizarEstadoTipoVendedorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $actor;

    private int $vendedorId;

    private int $estadoActivo;

    private int $estadoInactivo;

    private int $tipoA;

    private int $tipoB;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $ahora = ['created_at' => now(), 'updated_at' => now()];
        $this->estadoActivo = DB::table('seller_status')->insertGetId(['name' => 'Activo prueba 4386'] + $ahora);
        $this->estadoInactivo = DB::table('seller_status')->insertGetId(['name' => 'Inactivo prueba 4386'] + $ahora);
        $this->tipoA = DB::table('seller_types')->insertGetId(['name' => 'Tipo A prueba 4386'] + $ahora);
        $this->tipoB = DB::table('seller_types')->insertGetId(['name' => 'Tipo B prueba 4386'] + $ahora);

        $this->actor = $this->persona('actor', 'super-administrator');
        $this->vendedorId = DB::table('sellers')->insertGetId([
            'user_id' => $this->persona('vendedor', 'Vendedor')->id,
            'status_id' => $this->estadoActivo,
            'type_id' => $this->tipoA,
        ] + $ahora);
    }

    private function persona(string $sufijo, string $rol): User
    {
        $user = User::create([
            'name' => 'Prueba Actualizar ' . $sufijo,
            'login_user' => 'prueba_act_' . $sufijo . '_' . uniqid(),
            'estado' => 'activo',
        ])->fresh();
        $user->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));

        return $user;
    }

    private function actualizar(array $datos)
    {
        return $this->actingAs($this->actor)->postJson("/vendedores/{$this->vendedorId}/update", $datos);
    }

    public function test_con_permiso_cambia_estado_y_tipo(): void
    {
        $this->actualizar(['status_id' => $this->estadoInactivo, 'type_id' => $this->tipoB])
            ->assertOk()
            ->assertJson(['status' => 200, 'message' => 'Vendedor actualizado correctamente']);

        $fila = DB::table('sellers')->where('id', $this->vendedorId)->first();
        $this->assertSame($this->estadoInactivo, (int) $fila->status_id);
        $this->assertSame($this->tipoB, (int) $fila->type_id);
    }

    public function test_no_cambia_al_usuario_dueno_del_vendedor(): void
    {
        $userId = DB::table('sellers')->where('id', $this->vendedorId)->value('user_id');

        $this->actualizar(['status_id' => $this->estadoInactivo, 'type_id' => $this->tipoB])->assertOk();

        $this->assertSame((int) $userId, (int) DB::table('sellers')->where('id', $this->vendedorId)->value('user_id'));
    }

    public function test_actualizar_con_los_mismos_valores_es_idempotente(): void
    {
        $this->actualizar(['status_id' => $this->estadoActivo, 'type_id' => $this->tipoA])->assertOk();

        $fila = DB::table('sellers')->where('id', $this->vendedorId)->first();
        $this->assertSame($this->estadoActivo, (int) $fila->status_id);
        $this->assertSame($this->tipoA, (int) $fila->type_id);
    }

    public function test_sin_permiso_recibe_403_y_no_cambia_nada(): void
    {
        $sinPermiso = $this->persona('sinpermiso', 'Rol prueba 4387 sin permisos');

        $this->actingAs($sinPermiso)
            ->postJson("/vendedores/{$this->vendedorId}/update", ['status_id' => $this->estadoInactivo, 'type_id' => $this->tipoB])
            ->assertStatus(403);

        $fila = DB::table('sellers')->where('id', $this->vendedorId)->first();
        $this->assertSame($this->estadoActivo, (int) $fila->status_id);
        $this->assertSame($this->tipoA, (int) $fila->type_id);
    }
}
