<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3853: documenta el comportamiento ACTUAL de ProspectController (lista, getById, statusProspects).
 * Complementa ProspectosDuenoTest (#2126). Datos inventados en megaisp_test; nada queda escrito.
 * Ejecutar: php artisan test tests/Feature/Vendedores/ProspectosApiTest.php
 */
class ProspectosApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $vendedor;

    private User $otro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->vendedor = $this->persona('Vendedor');
        $this->otro = $this->persona('Vendedor');
    }

    private function persona(string $rol): User
    {
        $user = User::forceCreate([
            'name' => 'Prueba api prospectos',
            'login_user' => 'prueba_api_prosp_' . uniqid(),
            'estado' => 'activo',
        ]);
        $user->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));

        return $user->fresh();
    }

    private function prospecto(User $dueno, string $estatus, string $contacto = '2001-01-15'): void
    {
        $crm = DB::table('crms')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        DB::table('crm_main_information')->insert(['crm_id' => $crm, 'name' => 'Prospecto inventado']);
        DB::table('crm_lead_information')->insert([
            'crm_id' => $crm,
            'crm_status' => $estatus,
            'owner_id' => $dueno->id,
            'last_contacted' => $contacto,
        ]);
    }

    public function test_sin_sesion_no_hay_acceso(): void
    {
        $this->getJson('/vendedores/prospectos')->assertUnauthorized();
    }

    public function test_index_no_pagina_y_devuelve_arreglo_plano_con_todos_los_propios(): void
    {
        foreach (range(1, 30) as $i) {
            $this->prospecto($this->vendedor, 'Nuevo');
        }
        $this->prospecto($this->otro, 'Nuevo');
        $this->actingAs($this->vendedor);

        $json = $this->getJson('/vendedores/prospectos')->assertOk()->json();

        $this->assertCount(30, $json);
        $this->assertArrayNotHasKey('data', $json);
        $this->assertArrayNotHasKey('current_page', $json);
        $this->assertArrayHasKey('crm_status', $json[0]);
    }

    public function test_index_sin_prospectos_devuelve_arreglo_vacio(): void
    {
        $this->actingAs($this->vendedor);

        $this->getJson('/vendedores/prospectos')->assertOk()->assertExactJson([]);
    }

    public function test_index_desde_el_navegador_redirige(): void
    {
        $this->actingAs($this->vendedor);

        $this->get('/vendedores/prospectos')->assertRedirect('/crm/listar');
    }

    public function test_get_by_id_propio_trae_datos_del_crm_y_del_lead(): void
    {
        $this->prospecto($this->vendedor, 'Nuevo');
        $this->actingAs($this->vendedor);

        $json = $this->getJson("/vendedores/prospectos/{$this->vendedor->id}/getById")->assertOk()->json();

        $this->assertCount(1, $json);
        $this->assertSame('Prospecto inventado', $json[0]['name']);
        $this->assertSame('Nuevo', $json[0]['crm_status']);
    }

    public function test_get_by_id_ajeno_es_403_para_vendedor(): void
    {
        $this->prospecto($this->otro, 'Nuevo');
        $this->actingAs($this->vendedor);

        $this->getJson("/vendedores/prospectos/{$this->otro->id}/getById")->assertForbidden();
    }

    public function test_get_by_id_sin_prospectos_devuelve_vacio_y_admin_consulta_a_cualquiera(): void
    {
        $this->prospecto($this->otro, 'Nuevo');
        $this->actingAs($this->vendedor);
        $this->getJson("/vendedores/prospectos/{$this->vendedor->id}/getById")->assertOk()->assertExactJson([]);

        $this->actingAs($this->persona('DESARROLLADOR'));
        $this->getJson("/vendedores/prospectos/{$this->otro->id}/getById")->assertOk()->assertJsonCount(1);
        $this->getJson('/vendedores/prospectos/999999999/getById')->assertOk()->assertExactJson([]);
    }

    public function test_status_con_rango_filtra_por_ultimo_contacto_y_calcula_porcentaje(): void
    {
        $this->prospecto($this->vendedor, 'Nuevo', '2001-01-10');
        $this->prospecto($this->vendedor, 'Nuevo', '2001-01-20');
        $this->prospecto($this->vendedor, 'Ganado', '2001-01-25');
        $this->prospecto($this->vendedor, 'Perdido', '2002-06-01'); // fuera del rango
        $this->actingAs($this->vendedor);

        $json = collect($this->getJson('/vendedores/prospectos/statusProspects/2001-01-01/2001-01-31')->assertOk()->json())
            ->keyBy('crm_status');

        $this->assertSame(['Ganado', 'Nuevo'], $json->keys()->sort()->values()->all());
        $this->assertSame(2, (int) $json['Nuevo']['total']);
        $this->assertSame(67, (int) $json['Nuevo']['percentage']);
        $this->assertSame(1, (int) $json['Ganado']['total']);
        $this->assertSame(33, (int) $json['Ganado']['percentage']);
    }

    public function test_status_sin_coincidencias_devuelve_vacio_sin_error(): void
    {
        $this->prospecto($this->vendedor, 'Nuevo', '2001-01-10');
        $this->actingAs($this->vendedor);

        $this->getJson('/vendedores/prospectos/statusProspects/1990-01-01/1990-01-31')->assertOk()->assertExactJson([]);
    }
}
