<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Pruebas (#3829) del CRUD de expedientes de Monitoreo Oficial: alta, número duplicado por autoridad,
 * edición, baja y expediente demo protegido. Prueba el comportamiento actual, sin cambiar la app.
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class ExpedientesCrudTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos = ['monitoring.manage_cases']): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'name' => 'Expediente de prueba',
            'authority' => 'Autoridad Ficticia',
            'case_number' => 'EXP-' . Str::random(6),
            'monitoring_status' => 'activo',
        ], $extra);
    }

    public function test_alta_valida_crea_el_expediente(): void
    {
        $u = $this->usuario();
        $d = $this->datos();

        $this->actingAs($u)->post('/monitoreo-oficial/expedientes', $d)
            ->assertRedirect(route('monitoreo-oficial.dashboard'));

        $c = MonitoringCase::where('case_number', $d['case_number'])->first();
        $this->assertNotNull($c);
        $this->assertFalse($c->is_demo);
        $this->assertSame($u->id, (int) $c->created_by);
    }

    public function test_alta_sin_permiso_es_403(): void
    {
        $this->actingAs($this->usuario([]))->post('/monitoreo-oficial/expedientes', $this->datos())->assertStatus(403);
    }

    public function test_alta_con_campos_requeridos_vacios_se_rechaza(): void
    {
        $this->actingAs($this->usuario())->post('/monitoreo-oficial/expedientes', ['name' => ''])
            ->assertSessionHasErrors(['name', 'authority', 'monitoring_status']);
    }

    public function test_numero_duplicado_en_la_misma_autoridad_se_rechaza(): void
    {
        $u = $this->usuario();
        $d = $this->datos(['case_number' => 'DUP-1']);
        $this->actingAs($u)->post('/monitoreo-oficial/expedientes', $d);

        $this->actingAs($u)->post('/monitoreo-oficial/expedientes', $d)->assertSessionHasErrors('case_number');
        $this->assertSame(1, MonitoringCase::where('case_number', 'DUP-1')->count());
    }

    public function test_mismo_numero_en_otra_autoridad_se_permite(): void
    {
        $u = $this->usuario();
        $this->actingAs($u)->post('/monitoreo-oficial/expedientes', $this->datos(['case_number' => 'DUP-2']));
        $this->actingAs($u)->post('/monitoreo-oficial/expedientes', $this->datos(['case_number' => 'DUP-2', 'authority' => 'Otra Autoridad']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, MonitoringCase::where('case_number', 'DUP-2')->count());
    }

    public function test_edicion_actualiza_y_no_choca_consigo_mismo(): void
    {
        $u = $this->usuario();
        $c = MonitoringCase::create($this->datos(['case_number' => 'ED-1', 'is_demo' => false]));

        $this->actingAs($u)->put("/monitoreo-oficial/expedientes/{$c->id}", $this->datos([
            'case_number' => 'ED-1', 'name' => 'Nombre nuevo', 'monitoring_status' => 'pausado',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('monitoreo-oficial.dashboard'));

        $c->refresh();
        $this->assertSame('Nombre nuevo', $c->name);
        $this->assertSame('pausado', $c->monitoring_status);
    }

    public function test_edicion_inexistente_es_404_y_sin_permiso_403(): void
    {
        $this->actingAs($this->usuario())->put('/monitoreo-oficial/expedientes/999999999', $this->datos())->assertStatus(404);
        $this->actingAs($this->usuario([]))->put('/monitoreo-oficial/expedientes/999999999', $this->datos())->assertStatus(403);
    }

    public function test_baja_elimina_el_expediente(): void
    {
        $c = MonitoringCase::create($this->datos(['is_demo' => false]));

        $this->actingAs($this->usuario())->delete("/monitoreo-oficial/expedientes/{$c->id}")
            ->assertRedirect(route('monitoreo-oficial.dashboard'));

        $this->assertNull(MonitoringCase::find($c->id));
    }

    public function test_baja_sin_permiso_es_403_y_no_borra(): void
    {
        $c = MonitoringCase::create($this->datos(['is_demo' => false]));

        $this->actingAs($this->usuario([]))->delete("/monitoreo-oficial/expedientes/{$c->id}")->assertStatus(403);
        $this->assertNotNull(MonitoringCase::find($c->id));
    }

    public function test_expediente_demo_responde_403_al_borrar(): void
    {
        $c = MonitoringCase::create($this->datos(['is_demo' => true]));

        $this->actingAs($this->usuario())->delete("/monitoreo-oficial/expedientes/{$c->id}")->assertStatus(403);
        $this->assertNotNull(MonitoringCase::find($c->id));
    }
}
