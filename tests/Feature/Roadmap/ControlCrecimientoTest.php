<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlFreeze;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2207 — control de crecimiento, congelamientos, límites y excepciones, en una transacción que se
 * deshace. Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlCrecimientoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    private DevctlComponent $componente;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'priorizar'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }

        $this->componente = DevctlComponent::create([
            'clave' => 'prueba:crecimiento', 'nombre' => 'Componente de prueba', 'tipo' => 'modulo', 'origen' => 'manual',
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function persona(string ...$permisos): User
    {
        $u = User::factory()->create();
        foreach ($permisos as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function item(string $estado = 'pendiente_revision', int $haceDias = 0, ?DevctlComponent $ligar = null): int
    {
        $fecha = now()->subDays($haceDias);
        $id = DB::table('roadmap_items')->insertGetId([
            'title' => 'Tarea de crecimiento ' . uniqid(), 'estado_aprobacion' => $estado,
            'status' => $estado === 'completado' ? 'done' : 'pending',
            'completed_at' => $estado === 'completado' ? $fecha : null,
            'created_at' => $fecha, 'updated_at' => $fecha,
        ]);
        if ($ligar) {
            DB::table('devctl_component_items')->insert([
                'component_id' => $ligar->id, 'roadmap_item_id' => $id, 'estado' => 'confirmado',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function informe(int $dias = 30): array
    {
        return $this->getJson(self::BASE . "/crecimiento?dias={$dias}")->assertOk()->json();
    }

    private function control(array $datos = [])
    {
        return $this->postJson(self::BASE . '/priorizacion/controles', $datos + [
            'clase' => 'congelamiento', 'component_id' => $this->componente->id, 'motivo' => 'Cerrar lo abierto',
        ]);
    }

    private function aviso(int $id): ?array
    {
        return collect($this->informe()['controles'])->firstWhere('id', $id);
    }

    public function test_cuenta_nuevos_terminados_en_curso_y_antiguedad(): void
    {
        $this->actingAs($this->persona('view'));
        $antes = $this->informe()['tareas'];

        $this->item('en_progreso', 2);
        $this->item('pendiente_revision', 20);
        $this->item('pendiente_revision', 120);
        $this->item('completado', 5);
        $this->item('completado', 60);
        DB::table('roadmap_items')->where('id', $this->item('completado', 1))->update(['completed_at' => null]);
        $this->item('cancelado', 1);

        $t = $this->informe()['tareas'];
        $delta = fn (string $c) => data_get($t, $c) - data_get($antes, $c);

        $this->assertSame(5, $delta('nuevas'));
        $this->assertSame(1, $delta('terminadas'));
        $this->assertSame(1, $delta('terminadas_sin_fecha'));
        $this->assertSame(3, $delta('abiertas'));
        $this->assertSame(1, $delta('en_curso'));
        $this->assertSame([1, 1, 0, 1], [
            $delta('antiguedad.hasta_7'), $delta('antiguedad.de_8_a_30'),
            $delta('antiguedad.de_31_a_90'), $delta('antiguedad.mas_de_90'),
        ]);
    }

    public function test_distingue_sin_actividad_de_sin_informacion(): void
    {
        $this->actingAs($this->persona('view'));
        $antes = $this->informe()['componentes'];
        $quieto = DevctlComponent::create(['clave' => 'prueba:quieto', 'nombre' => 'AAA quieto', 'tipo' => 'modulo', 'origen' => 'manual']);
        $this->item('pendiente_revision', 200, $quieto);

        $c = $this->informe()['componentes'];
        $this->assertSame($antes['sin_actividad'] + 1, $c['sin_actividad']);
        $this->assertSame($antes['sin_informacion'], $c['sin_informacion']);
        $this->assertContains($quieto->id, array_column($c['lista_sin_actividad'], 'id'));

        $this->item('en_progreso', 200, $quieto);
        $this->assertSame($antes['sin_actividad'], $this->informe()['componentes']['sin_actividad']);
    }

    public function test_solo_quien_prioriza_registra_controles(): void
    {
        $this->actingAs($this->persona('view'));
        $this->control()->assertForbidden();
        $this->assertNull($this->informe()['alcances']);

        $this->actingAs($this->persona());
        $this->getJson(self::BASE . '/crecimiento')->assertForbidden();
        $this->assertSame(0, DevctlFreeze::where('component_id', $this->componente->id)->count());
    }

    public function test_el_congelamiento_avisa_y_la_excepcion_aprobada_lo_calla_sin_tocar_la_tarea(): void
    {
        $persona = $this->persona('view', 'priorizar');
        $this->actingAs($persona);
        $vieja = $this->item('pendiente_revision', 40, $this->componente);
        $enCurso = $this->item('en_progreso', 40, $this->componente);
        $foto = (array) DB::table('roadmap_items')->where('id', $enCurso)->first();

        $id = $this->control()->assertCreated()->json('id');
        $a = $this->aviso($id);
        $this->assertTrue($a['aviso']);
        $this->assertSame([$enCurso], array_column($a['tareas'], 'id'));
        $this->assertNotContains($vieja, array_column($a['tareas'], 'id'));

        $this->control()->assertStatus(422);
        $this->postJson(self::BASE . "/priorizacion/controles/{$id}/excepciones", ['item_id' => $enCurso, 'motivo' => 'Corrección urgente'])
            ->assertCreated();

        $a = $this->aviso($id);
        $this->assertFalse($a['aviso']);
        $this->assertSame([$enCurso, $persona->login_user], [$a['excepciones'][0]['item_id'], $a['excepciones'][0]['aprobado_por']]);
        $this->assertSame($foto, (array) DB::table('roadmap_items')->where('id', $enCurso)->first());

        $this->postJson(self::BASE . "/priorizacion/controles/{$id}/levantamiento", ['motivo' => 'Terminado'])->assertOk();
        $this->assertNull($this->aviso($id));
        $this->assertSame(0, DevctlFreeze::activos()->where('component_id', $this->componente->id)->count());
        $this->assertSame(2, DevctlFreeze::where('component_id', $this->componente->id)->count());
    }

    public function test_el_limite_avisa_solo_al_rebasarse_y_el_area_usa_el_modulo_de_la_tarea(): void
    {
        $this->actingAs($this->persona('view', 'priorizar'));
        $this->control(['clase' => 'limite'])->assertStatus(422);
        $this->control(['area' => 'area-seguridad'])->assertStatus(422);

        $id = $this->control(['clase' => 'limite', 'limite_en_curso' => 1])->assertCreated()->json('id');
        $this->item('en_progreso', 1, $this->componente);
        $this->assertFalse($this->aviso($id)['aviso']);
        $this->item('en_progreso', 1, $this->componente);
        $this->assertTrue($this->aviso($id)['aviso']);

        $area = $this->control(['component_id' => null, 'area' => 'area-seguridad'])->assertCreated()->json('id');
        $antes = $this->aviso($area)['afectadas'];
        DB::table('roadmap_items')->where('id', $this->item('en_progreso'))->update(['modulo_slug' => 'area-seguridad']);
        $this->assertSame($antes + 1, $this->aviso($area)['afectadas']);
    }

    public function test_el_despachador_no_consulta_los_congelamientos(): void
    {
        $this->actingAs($this->persona('view', 'priorizar'));
        $item = $this->item('aprobado_irving', 0, $this->componente);
        $antes = RoadmapItem::despachable()->whereKey($item)->exists();

        $this->control()->assertCreated();

        $this->assertSame($antes, RoadmapItem::despachable()->whereKey($item)->exists());
    }

    public function test_el_permiso_nuevo_solo_llega_a_los_roles_de_acceso_total(): void
    {
        $roles = ['super-administrator', 'DESARROLLADOR'];
        foreach ($roles as $n) {
            Role::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
        }
        $migracion = require base_path('app/Modules/Addons/Roadmap/migrations/2026_11_27_190200_create_roadmap_control_prioritize_permission.php');
        $migracion->down();
        $migracion->up();
        $migracion->up();

        $permiso = Permission::where('name', 'roadmap.control.priorizar')->where('guard_name', 'web')->firstOrFail();
        $this->assertEqualsCanonicalizing($roles, $permiso->roles()->pluck('name')->all());
        $manifiesto = json_decode(file_get_contents(base_path('app/Modules/Addons/Roadmap/module.json')), true);
        $this->assertContains('roadmap.control.priorizar', array_column($manifiesto['permissions'], 'name'));
        $this->assertArrayHasKey('roadmap.control.priorizar', config('route_permission'));
    }
}
