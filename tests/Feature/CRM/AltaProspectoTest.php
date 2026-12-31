<?php

namespace Tests\Feature\CRM;

use App\Events\ProspectRegistered;
use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3709: el alta de prospecto (POST /crm/add) es atómica y deja su rastro.
 * Se salta check_route_permission a propósito: lo que se prueba es el alta, no el permiso.
 * Datos sintéticos en megaisp_test; DatabaseTransactions: nada queda escrito.
 * Ejecutar: php artisan test tests/Feature/CRM/AltaProspectoTest.php
 */
class AltaProspectoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $vendedor;

    private string $marca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->asegurarCatalogo();

        $this->marca = 'Sintetico' . implode('', array_map(fn () => chr(random_int(97, 122)), range(1, 10)));
        $this->vendedor = User::forceCreate([
            'name' => 'Prueba alta CRM',
            'login_user' => 'prueba_alta_' . uniqid(),
            'estado' => 'activo',
        ]);
        $this->vendedor->assignRole(Role::firstOrCreate(['name' => 'Vendedor', 'guard_name' => 'web']));
        $this->vendedor = $this->vendedor->fresh();
        $this->actingAs($this->vendedor);
    }

    /**
     * Las bases por terminal (megaisp_wtN_test) no traen el catálogo `modules`/`field_modules` del CRM,
     * que el alta lee para saber qué columnas guarda. Si falta, se arma el mínimo dentro de la transacción
     * de la prueba (se deshace sola).
     */
    private function asegurarCatalogo(): void
    {
        $campos = [
            'CrmMainInformation' => ['name', 'father_last_name', 'mother_last_name', 'phone', 'colony_id'],
            'CrmLeadInformation' => ['crm_status', 'owner_id'],
        ];
        if (! DB::table('modules')->where('name', 'Crm')->exists()) {
            DB::table('modules')->insert(['name' => 'Crm', 'is_main' => 1, 'group' => 'Crms']);
        }
        foreach ($campos as $modulo => $nombres) {
            $id = DB::table('modules')->where('name', $modulo)->value('id')
                ?? DB::table('modules')->insertGetId(['name' => $modulo, 'is_main' => 0, 'group' => 'Crms']);
            foreach ($nombres as $i => $nombre) {
                if (! DB::table('field_modules')->where('module_id', $id)->where('name', $nombre)->exists()) {
                    DB::table('field_modules')->insert([
                        'module_id' => $id, 'include' => 1, 'name' => $nombre, 'type' => '1',
                        'label' => $nombre, 'options' => '[]', 'position' => $i + 1,
                    ]);
                }
            }
        }
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'name' => $this->marca,
            'father_last_name' => 'Ficticio',
            'mother_last_name' => 'Inventado',
            'phone' => '5550001111',
            'crm_status' => 'Nuevo',
            'owner_id' => $this->vendedor->id,
            'colony_id' => 1,
        ], $cambios);
    }

    private function filasDeLaMarca(): array
    {
        $crms = DB::table('crm_main_information')->where('name', $this->marca)->pluck('crm_id')->all();

        return [
            'crms' => DB::table('crms')->whereIn('id', $crms)->count(),
            'main' => count($crms),
            'lead' => DB::table('crm_lead_information')->whereIn('crm_id', $crms)->count(),
        ];
    }

    public function test_el_alta_crea_las_tres_filas_el_evento_y_el_log(): void
    {
        Event::fake([ProspectRegistered::class]);

        $this->postJson('/crm/add', $this->datos())->assertSuccessful();

        $this->assertSame(['crms' => 1, 'main' => 1, 'lead' => 1], $this->filasDeLaMarca());
        $crmId = (int) DB::table('crm_main_information')->where('name', $this->marca)->value('crm_id');
        $this->assertDatabaseHas('crm_lead_information', [
            'crm_id' => $crmId, 'crm_status' => 'Nuevo', 'owner_id' => $this->vendedor->id,
        ]);

        Event::assertDispatched(ProspectRegistered::class, 1);
        Event::assertDispatched(
            ProspectRegistered::class,
            fn ($e) => (int) $e->prospect->crm_id === $crmId
        );

        $log = DB::table('log_activities')->where('type', 'create_crm')->where('user_id', $this->vendedor->id)->latest('id')->first();
        $this->assertNotNull($log, 'Falta el log_activities create_crm');
        $datos = json_decode($log->data, true);
        $this->assertSame($crmId, $datos['crm']['id']);
        $this->assertSame($this->marca, $datos['crm_main_information']['name']);
        $this->assertSame('Nuevo', $datos['crm_lead_information']['crm_status']);
    }

    public function test_sin_un_campo_requerido_no_se_crea_nada(): void
    {
        Event::fake([ProspectRegistered::class]);

        $this->postJson('/crm/add', $this->datos(['phone' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['phone']);

        $this->assertSame(['crms' => 0, 'main' => 0, 'lead' => 0], $this->filasDeLaMarca());
        Event::assertNotDispatched(ProspectRegistered::class);
    }

    public function test_si_falla_a_medio_alta_no_quedan_filas_a_medias(): void
    {
        // El evento corre cuando ya existen crms, main y lead: si revienta, todo debe deshacerse.
        $llego = false;
        Event::listen(ProspectRegistered::class, function () use (&$llego) {
            $llego = true;
            throw new \RuntimeException('Falla simulada a medio alta');
        });
        $antesLog = DB::table('log_activities')->where('type', 'create_crm')->count();

        $this->postJson('/crm/add', $this->datos());

        $this->assertTrue($llego, 'La falla debía ocurrir con las filas ya creadas');
        $this->assertSame(['crms' => 0, 'main' => 0, 'lead' => 0], $this->filasDeLaMarca());
        $this->assertSame($antesLog, DB::table('log_activities')->where('type', 'create_crm')->count());
    }
}
