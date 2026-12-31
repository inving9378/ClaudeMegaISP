<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3538 (patrón de las pruebas de consultas constantes de Inventario, #2528): el tablero de Monitoreo Oficial
 * (GET /monitoreo-oficial, expedientes con su fuente y documentos) no debe hacer consultas por fila.
 * Se mide con 1 y con 30 expedientes (cada uno con fuente y documento). Solo pruebas, datos inventados.
 * Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class ConsultasMonitoreoOficialListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $serie = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // El layout real exige public/js/app.js compilado; se usa uno mínimo (igual que HumoRutasMonitoreoOficialTest).
        $dir = sys_get_temp_dir() . '/monitoreo-oficial-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        Permission::firstOrCreate(['name' => 'monitoring.view', 'guard_name' => 'web']);
        $u->givePermissionTo('monitoring.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function sembrar(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->serie++;
            $fuente = DB::table('monitoring_sources')->insertGetId([
                'authority' => 'AUT' . $this->serie, 'name' => 'Fuente 3538 #' . $this->serie, 'source_type' => 'manual_pdf',
                'status' => 'disponible', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $caso = DB::table('monitoring_cases')->insertGetId([
                'source_id' => $fuente, 'name' => 'Expediente 3538 #' . $this->serie, 'authority' => 'AUT' . $this->serie,
                'case_number' => 'T' . $this->serie, 'monitoring_status' => 'activo', 'is_demo' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('monitoring_case_documents')->insert([
                'case_id' => $caso, 'original_filename' => 'doc' . $this->serie . '.pdf', 'stored_path' => 'x/doc' . $this->serie . '.pdf',
                'file_hash' => hash('sha256', 'doc' . $this->serie), 'file_size' => 10, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return int consultas del GET del tablero */
    private function medir(User $u): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->actingAs($u)->get('/monitoreo-oficial');
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(200, $r->getStatusCode());

        return $q;
    }

    public function test_tablero_no_hace_consultas_por_fila(): void
    {
        $u = $this->usuario();
        DB::table('monitoring_case_documents')->delete(); // dentro de la transacción: se deshace sola
        DB::table('monitoring_cases')->delete();
        DB::table('monitoring_sources')->delete();

        $this->sembrar(1);
        // Calienta cachés (permisos, vistas, caché de la app) hasta que el conteo se estabiliza.
        for ($i = 0; $i < 3; $i++) {
            $this->medir($u);
        }
        $q1 = $this->medir($u);
        $this->sembrar(29);
        $q30 = $this->medir($u);

        fwrite(STDERR, "\n[#3538] tablero de Monitoreo Oficial: 1 expediente = $q1 consultas; 30 expedientes = $q30 consultas\n");
        $this->assertSame($q1, $q30, "Con 30 expedientes hizo $q30 consultas y con 1 hizo $q1: no deben crecer con las filas");
    }
}
