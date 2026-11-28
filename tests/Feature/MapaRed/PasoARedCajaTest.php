<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Services\ClasificacionCapaService;
use App\Modules\Addons\MapaRed\Services\ClasificacionInvalidaException;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1930 (Nomenclatura automática 3/6) — paso de la caja de Proyectos a Red: habilita la nomenclatura, Proyectos rechaza
 * clientes, el regreso se bloquea con clientes y el permiso de confirmación se exige. Datos sintéticos en transacción;
 * correr SOLO por nombre de archivo.
 */
class PasoARedCajaTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/mapa-red/api/change-classification';

    private int $proy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->proy = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-PASO-RED', 'classification' => 'project', 'level' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba paso red', 'login_user' => "prueba_paso_red_{$n}", 'email' => "prueba_paso_red_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (array_merge(['mapa_red_view'], $permisos) as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        $this->actingAs($u);

        return $u;
    }

    private function caja(string $dialog = 'service_box', string $clasif = 'project'): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $this->proy, 'classification' => $clasif,
            'coords' => '[]', 'dialog' => $dialog, 'data' => '{}', 'text' => 'Caja prueba', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fila(int $caja, string $name, ?int $cliente = null): Nomenclature
    {
        return Nomenclature::forceCreate(['name' => $name, 'client_id' => $cliente, 'mapared_layer_id' => $caja]);
    }

    private function cliente(): int
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);

        return DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pasar(int $id, string $valor)
    {
        return $this->postJson(self::URL, ['type' => 'MapLayer', 'id' => $id, 'classification' => $valor]);
    }

    public function test_pasar_a_red_habilita_la_nomenclatura_y_deja_historial(): void
    {
        $this->usuario(['maps_change_classification', PermisoEscritura::PERMISO_PASO_RED]);
        $caja = $this->caja();
        $f = $this->fila($caja, 'D9Z9C9:1');
        $this->assertTrue($f->estaReservada());
        $this->assertSame(0, Nomenclature::asignables()->where('id', $f->id)->count());

        $this->pasar($caja, 'network')->assertOk();

        $this->assertFalse($f->fresh()->estaReservada());
        $this->assertSame(1, Nomenclature::asignables()->where('id', $f->id)->count());
        $this->assertTrue(MapaRedHistorial::where('entidad_id', $caja)->where('campo', 'classification')->where('valor_nuevo', 'network')->exists());
    }

    public function test_el_paso_a_red_exige_el_permiso_de_confirmacion(): void
    {
        $this->usuario(['maps_change_classification']);
        $caja = $this->caja();

        $this->pasar($caja, 'network')->assertForbidden();
        $this->assertSame('project', DB::table('mapared_layers')->where('id', $caja)->value('classification'));
    }

    public function test_una_capa_que_no_es_caja_de_servicio_no_pide_la_confirmacion(): void
    {
        $this->usuario(['maps_change_classification']);
        $empalme = $this->caja('junction_box');

        $this->pasar($empalme, 'network')->assertOk();
    }

    public function test_el_valor_se_valida(): void
    {
        $this->usuario(['maps_change_classification', PermisoEscritura::PERMISO_PASO_RED]);
        $caja = $this->caja();

        $this->pasar($caja, 'otra')->assertStatus(422);
        $this->assertSame('project', DB::table('mapared_layers')->where('id', $caja)->value('classification'));
    }

    public function test_proyectos_rechaza_asignar_cliente(): void
    {
        $caja = $this->caja();
        $f = $this->fila($caja, 'D9Z9C8:1');
        $cliente = $this->cliente();
        $this->usuario(['configuracion_nomenclature_assign']);

        $r = app(\App\Modules\Core\Configuracion\Services\NomenclatureAssignmentService::class)->assignClient($f->id, $cliente);

        $this->assertFalse($r['success']);
        $this->assertNull($f->fresh()->client_id);
    }

    public function test_el_regreso_a_proyectos_se_bloquea_con_clientes_asignados(): void
    {
        $this->usuario(['maps_change_classification', PermisoEscritura::PERMISO_PASO_RED]);
        $caja = $this->caja('service_box', 'network');
        $this->fila($caja, 'D9Z9C7:1', $this->cliente());
        $this->fila($caja, 'D9Z9C7:2');

        $this->pasar($caja, 'project')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esta caja tiene 1 cliente asignado; reasígnalo antes de pasarla a Proyectos.');
        $this->assertSame('network', DB::table('mapared_layers')->where('id', $caja)->value('classification'));
    }

    public function test_sin_clientes_el_regreso_a_proyectos_procede(): void
    {
        $this->usuario(['maps_change_classification']);
        $caja = $this->caja('service_box', 'network');
        $this->fila($caja, 'D9Z9C6:1');

        $this->pasar($caja, 'project')->assertOk();
        $this->assertSame('project', DB::table('mapared_layers')->where('id', $caja)->value('classification'));
    }

    public function test_en_carpetas_basta_una_caja_con_clientes_para_bloquear_todo(): void
    {
        $libre = $this->caja('service_box', 'network');
        $ocupada = $this->caja('service_box', 'network');
        $this->fila($ocupada, 'D9Z9C5:1', $this->cliente());
        $this->usuario(['maps_change_classification']);

        $this->postJson(self::URL, ['type' => 'MapProyect', 'id' => $this->proy, 'classification' => 'project'])->assertStatus(422);
        $this->assertSame('network', DB::table('mapared_layers')->where('id', $libre)->value('classification'));
    }

    public function test_el_servicio_lanza_excepcion_con_valor_invalido(): void
    {
        $this->expectException(ClasificacionInvalidaException::class);
        app(ClasificacionCapaService::class)->cambiar(\App\Modules\Addons\MapaRed\Models\MapaRedLayer::findOrFail($this->caja()), 'x');
    }
}
