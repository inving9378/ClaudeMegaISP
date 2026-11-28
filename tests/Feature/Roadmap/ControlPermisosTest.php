<?php

namespace Tests\Feature\Roadmap;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #2199 — permisos de Control de desarrollo: solo super-administrator y DESARROLLADOR, de forma aditiva. */
class ControlPermisosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERMISOS = ['roadmap.control.view', 'roadmap.control.tecnico', 'roadmap.control.inventario'];

    private const CON_ACCESO = ['super-administrator', 'DESARROLLADOR'];

    protected function tearDown(): void
    {
        parent::tearDown();
        // La transacción ya se deshizo; la caché de permisos no puede quedarse con lo de la prueba.
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function migracion(): object
    {
        return require base_path(
            'app/Modules/Addons/Roadmap/migrations/2026_11_27_150300_create_roadmap_control_permissions.php'
        );
    }

    private function rolesCon(string $permiso): array
    {
        return Permission::where('name', $permiso)->where('guard_name', 'web')->firstOrFail()
            ->roles()->pluck('name')->all();
    }

    public function test_solo_los_roles_de_acceso_total_los_reciben_sin_perder_los_suyos(): void
    {
        $roles = array_map(
            fn ($n) => Role::firstOrCreate(['name' => $n, 'guard_name' => 'web']),
            self::CON_ACCESO
        );
        $otro = Role::firstOrCreate(['name' => 'Rol de prueba control', 'guard_name' => 'web']);
        $previo = Permission::firstOrCreate(['name' => 'prueba.control.previo', 'guard_name' => 'web']);
        foreach ($roles as $rol) {
            $rol->givePermissionTo($previo);
        }
        $this->migracion()->down();

        $this->migracion()->up();
        $this->migracion()->up();

        foreach (self::PERMISOS as $permiso) {
            $this->assertEqualsCanonicalizing(self::CON_ACCESO, $this->rolesCon($permiso), $permiso);
            $this->assertSame(1, Permission::where('name', $permiso)->count());
        }
        $this->assertEqualsCanonicalizing(self::CON_ACCESO, $this->rolesCon($previo->name));
        $this->assertSame(0, $otro->permissions()->count());
    }

    public function test_el_rollback_quita_solo_los_tres_permisos(): void
    {
        $this->migracion()->up();
        $total = Permission::count();

        $this->migracion()->down();

        $this->assertSame($total - 3, Permission::count());
        $this->assertSame(0, Permission::whereIn('name', self::PERMISOS)->count());
    }

    public function test_el_manifiesto_y_las_rutas_los_declaran(): void
    {
        $manifiesto = json_decode(file_get_contents(base_path('app/Modules/Addons/Roadmap/module.json')), true);

        $this->assertSame([], array_diff(self::PERMISOS, array_column($manifiesto['permissions'], 'name')));
        foreach (self::PERMISOS as $permiso) {
            // Las llaves llevan puntos: config('route_permission.x.y') los leería como niveles.
            $this->assertNotEmpty(config('route_permission')[$permiso] ?? [], $permiso);
        }
    }

    public function test_el_reparto_automatico_no_los_abre_a_otros_roles(): void
    {
        $this->assertFalse((bool) config('permission_sync.auto_grant_view_base_roles'));
    }
}
