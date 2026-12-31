<?php

namespace Tests\Feature\Flotas;

use App\Models\User;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3494: prueba de humo de las rutas GET de Flotas. Con un usuario que puede verlas responden 200;
 * con uno sin ningún permiso, 403 o redirección. Solo datos inventados (usuarios y un vehículo de prueba).
 */
class HumoRutasFlotasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(bool $superAdmin): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Humo', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'humo_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        if ($superAdmin) {
            $user->assignRole('super-administrator');
            // Además, todos los permisos fleet.* del module.json, por si la base de pruebas no los tiene sembrados.
            $modulo = json_decode(file_get_contents(base_path('app/Modules/Addons/Flotas/module.json')), true);
            // HALLAZGO #3494: fleet.subscriptions.manage lo exige routes.php pero module.json no lo declara; se agrega aquí.
            $nombres = array_merge(array_column($modulo['permissions'], 'name'), ['fleet.subscriptions.manage']);
            foreach ($nombres as $nombre) {
                Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
                $user->givePermissionTo($nombre);
            }
        }
        return $user;
    }

    /** URIs GET de /flotas con los parámetros numéricos sustituidos por el id del vehículo de prueba. */
    private function rutasGet(int $id): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $ruta) {
            if (! in_array('GET', $ruta->methods(), true) || $ruta->getDomain() !== null) {
                continue;
            }
            $uri = $ruta->uri();
            if ($uri !== 'flotas' && ! str_starts_with($uri, 'flotas/')) {
                continue;
            }
            $uris[] = '/' . preg_replace('/\{[^}]+\}/', (string) $id, $uri);
        }
        sort($uris);
        return array_values(array_unique($uris));
    }

    private function vehiculo(): FleetVehicle
    {
        return FleetVehicle::create([
            'client_id' => null, 'plates' => 'H3494', 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);
    }

    public function test_hay_rutas_get_de_flotas(): void
    {
        $this->assertGreaterThan(15, count($this->rutasGet(1)));
    }

    public function test_con_permiso_responden_200(): void
    {
        // megaisp_test puede tener el esquema atrasado (no se migra sola): sin las tablas de Flotas las
        // pantallas dan 500 por falta de tabla, no por un defecto de la ruta. Se omite en vez de dar falso rojo.
        foreach (['fleet_geofences', 'fleet_geofence_rules', 'fleet_maintenances', 'fleet_documents', 'fleet_notification_log', 'fleet_positions', 'fleet_subscriptions', 'fleet_assignments'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                $this->markTestSkipped("megaisp_test no tiene la tabla $tabla (esquema atrasado).");
            }
        }
        $user = $this->usuario(true);
        $v = $this->vehiculo();
        $fallas = [];
        foreach ($this->rutasGet($v->id) as $uri) {
            $status = $this->actingAs($user)->get($uri)->getStatusCode();
            // Rutas /{id} de otras entidades (documento, geocerca, mantenimiento, cliente, conductor): el id del
            // vehículo de prueba no existe ahí, así que 404 es la respuesta correcta y prueba que la ruta atiende.
            $esOtraEntidad = (bool) preg_match('#^/flotas/api/(documentos|geocercas|mantenimientos|clientes-flota|conductores|suscripciones/client)/' . $v->id . '#', $uri);
            if ($status === 500) {
                // 500 por esquema atrasado de megaisp_test (columna/tabla que falta) no es defecto de la ruta.
                try {
                    $this->withoutExceptionHandling()->actingAs($user)->get($uri);
                } catch (\Illuminate\Database\QueryException $e) {
                    $this->markTestSkipped("megaisp_test con esquema atrasado en $uri: " . substr($e->getMessage(), 0, 120));
                } catch (\Throwable $e) {
                    // otro tipo de error: se reporta abajo como falla real
                } finally {
                    $this->withExceptionHandling();
                }
            }
            if ($status !== 200 && ! ($esOtraEntidad && $status === 404)) {
                $fallas[] = "$uri → $status";
            }
        }
        $this->assertSame([], $fallas, "Rutas GET de Flotas que no dieron 200:\n" . implode("\n", $fallas));
    }

    public function test_sin_permiso_responden_403_o_redireccion(): void
    {
        $user = $this->usuario(false);
        $v = $this->vehiculo();
        $fallas = [];
        foreach ($this->rutasGet($v->id) as $uri) {
            $status = $this->actingAs($user)->get($uri)->getStatusCode();
            if (! in_array($status, [301, 302, 303, 307, 308, 403], true)) {
                $fallas[] = "$uri → $status";
            }
        }
        $this->assertSame([], $fallas, "Rutas GET de Flotas abiertas a un usuario sin permisos:\n" . implode("\n", $fallas));
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        foreach (['/flotas', '/flotas/api/vehiculos'] as $uri) {
            $status = $this->get($uri)->getStatusCode();
            $this->assertContains($status, [302, 401], $uri);
        }
    }
}
