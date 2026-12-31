<?php

namespace Tests\Feature\KPIs;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4484 (patrón de Inventario): el listado de juntas de KPIs/War Room (GET /warroom/api/meetings) no debe
 * hacer más consultas por tener más juntas. Datos inventados; se mide con 1 y con 30 juntas terminadas.
 * Correr SOLO por nombre de archivo contra megaisp_test.
 */
class ConsultasKpisListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('warroom.view', 'web');
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético KPI', 'email' => 'kpi-4484-' . uniqid() . '@example.test',
            'login_user' => 'kpi4484' . uniqid(), 'password' => bcrypt('x'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->givePermissionTo('warroom.view');

        return $u;
    }

    /** Deja exactamente $n juntas terminadas, cada una con un moderador distinto. */
    private function sembrar(int $n): void
    {
        DB::table('warroom_meetings')->delete();
        for ($i = 0; $i < $n; $i++) {
            $mod = DB::table('users')->insertGetId([
                'name' => "Moderador $i", 'email' => 'mod-4484-' . uniqid() . '@example.test',
                'login_user' => 'mod4484' . uniqid(), 'password' => bcrypt('x'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('warroom_meetings')->insert([
                'name' => "Junta sintética $i", 'status' => 'ended', 'moderator_user_id' => $mod,
                'started_at' => now()->subHours(2), 'ended_at' => now()->subMinutes($i),
                'duration_actual_seconds' => 1800, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return array{0:int,1:int} [consultas, juntas] */
    private function medir(User $u): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->actingAs($u)->getJson('/warroom/api/meetings');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        $r->assertOk();

        return [$n, count($r->json())];
    }

    public function test_listado_de_juntas_no_crece_con_las_filas(): void
    {
        $u = $this->usuario();

        $this->sembrar(1);
        $this->medir($u); // calienta cachés (permisos)
        [$q1, $j1] = $this->medir($u);

        $this->sembrar(30);
        [$q30, $j30] = $this->medir($u);

        $this->assertSame([1, 30], [$j1, $j30]);
        fwrite(STDERR, "\n[#4484] consultas listado de juntas: 1 fila = $q1, 30 filas = $q30\n");
        $this->assertSame($q1, $q30, "Listado de juntas: $q1 consultas con 1 fila y $q30 con 30");
    }
}
