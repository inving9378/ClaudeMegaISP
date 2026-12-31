<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Services\ServerInfoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3974. La fila «Fecha de Ultima Salva» del bloque servidor no debe llevar «%».
 * Datos inventados; correr SOLO por nombre de archivo contra megaisp_test.
 */
class BloqueServidorDashboardTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_fecha_de_ultima_salva_no_termina_en_porcentaje(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();

        $info = array_fill_keys([
            'instant', 'uptime', 'timezone', 'localDateTime', 'phpVersion', 'cpuInfo', 'cpuCores',
            'cpuUsedPct', 'memUsedPct', 'swapUsedPct', 'hdRootUsedPct', 'hdRootFreePct',
            'hdRootFree', 'hdRootTotal', 'hdRootUsed', 'hostname', 'memTotal', 'memUsed', 'osInfo',
            'processCount', 'swapTotal', 'swapUsed', 'systemLoad1', 'systemLoad5', 'systemLoad15',
        ], '1');
        $info['lastBackupDb'] = '2026-01-15 02:00';

        $this->app->instance(ServerInfoService::class, new class($info) extends ServerInfoService {
            public function __construct(private array $datos) {}
            public function serverInform()
            {
                return $this->datos;
            }
        });

        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard_view_block_server_status', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $r = $this->actingAs($u)->postJson('/get-stats-server-card-in-dashboard-c');
        $r->assertStatus(200);
        $total = $r->json('Fecha de Ultima Salva de la Base de Datos.total');
        $this->assertSame('2026-01-15 02:00', $total);
        $this->assertStringEndsNotWith('%', $total);
    }
}
