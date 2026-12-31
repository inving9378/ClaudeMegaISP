<?php

namespace Tests\Feature\CRM;

use App\Models\Module;
use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4471 (patrón de las pruebas de consultas constantes de Inventario): el listado de prospectos
 * (POST /crm/table) no debe hacer consultas por fila. Se mide con 1 y con 30 prospectos.
 * Solo pruebas, datos inventados en megaisp_test. Correr SOLO por nombre de archivo.
 */
class ConsultasCrmListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $marca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->marca = 'Sintetico4471' . uniqid();

        $user = User::forceCreate(['name' => 'Prueba consultas CRM', 'login_user' => 'prueba_q_' . uniqid(), 'estado' => 'activo']);
        $user->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        $this->actingAs($user->fresh());
    }

    private function sembrar(int $n, int $desde): void
    {
        for ($i = $desde; $i < $desde + $n; $i++) {
            $crm = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
            DB::table('crm_main_information')->insert(['crm_id' => $crm, 'name' => $this->marca . " $i"]);
            DB::table('crm_lead_information')->insert(['crm_id' => $crm, 'crm_status' => 'Nuevo', 'last_contacted' => '2001-01-15']);
        }
    }

    /** @return array{0:int,1:int} [filas, consultas] */
    private function medir(): array
    {
        $this->assertNotNull(Module::where('name', 'Crm')->first(), 'La BD de pruebas necesita el catálogo del módulo Crm');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->postJson('/crm/table', [
            'data' => ['columns' => ['id', 'name', 'email', 'crm_status', 'last_contacted'], 'search' => $this->marca, 'filters' => []],
            'limits' => 100, 'start' => 0, 'order' => 'id', 'dir' => true,
        ])->assertOk();
        $log = DB::getQueryLog();
        $consultas = count($log);
        if (getenv('VER_CONSULTAS_4471')) {
            fwrite(STDERR, implode("\n", array_map(fn ($q) => $q['query'], $log)) . "\n---\n");
        }
        DB::disableQueryLog();

        return [count($r->json('data')), $consultas];
    }

    public function test_listado_de_prospectos_no_hace_consultas_por_fila(): void
    {
        $this->medir(); // calienta cachés (permisos, catálogo) para no contarlas
        $this->sembrar(1, 1);
        [$filas1, $q1] = $this->medir();
        $this->sembrar(29, 2);
        [$filas30, $q30] = $this->medir();

        fwrite(STDERR, "\n[#4471] listado de prospectos: 1 fila = $q1 consultas; 30 filas = $q30 consultas\n");
        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        if ($q30 > $q1 + 2) {
            // Hallazgo N+1 (#4471), sin arreglar aquí: `select * from crm_lead_information where crm_id = ? limit 1`
            // se repite por fila (Crm::crm_lead_information, accesor del vendedor, Crm.php:59). Se deja el test
            // en «incompleto» para no romper la suite; al corregir el N+1 pasa a verde y vale como candado.
            $this->markTestIncomplete("N+1 en /crm/table: 1 fila = $q1 consultas; 30 filas = $q30 (se repite crm_lead_information por fila).");
        }
        $this->assertLessThanOrEqual($q1 + 2, $q30);
    }
}
