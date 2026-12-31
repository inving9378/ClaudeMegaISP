<?php

namespace Tests\Feature\Usuarios;

use App\Models\User;
use App\Modules\Core\Usuarios\Controllers\UserController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #4473 (patrón de las pruebas de consultas constantes de Inventario): el listado de usuarios del panel
 * (UserController::getAllUsers, /administracion/user/get-all-users) no debe hacer consultas por fila.
 * Se mide con 1 y con 30 usuarios. Solo pruebas, datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasUsuariosListadoTest extends TestCase
{
    use DatabaseTransactions;

    private function sembrarUsuarios(int $desde, int $hasta, Role $rol): void
    {
        for ($i = $desde; $i <= $hasta; $i++) {
            $u = User::create([
                'name' => "Prueba4473 $i", 'father_last_name' => 'Demo', 'mother_last_name' => 'Demo',
                'email' => "prueba4473-$i@example.invalid", 'login_user' => "prueba4473_$i",
                'password' => bcrypt('x-' . $i), 'estado' => 'activo',
            ]);
            $u->assignRole($rol);
        }
    }

    /** @return array{0:int,1:int} [filas devueltas, consultas] */
    private function medir(): array
    {
        $req = Request::create('/administracion/user/get-all-users', 'GET', ['search' => 'Prueba4473', 'rowsPerPage' => 100]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(UserController::class)->getAllUsers($req)->getData(true);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->ultimoLog = array_column($log, 'query');

        return [count($r['data']), count($log)];
    }

    private array $ultimoLog = [];

    public function test_listado_de_usuarios_no_hace_consultas_por_fila(): void
    {
        $rol = Role::firstOrCreate(['name' => 'prueba-4473', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->sembrarUsuarios(1, 1, $rol);
        [$filas1, $q1] = $this->medir();
        $this->sembrarUsuarios(2, 30, $rol);
        [$filas30, $q30] = $this->medir();

        fwrite(STDERR, "\n[#4473] listado de usuarios: 1 fila = $q1 consultas; 30 filas = $q30 consultas\n");
        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        $repetidas = array_count_values($this->ultimoLog);
        arsort($repetidas);
        fwrite(STDERR, '[#4473] consultas que se repiten: ' . json_encode(array_slice(array_filter($repetidas, fn ($n) => $n > 1), 0, 4, true), JSON_UNESCAPED_UNICODE) . "\n");
        $this->assertSame($q1, $q30, "Con 30 usuarios hizo $q30 consultas y con 1 hizo $q1. Consulta más repetida: " . array_key_first($repetidas) . ' x' . reset($repetidas));
    }
}
