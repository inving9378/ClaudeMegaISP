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
 * #2126: las rutas de prospectos revisan dueño en el controlador. Se salta check_route_permission
 * a propósito (con UNIFICACION_VENDEDORES_I3 apagado solo dejaría pasar a administración).
 * Datos sintéticos en megaisp_test; DatabaseTransactions: nada queda escrito.
 * Ejecutar: php artisan test tests/Feature/Vendedores/ProspectosDuenoTest.php
 */
class ProspectosDuenoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const DESDE = '2001-01-01';

    private const HASTA = '2001-01-31';

    private User $vendedor;

    private User $otro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->vendedor = $this->persona('Vendedor');
        $this->otro = $this->persona('Vendedor');
        $this->prospecto($this->vendedor, 'Nuevo');
        $this->prospecto($this->otro, 'Nuevo');
        $this->prospecto($this->otro, 'Ganado');
    }

    private function persona(string $rol): User
    {
        $user = User::forceCreate([
            'name' => 'Prueba dueño prospectos',
            'login_user' => 'prueba_dueno_' . uniqid(),
            'estado' => 'activo',
        ]);
        $user->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));

        return $user->fresh();
    }

    private function prospecto(User $dueno, string $estatus): void
    {
        $crm = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        DB::table('crm_main_information')->insert(['crm_id' => $crm, 'name' => 'Prospecto sintético']);
        DB::table('crm_lead_information')->insert([
            'crm_id' => $crm,
            'crm_status' => $estatus,
            'owner_id' => $dueno->id,
            'last_contacted' => '2001-01-15',
        ]);
    }

    private function duenos(string $uri): array
    {
        return collect($this->getJson($uri)->assertOk()->json())
            ->pluck('owner_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
    }

    private function totalPorEstatus(): int
    {
        return (int) collect($this->getJson('/vendedores/prospectos/statusProspects/' . self::DESDE . '/' . self::HASTA)
            ->assertOk()->json())->sum('total');
    }

    public function test_vendedor_lista_solo_los_suyos(): void
    {
        $this->actingAs($this->vendedor);

        $this->assertSame([$this->vendedor->id], $this->duenos('/vendedores/prospectos'));
    }

    public function test_vendedor_consulta_los_suyos_y_no_los_de_otro(): void
    {
        $this->actingAs($this->vendedor);

        $this->assertSame([$this->vendedor->id], $this->duenos("/vendedores/prospectos/{$this->vendedor->id}/getById"));
        $this->getJson("/vendedores/prospectos/{$this->otro->id}/getById")->assertForbidden();
        $this->getJson("/vendedores/prospectos/{$this->vendedor->id}abc/getById")->assertForbidden();
    }

    public function test_vendedor_cuenta_por_estatus_solo_los_suyos(): void
    {
        $this->actingAs($this->vendedor);

        $this->assertSame(1, $this->totalPorEstatus());
    }

    public function test_los_roles_de_administracion_ven_todo(): void
    {
        foreach (['super-administrator', 'DESARROLLADOR', 'Super Administrador', 'Administrador'] as $rol) {
            $this->actingAs($this->persona($rol));

            $duenos = $this->duenos('/vendedores/prospectos');
            $this->assertContains($this->vendedor->id, $duenos, $rol);
            $this->assertContains($this->otro->id, $duenos, $rol);
            $this->assertSame([$this->otro->id], $this->duenos("/vendedores/prospectos/{$this->otro->id}/getById"), $rol);
            $this->assertSame(3, $this->totalPorEstatus(), $rol);
        }
    }

    /** 22-dic: el menú Vendedores → Prospectos abría esta ruta en el navegador y mostraba el JSON crudo. */
    public function test_desde_el_menu_el_vendedor_va_a_la_pestana_prospectos_de_su_panel(): void
    {
        DB::table('sellers')->insert(['user_id' => $this->vendedor->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->vendedor);

        $this->get('/vendedores/prospectos')->assertRedirect(route('vendedores.showPanel') . '?tab=prospectos');
    }

    public function test_desde_el_menu_quien_no_tiene_ficha_de_vendedor_va_al_crm(): void
    {
        $this->actingAs($this->otro);
        $this->get('/vendedores/prospectos')->assertRedirect('/crm/listar');

        $this->actingAs($this->persona('DESARROLLADOR'));
        $this->get('/vendedores/prospectos')->assertRedirect('/crm/listar');
    }
}
