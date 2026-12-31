<?php

namespace Tests\Feature\Clientes;

use App\Http\HelpersModule\module\client\ClientDatatableHelper;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4472: el listado principal de clientes (ClientDatatableHelper::fetch_datatable_data, la misma ruta que
 * el datatable) no debe hacer consultas por fila. Mismo patrón que las pruebas de Inventario (#2909).
 * Datos inventados; correr SOLO por nombre de archivo (megaisp_test):
 *   php artisan test tests/Feature/Clientes/ConsultasClientesListadoTest.php
 */
class ConsultasClientesListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const COLUMNAS = [
        'id', 'name', 'father_last_name', 'phone', 'estado', 'seller_id',
        'fecha_corte', 'fecha_pago', 'price', 'tipo_cliente', 'action',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::create(['name' => 'Prueba 4472', 'login_user' => 'prueba_4472_' . uniqid()])->fresh();
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($u->fresh());
    }

    private function sembrar(int $n, int $desde): void
    {
        $uid = auth()->id();
        for ($i = 0; $i < $n; $i++) {
            $id = DB::table('clients')->insertGetId([
                'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now(),
                'fecha_corte' => now()->addDays(5)->toDateString(),
            ]);
            DB::table('client_main_information')->insert([
                'client_id' => $id, 'name' => 'Cliente Inventado ' . ($desde + $i), 'father_last_name' => 'Prueba',
                'phone' => '555000' . str_pad((string) ($desde + $i), 4, '0', STR_PAD_LEFT),
                'estado' => 'Activo', 'seller_id' => $uid,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Pide el listado como lo hace el datatable y cuenta las consultas. */
    private function listar(int $limite): array
    {
        $req = Request::create('/x', 'POST', [
            'data' => ['columns' => array_map(fn ($c) => ['data' => $c], self::COLUMNAS)],
            'draw' => 1, 'limits' => $limite, 'start' => 0, 'order' => 'id', 'dir' => 'true',
        ]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(ClientDatatableHelper::class)->fetch_datatable_data($req);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        return [$r, count($log), $log];
    }

    public function test_listado_de_clientes_no_crece_con_las_filas(): void
    {
        $this->sembrar(1, 0);
        $this->listar(1); // calienta cachés de vistas/permisos para medir solo lo que crece
        [$r1, $n1] = $this->listar(1);
        $this->assertCount(1, $r1['data']);

        $this->sembrar(29, 1);
        [$r30, $n30, $log] = $this->listar(30);
        $this->assertCount(30, $r30['data']);

        fwrite(STDERR, "\n[#4472] consultas listado clientes: 1 fila = {$n1}, 30 filas = {$n30}\n");
        if ($n30 - $n1 > 3) {
            $repetidas = collect($log)->countBy(fn ($q) => preg_replace('/\d+/', '?', $q['query']))->filter(fn ($c) => $c > 5);
            fwrite(STDERR, 'Consultas repetidas: ' . json_encode($repetidas, JSON_UNESCAPED_UNICODE) . "\n");
        }
        $this->assertLessThanOrEqual(3, $n30 - $n1, "El listado de clientes crece con las filas: {$n1} → {$n30}");
    }
}
