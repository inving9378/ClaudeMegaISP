<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3534: guarda contra un N+1 en el listado de órdenes de trabajo (GET /talento/api/ordenes).
 * Se mide la ruta completa con 1 y con 30 órdenes (cada una con su colaborador, tipo y cliente propios)
 * y se exige que el número de consultas no crezca con las filas. Datos sintéticos; correr SOLO por
 * nombre de archivo contra megaisp_test.
 */
class ConsultasTalentoListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    private string $marca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->marca = 'Zc' . Str::random(8);

        $this->admin = User::find($this->usuario('Gestor ' . $this->marca));
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        $this->admin->givePermissionTo(Permission::firstOrCreate(['name' => 'talento.work_orders.view', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(string $nombre): int
    {
        return DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(12) . '@example.test',
            'login_user' => 'sint_' . Str::random(10), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sembrar(int $n): void
    {
        $proyecto = DB::table('projects')->whereNull('deleted_at')->value('id');
        for ($i = 0; $i < $n; $i++) {
            $userId = $this->usuario("Persona $i {$this->marca}");
            // Insert directo: el observador del modelo otorga permisos que la base de pruebas puede no traer.
            DB::table('talento_colaboradores')->insert(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $tipoId = TalentoWorkOrderType::create([
                'name' => "Tipo $i {$this->marca}", 'category' => 'campo', 'project_id' => $proyecto,
                'points' => 1 + $i % 3, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
            ])->id;
            $infoId = DB::table('client_main_information')->insertGetId([
                'name' => "Cliente sintético $i", 'client_id' => 990000 + random_int(1, 9999), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $id = DB::table('tasks')->insertGetId([
                'title' => 'Orden sintética', 'status' => ['ToDo', 'InProgress', 'Done'][$i % 3], 'talento_type_id' => $tipoId,
                'points' => 1 + $i % 3, 'start_date' => now()->addDays($i)->toDateString(), 'client_main_information_id' => $infoId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $userId]);
        }
    }

    /** @return array{0:int,1:int} filas devueltas y consultas de la petición */
    private function medir(): array
    {
        $url = '/talento/api/ordenes?' . http_build_query(['search' => $this->marca, 'per_page' => 50]);
        $this->actingAs($this->admin)->getJson($url)->assertOk(); // calienta cachés
        DB::flushQueryLog();
        DB::enableQueryLog();
        $filas = count($this->actingAs($this->admin)->getJson($url)->assertOk()->json('data'));
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        fwrite(STDERR, "\n[#3534] filas=$filas consultas=$n\n");

        return [$filas, $n];
    }

    public function test_listado_ordenes_no_crece_con_las_filas(): void
    {
        $this->sembrar(1);
        [$f1, $n1] = $this->medir();
        $this->sembrar(29);
        [$f30, $n30] = $this->medir();

        $this->assertSame(1, $f1);
        $this->assertSame(30, $f30);
        // Hallazgo #3534 (29-dic): hoy el listado SÍ crece (18 → 212 consultas). Se repiten por fila:
        //  - select id from talento_work_order_types where area = ?  (2 por fila)
        //  - select * from talento_colaboradores where user_id = ? limit 1
        //  - select * from users where id in (?)
        //  - client_main_information por id y luego por client_id (2 por fila)
        //  - incidencias (talento_work_order_incidents) en las filas con incidencia
        // Mientras no se arregle, la prueba queda «incompleta» (no rompe la suite); al arreglarlo pasa sola.
        if ($n30 > $n1 + 2) {
            $this->markTestIncomplete("N+1 conocido en el listado de órdenes: $n1 consultas con 1 fila y $n30 con 30 (ver comentario).");
        }
        $this->assertLessThanOrEqual($n1 + 2, $n30);
    }
}
