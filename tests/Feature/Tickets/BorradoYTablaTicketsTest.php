<?php

namespace Tests\Feature\Tickets;

use App\Models\ColumnDatatableModule;
use App\Models\Module;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3831: borrado de un ticket, listado JSON de la bandeja y datos del cliente.
 * Fija el comportamiento actual. Solo pruebas, datos inventados.
 */
class BorradoYTablaTicketsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function llamar(string $metodo, string $url, array $datos = [])
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->assignRole('super-administrator');

        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user)
            ->{$metodo}($url, $datos);
    }

    private function ticket(): int
    {
        return DB::table('tickets')->insertGetId([
            'topic' => 'Prueba 3831', 'estado' => 'Nuevo', 'priority' => 3,
            'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_destroy_elimina_el_ticket_y_redirige_con_mensaje(): void
    {
        $id = $this->ticket();

        $r = $this->from('/tickets/abiertos')->llamar('post', "/tickets/destroy/$id");

        $r->assertRedirect();
        $r->assertSessionHas('message');
        $this->assertStringContainsString('Eliminado Correctamente', session('message'));
        $this->assertNull(Ticket::find($id));
    }

    public function test_destroy_con_id_inexistente_responde_404(): void
    {
        $this->llamar('post', '/tickets/destroy/99999999')->assertStatus(404);
    }

    public function test_table_devuelve_json_del_datatable_con_el_ticket(): void
    {
        $modulo = Module::firstOrCreate(['name' => 'Ticket'], ['slug' => 'ticket']);
        if ($modulo->columnsDatatable()->count() === 0) {
            foreach (['id', 'topic', 'estado'] as $i => $c) {
                ColumnDatatableModule::create(['module_id' => $modulo->id, 'name' => $c, 'label' => $c, 'order' => (string) ($i + 1)]);
            }
        }
        DB::table('tickets')->delete(); // dentro de la transacción: se deshace sola
        $this->ticket();

        $r = $this->llamar('post', '/tickets/table', [
            'limits' => 10, 'start' => 0, 'order' => 'id', 'dir' => 'desc', 'buttons' => json_encode([]),
            'data' => ['filters' => [['estado' => 'Nuevo']], 'columns' => [['data' => 'id'], ['data' => 'topic'], ['data' => 'estado']]],
        ]);

        $r->assertOk()->assertJsonStructure(['recordsTotal', 'recordsFiltered', 'data']);
        $this->assertSame(1, (int) $r->json('recordsTotal'));
        $this->assertCount(1, $r->json('data'));
    }

    public function test_table_sin_columnas_devuelve_datatable_vacio(): void
    {
        $r = $this->llamar('post', '/tickets/table', ['draw' => 1]);

        $r->assertOk()->assertJson(['draw' => 0, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
    }

    public function test_get_data_client_con_id_inexistente_responde_404(): void
    {
        $this->llamar('post', '/tickets/get-data-client/99999999')->assertStatus(404);
    }
}
