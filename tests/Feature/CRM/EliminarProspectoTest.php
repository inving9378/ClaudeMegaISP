<?php

namespace Tests\Feature\CRM;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Eliminar un prospecto (POST /crm/destroy/{id}) y su cascada a los hijos.
 * Datos sintéticos en megaisp_test; DatabaseTransactions: nada queda escrito.
 * Ejecutar: php artisan test tests/Feature/CRM/EliminarProspectoTest.php
 */
class EliminarProspectoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['crm.owner_scope' => true]);
    }

    private function persona(string $rol): User
    {
        $user = User::forceCreate([
            'name' => 'Prueba eliminar CRM',
            'login_user' => 'prueba_elim_' . uniqid(),
            'estado' => 'activo',
        ]);
        $user->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));

        return $user->fresh();
    }

    private function prospecto(User $dueno): array
    {
        $crm = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);

        return [
            'crm' => $crm,
            'main' => DB::table('crm_main_information')->insertGetId(['crm_id' => $crm, 'name' => 'Sintetico' . uniqid()]),
            'lead' => DB::table('crm_lead_information')->insertGetId([
                'crm_id' => $crm, 'crm_status' => 'Nuevo', 'owner_id' => $dueno->id,
            ]),
            'doc' => DB::table('document_crms')->insertGetId(['crm_id' => $crm, 'title' => 'Doc sintético', 'description' => 'Doc sintético']),
        ];
    }

    public function test_eliminar_borra_el_prospecto_y_sus_hijos_por_cascada(): void
    {
        $vendedor = $this->persona('Vendedor');
        $p = $this->prospecto($vendedor);
        $otro = $this->prospecto($vendedor);

        $this->actingAs($vendedor);
        $this->post("/crm/destroy/{$p['crm']}")->assertRedirect();

        $this->assertDatabaseMissing('crms', ['id' => $p['crm']]);
        $this->assertDatabaseMissing('crm_main_information', ['id' => $p['main']]);
        $this->assertDatabaseMissing('crm_lead_information', ['id' => $p['lead']]);
        $this->assertDatabaseMissing('document_crms', ['id' => $p['doc']]);

        // Otro prospecto del mismo vendedor queda intacto.
        $this->assertDatabaseHas('crms', ['id' => $otro['crm']]);
        $this->assertDatabaseHas('crm_main_information', ['id' => $otro['main']]);
        $this->assertDatabaseHas('crm_lead_information', ['id' => $otro['lead']]);
        $this->assertDatabaseHas('document_crms', ['id' => $otro['doc']]);
    }

    public function test_un_vendedor_no_elimina_el_prospecto_de_otro(): void
    {
        $vendedor = $this->persona('Vendedor');
        $ajeno = $this->prospecto($this->persona('Vendedor'));

        $this->actingAs($vendedor);
        $this->postJson("/crm/destroy/{$ajeno['crm']}")->assertNotFound();

        $this->assertDatabaseHas('crms', ['id' => $ajeno['crm']]);
        $this->assertDatabaseHas('crm_main_information', ['id' => $ajeno['main']]);
        $this->assertDatabaseHas('crm_lead_information', ['id' => $ajeno['lead']]);
        $this->assertDatabaseHas('document_crms', ['id' => $ajeno['doc']]);
    }

    public function test_eliminar_un_id_inexistente_responde_404(): void
    {
        $this->actingAs($this->persona('Vendedor'));
        $this->postJson('/crm/destroy/999999999')->assertNotFound();
    }
}
