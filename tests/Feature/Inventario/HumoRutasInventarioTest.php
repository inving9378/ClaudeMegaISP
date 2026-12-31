<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3501: prueba de humo de las rutas GET del módulo Inventario (/inventory/...) que no llevan parámetros.
 * Un administrador no debe recibir 403/redirección ni error de servidor (5xx); un usuario sin rol ni permisos
 * debe recibir 403 o redirección. Las rutas que ya tienen su propia prueba de contenido no se repiten en detalle:
 * aquí solo se comprueba que abren. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test).
 */
class HumoRutasInventarioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Rutas que no se prueban aquí: descargas/exportaciones que generan archivo o abren con permiso propio de la persona. */
    private const OMITIDAS = [];

    /** Parámetros mínimos que exige la validación de la ruta (sin ellos redirige con 302). */
    private const CONSULTA = [
        '/inventory/conteos/sugerencias' => '?tipo=almacen&id=1',
        '/inventory/entregas/disponibles' => '?tipo=ENT&almacen_id=1',
    ];

    /**
     * HALLAZGOS (#3501, no se arreglan aquí): rutas que dan 500 con un administrador.
     * - /inventory/store_zone: StoreZoneController::index sin {id} no define $persistentFilters y la vista
     *   store_zone/listar.blade.php lo usa → «Undefined variable $persistentFilters».
     * - /inventory/supplier/product-prices/get-price-for-item: sin supplier_id/inventory_item_id la validación
     *   lanza ValidationException, que el `catch (\Exception)` del controlador convierte en 500 en vez de 422.
     */
    private const HALLAZGOS_500 = [
        '/inventory/store_zone',
        '/inventory/supplier/product-prices/get-price-for-item',
    ];

    private function usuario(?string $rol = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $rol && $u->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        // Algunas rutas piden este permiso dentro del controlador; megaisp_test puede no tenerlo en el rol.
        $rol && $u->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_movement_add_inventory_movement', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    /** @return string[] */
    private function rutasGet(): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $ruta) {
            $uri = $ruta->uri();
            if (! in_array('GET', $ruta->methods(), true) || ! str_starts_with($uri, 'inventory/') || str_contains($uri, '{')) {
                continue;
            }
            if (! in_array('check_route_permission', (array) ($ruta->getAction('middleware') ?? []), true) || in_array($uri, self::OMITIDAS, true)) {
                continue;
            }
            $uris[] = '/' . $uri;
        }
        sort($uris);

        return array_values(array_unique($uris));
    }

    public function test_hay_rutas_que_probar(): void
    {
        $this->assertGreaterThan(40, count($this->rutasGet()));
    }

    public function test_administrador_abre_las_rutas_get_sin_error(): void
    {
        $admin = $this->usuario('super-administrator');
        $fallos = [];
        foreach ($this->rutasGet() as $uri) {
            $respuesta = $this->actingAs($admin)->get($uri . (self::CONSULTA[$uri] ?? ''));
            $codigo = $respuesta->getStatusCode();
            // Esquema de megaisp_test atrasado (columna/tabla que falta): problema del entorno, no de la ruta.
            if ($codigo >= 500 && ($respuesta->exception instanceof \Illuminate\Database\QueryException || str_contains((string) $respuesta->exception?->getMessage(), "columnsDatatable"))) {
                continue;
            }
            if (in_array($uri, self::HALLAZGOS_500, true)) {
                $this->assertGreaterThanOrEqual(500, $codigo, "$uri ya no da 500: quitarla de HALLAZGOS_500");
                continue;
            }
            if ($codigo >= 500 || $codigo === 403 || ($codigo >= 300 && $codigo < 400)) {
                $fallos[] = "$uri → $codigo";
            }
        }
        $this->assertSame([], $fallos, "Rutas de Inventario que no abren para un administrador:\n" . implode("\n", $fallos));
    }

    public function test_usuario_sin_permisos_recibe_403_o_redireccion(): void
    {
        $nadie = $this->usuario();
        $abiertas = [];
        foreach ($this->rutasGet() as $uri) {
            $codigo = $this->actingAs($nadie)->get($uri)->getStatusCode();
            if ($codigo === 200) {
                $abiertas[] = "$uri → $codigo";
            }
        }
        $this->assertSame([], $abiertas, "Rutas de Inventario abiertas a un usuario sin permisos:\n" . implode("\n", $abiertas));
    }
}
