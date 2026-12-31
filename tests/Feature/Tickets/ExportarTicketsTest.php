<?php

namespace Tests\Feature\Tickets;

use App\Models\ColumnDatatableModule;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3852: GET /tickets/exportar/{bandeja}. Datos inventados. */
class ExportarTicketsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function prepara(): void
    {
        $m = Module::firstOrCreate(['name' => 'Ticket'], ['slug' => 'ticket']);
        if ($m->columnsDatatable()->count() === 0) {
            foreach (['id', 'topic', 'estado'] as $i => $c) {
                ColumnDatatableModule::create(['module_id' => $m->id, 'name' => $c, 'label' => $c, 'order' => (string) ($i + 1)]);
            }
        }
        DB::table('tickets')->delete();
        foreach (['Nuevo' => 'A', 'Cerrado' => 'B', 'Reciclado' => 'C'] as $estado => $t) {
            DB::table('tickets')->insert(['topic' => "Prueba 3852 $t", 'estado' => $estado, 'priority' => 3,
                'phone' => '5550000000', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function usuario(?string $permiso = null): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::factory()->create();
        if ($permiso) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        } else {
            $u->assignRole('super-administrator');
        }
        return $u;
    }

    public function test_cada_bandeja_exporta_solo_sus_tickets(): void
    {
        $this->prepara();
        foreach (['abiertos' => 'Prueba 3852 A', 'cerrados' => 'Prueba 3852 B', 'reciclados' => 'Prueba 3852 C'] as $b => $topic) {
            $r = $this->actingAs($this->usuario())->get("/tickets/exportar/$b");
            $r->assertOk();
            $this->assertCount(1, $r->json('filas'));
            $this->assertContains($topic, $r->json('filas.0'));
            $this->assertCount(count($r->json('encabezados')), $r->json('filas.0'));
        }
    }

    public function test_bandeja_desconocida_404(): void
    {
        $this->actingAs($this->usuario())->get('/tickets/exportar/otra')->assertStatus(404);
    }

    public function test_exige_el_permiso_de_exportar_de_su_bandeja(): void
    {
        $this->prepara();
        $this->actingAs($this->usuario('ticket_view_open'))->getJson('/tickets/exportar/abiertos')->assertForbidden();
        $this->actingAs($this->usuario('ticket_export_open'))->get('/tickets/exportar/abiertos')->assertOk();
        $this->actingAs($this->usuario('ticket_export_open'))->getJson('/tickets/exportar/cerrados')->assertForbidden();
    }
}
