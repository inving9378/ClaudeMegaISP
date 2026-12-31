<?php

namespace Tests\Feature\Tickets;

use App\Models\ColumnDatatableModule;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4069: filtros opcionales `priority` y `type` del listado de tickets (POST /tickets/table).
 * Sin filtro = comportamiento actual. Datos inventados.
 */
class FiltroPrioridadTipoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function preparar(): void
    {
        $modulo = Module::firstOrCreate(['name' => 'Ticket'], ['slug' => 'ticket']);
        if ($modulo->columnsDatatable()->count() === 0) {
            foreach (['id', 'topic', 'estado'] as $i => $c) {
                ColumnDatatableModule::create(['module_id' => $modulo->id, 'name' => $c, 'label' => $c, 'order' => (string) ($i + 1)]);
            }
        }
        DB::table('tickets')->delete(); // dentro de la transacción: se deshace sola
        foreach ([[1, 'Incidente'], [1, 'Pregunta'], [2, 'Incidente'], [3, 'Pregunta']] as [$p, $t]) {
            DB::table('tickets')->insert([
                'topic' => 'Prueba 4069', 'estado' => 'Nuevo', 'priority' => $p, 'type' => $t,
                'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function listar(array $filtros)
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->assignRole('super-administrator');

        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)
            ->post('/tickets/table', [
                'limits' => 50, 'start' => 0, 'order' => 'id', 'dir' => 'desc', 'buttons' => json_encode([]),
                'data' => [
                    'filters' => array_merge([['estado' => 'Nuevo']], $filtros),
                    'columns' => [['data' => 'id'], ['data' => 'topic'], ['data' => 'estado']],
                ],
            ]);
    }

    public function test_sin_filtro_devuelve_todos(): void
    {
        $this->preparar();
        $this->assertCount(4, $this->listar([])->assertOk()->json('data'));
    }

    public function test_filtra_por_prioridad(): void
    {
        $this->preparar();
        $this->assertCount(2, $this->listar(['priority' => [1]])->assertOk()->json('data'));
    }

    public function test_filtra_por_tipo(): void
    {
        $this->preparar();
        $this->assertCount(2, $this->listar(['type' => ['Pregunta']])->assertOk()->json('data'));
    }

    public function test_combina_prioridad_y_tipo(): void
    {
        $this->preparar();
        $this->assertCount(1, $this->listar(['priority' => [1], 'type' => ['Incidente']])->assertOk()->json('data'));
    }

    public function test_valor_vacio_se_ignora(): void
    {
        $this->preparar();
        $this->assertCount(4, $this->listar(['priority' => [''], 'type' => []])->assertOk()->json('data'));
    }
}
