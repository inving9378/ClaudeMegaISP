<?php

namespace Tests\Feature\Finanzas;

use App\Models\GeneralAccountingCategory;
use App\Models\GeneralAccountingOperation;
use App\Models\GeneralAccountingType;
use App\Models\User;
use App\Modules\Addons\Finanzas\Controllers\GeneralAccounting\Operation\GeneralAccountingOperationController;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\CreatesApplication;

/**
 * Item #2007: rutas de Facturación (Finanzas) que estaban sin permiso registrado en
 * config/route_permission.php (el middleware las negaba a todo no-admin). Usa la config REAL.
 * Ejecutar: php artisan test tests/Feature/Finanzas/RutasFacturacionPermisoTest.php
 */
class RutasFacturacionPermisoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/finanzas/general-accounting';

    /** [uri (todas POST), permisos que la abren (basta uno)] */
    private const RUTAS = [
        ['/finanzas/invoices/edit-period/5', ['invoice_edit_invoice']],
        [self::BASE . '/income/destroy/5', ['finance_delete_general_accounting_income']],
        [self::BASE . '/expense/destroy/5', ['finance_delete_general_accounting_expense']],
        [self::BASE . '/operation/update/5', ['finance_edit_general_accounting_income', 'finance_edit_general_accounting_expense']],
        [self::BASE . '/category/add', ['finance_add_general_accounting_income', 'finance_add_general_accounting_expense']],
    ];

    /** Sin registrar: ningún permiso existente les corresponde; siguen solo para administradores. */
    private const SOLO_ADMIN = [
        ['GET', '/finanzas/correcciones-pendientes'],
        ['GET', '/finanzas/correcciones-pendientes/listar'],
        ['POST', '/finanzas/correcciones-pendientes/5/aprobar'],
        ['POST', '/finanzas/correcciones-pendientes/5/descartar'],
        ['POST', self::BASE . '/operation/destroy/5'],
    ];

    /** Permisos que cada perfil tiene en DEV (medidos el 2026-11-26) de entre los usados aquí. */
    private const PERFILES = [
        'ADMINISTRADOR_COMPLETO' => [
            'invoice_edit_invoice', 'finance_delete_general_accounting_expense',
            'finance_add_general_accounting_income', 'finance_add_general_accounting_expense',
            'finance_edit_general_accounting_income', 'finance_edit_general_accounting_expense',
        ],
        'mostrador' => [],
        'supervisor' => [],
        'vendedor' => [],
        'tecnico' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(Role $rol): User
    {
        $user = User::create([
            'name' => 'Prueba 2007',
            'login_user' => 'prueba_2007_' . uniqid(),
        ])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function usuarioConPermisos(array $permisos): User
    {
        $rol = Role::create(['name' => 'rol_prueba_2007_' . uniqid(), 'guard_name' => 'web']);
        foreach ($permisos as $permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }

        return $this->usuario($rol);
    }

    private function codigo(User $user, string $uri, string $metodo = 'POST'): int
    {
        $this->actingAs($user);
        $request = Request::create($uri, $metodo);
        $request->headers->set('Accept', 'application/json');

        return (new CheckRoutePermission())->handle($request, fn ($r) => response('OK', 200))->getStatusCode();
    }

    public function test_los_roles_de_administracion_siguen_entrando_a_todas(): void
    {
        foreach (['super-administrator', 'Super Administrador', 'Administrador', 'DESARROLLADOR'] as $nombre) {
            $user = $this->usuario(Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']));
            foreach (self::RUTAS as [$uri]) {
                $this->assertSame(200, $this->codigo($user, $uri), "$nombre $uri");
            }
            foreach (self::SOLO_ADMIN as [$metodo, $uri]) {
                $this->assertSame(200, $this->codigo($user, $uri, $metodo), "$nombre $metodo $uri");
            }
        }
    }

    public function test_cada_ruta_abre_con_su_permiso_y_sin_el_da_403(): void
    {
        $todos = array_values(array_unique(array_merge(...array_column(self::RUTAS, 1))));
        $sinNada = $this->usuarioConPermisos([]);

        foreach (self::RUTAS as [$uri, $permisos]) {
            foreach ($permisos as $permiso) {
                $this->assertSame(200, $this->codigo($this->usuarioConPermisos([$permiso]), $uri), "$permiso $uri");
            }
            $this->assertSame(403, $this->codigo($sinNada, $uri), "sin permisos $uri");
            // Tiene todos los demás permisos de la tabla (y los de lectura), menos los que abren esta ruta.
            $otros = array_merge(array_diff($todos, $permisos), ['finance_view_general_accounting']);
            $this->assertSame(403, $this->codigo($this->usuarioConPermisos(array_values($otros)), $uri), "otros $uri");
        }
    }

    public function test_perfiles_operativos(): void
    {
        foreach (self::PERFILES as $perfil => $tiene) {
            $user = $this->usuarioConPermisos($tiene);
            foreach (self::RUTAS as [$uri, $permisos]) {
                $esperado = array_intersect($permisos, $tiene) ? 200 : 403;
                $this->assertSame($esperado, $this->codigo($user, $uri), "$perfil $uri");
            }
        }
    }

    public function test_correcciones_y_borrado_de_operacion_siguen_solo_para_administradores(): void
    {
        $user = $this->usuarioConPermisos(self::PERFILES['ADMINISTRADOR_COMPLETO']);

        foreach (self::SOLO_ADMIN as [$metodo, $uri]) {
            $this->assertSame(403, $this->codigo($user, $uri, $metodo), "$metodo $uri");
        }
    }

    private function operacion(string $tipo): GeneralAccountingOperation
    {
        $categoria = GeneralAccountingCategory::create([
            'name' => 'Prueba 2007 ' . uniqid(),
            'type_id' => GeneralAccountingType::where('type', $tipo)->firstOrFail()->id,
        ]);

        return GeneralAccountingOperation::create([
            'general_accounting_category_id' => $categoria->id,
            'amount' => 10,
            'description' => 'Prueba 2007',
            'operation_date' => now()->toDateString(),
        ]);
    }

    public function test_editar_operacion_exige_el_permiso_de_su_tipo(): void
    {
        $metodo = new ReflectionMethod(GeneralAccountingOperationController::class, 'exigirPermisoDeEdicionDelTipo');
        $metodo->setAccessible(true);
        $controller = app(GeneralAccountingOperationController::class);

        foreach (['income' => 'expense', 'expense' => 'income'] as $tipo => $otro) {
            $operacion = $this->operacion($tipo);

            $this->actingAs($this->usuarioConPermisos(["finance_edit_general_accounting_$tipo"]));
            $metodo->invoke($controller, $operacion);

            $this->actingAs($this->usuario(Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web'])));
            $metodo->invoke($controller, $operacion);

            $ajeno = $this->usuarioConPermisos(["finance_edit_general_accounting_$otro"]);
            $this->actingAs($ajeno);
            try {
                $metodo->invoke($controller, $operacion);
                $this->fail("El permiso de $otro no debe editar una operación de $tipo");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            // Por la ruta real: pasa el middleware y lo frena el controller, sin cambiar el registro.
            $this->actingAs($ajeno)
                ->postJson(self::BASE . "/operation/update/{$operacion->id}", ['amount' => 99])
                ->assertStatus(403);
            $this->assertEquals(10, $operacion->fresh()->amount);
        }
    }
}
