<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEquipoMiembro;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderTemplate;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\EquiposService;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use App\Modules\Addons\Talento\Support\EsquemaCamposOrden;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\CreatesApplication;

/**
 * Item #1200, Fase E — áreas de trabajo (E1) y equipos fijos (E2) de planta externa.
 * Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test, transacción que se deshace).
 */
class AreasEquiposPlantaExternaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function area(?string $nombre = null): TalentoArea
    {
        return TalentoArea::create(['nombre' => $nombre ?? 'Área sintética ' . Str::random(6), 'active' => true]);
    }

    private function colaborador(?string $departamento = null, array $extra = []): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(array_merge([
            'user_id' => $userId, 'type' => 'interno', 'department' => $departamento, 'status' => 'active',
        ], $extra));
    }

    // ── E1: áreas ────────────────────────────────────────────────────────────────────────────

    public function test_la_migracion_siembra_planta_externa_sin_supervisor(): void
    {
        $area = TalentoArea::where('nombre', TalentoArea::PLANTA_EXTERNA)->first();

        $this->assertNotNull($area, 'La migración debe sembrar el área «Planta externa».');
        $this->assertTrue($area->active);
    }

    public function test_los_tipos_de_planta_externa_quedan_en_su_area_y_los_de_cliente_no(): void
    {
        $pe = TalentoArea::where('nombre', TalentoArea::PLANTA_EXTERNA)->value('id');
        $sinArea = DB::table('talento_work_order_types')->where('area', 'planta_externa')->whereNull('talento_area_id')->count();
        $clienteConArea = DB::table('talento_work_order_types')->where('area', 'cliente')->whereNotNull('talento_area_id')->count();

        $this->assertNotNull($pe);
        $this->assertSame(0, $sinArea, 'Todo tipo de planta externa debe quedar ligado a un área.');
        $this->assertSame(0, $clienteConArea, 'Los tipos de cliente no se tocan.');
    }

    public function test_el_area_asignada_gana_sobre_el_departamento(): void
    {
        $a = $this->area();
        $b = $this->area();
        $c = $this->colaborador($b->nombre, ['talento_area_id' => $a->id]);

        $this->assertSame($a->id, AreaColaborador::de($c)?->id);
        $this->assertTrue(AreaColaborador::pertenece($c, $a));
        $this->assertFalse(AreaColaborador::pertenece($c, $b));
    }

    public function test_sin_area_asignada_se_deduce_del_departamento_sin_importar_mayusculas_ni_espacios(): void
    {
        $a = $this->area('Área Sintética Norte ' . Str::random(4));
        $c = $this->colaborador('  ' . mb_strtoupper($a->nombre) . ' ');

        $this->assertSame($a->id, AreaColaborador::de($c)?->id);
        $this->assertNull(AreaColaborador::de($this->colaborador('Departamento que no es área ' . Str::random(4))));
        $this->assertNull(AreaColaborador::de($this->colaborador(null)));
    }

    public function test_colaboradores_del_area_suma_asignados_y_por_departamento_y_deja_fuera_al_resto(): void
    {
        $a = $this->area();
        $b = $this->area();
        $asignado = $this->colaborador('Otro depto', ['talento_area_id' => $a->id]);
        $porDepto = $this->colaborador($a->nombre);
        $deOtraArea = $this->colaborador($a->nombre, ['talento_area_id' => $b->id]);
        $inactivo = $this->colaborador($a->nombre, ['status' => 'inactive']);

        $ids = AreaColaborador::colaboradoresDe($a)->pluck('id')->all();

        $this->assertContains($asignado->id, $ids);
        $this->assertContains($porDepto->id, $ids);
        $this->assertNotContains($deOtraArea->id, $ids, 'El área asignada manda sobre el departamento.');
        $this->assertNotContains($inactivo->id, $ids);
    }

    public function test_area_que_supervisa(): void
    {
        $supervisor = $this->colaborador();
        $a = $this->area();
        $a->update(['supervisor_colaborador_id' => $supervisor->id]);

        $this->assertSame($a->id, AreaColaborador::areaQueSupervisa($supervisor)?->id);
        $this->assertNull(AreaColaborador::areaQueSupervisa($this->colaborador()));
    }

    // ── E2: equipos fijos ────────────────────────────────────────────────────────────────────

    private function servicio(): EquiposService
    {
        return app(EquiposService::class);
    }

    /** Mensaje de la ValidationException que lanza la llamada (falla la prueba si no lanza). */
    private function rechazo(callable $llamada): string
    {
        try {
            $llamada();
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }
        $this->fail('Se esperaba un rechazo y la operación pasó.');
    }

    public function test_un_colaborador_no_puede_estar_en_dos_equipos_activos(): void
    {
        $area = $this->area();
        $uno = $this->servicio()->crear($area, 'Equipo Uno', null);
        $dos = $this->servicio()->crear($area, 'Equipo Dos', null);
        $c = $this->colaborador($area->nombre);
        $this->servicio()->agregarIntegrante($uno, $c, null);

        $msg = $this->rechazo(fn () => $this->servicio()->agregarIntegrante($dos, $c, null));

        $this->assertStringContainsString('ya está en el equipo «Equipo Uno»', $msg);
        $this->assertSame(1, TalentoEquipoMiembro::where('talento_colaborador_id', $c->id)->whereNull('hasta')->count());
    }

    public function test_el_indice_unico_impide_dos_membresias_abiertas_aunque_se_salte_el_servicio(): void
    {
        $area = $this->area();
        $uno = $this->servicio()->crear($area, 'Equipo Uno', null);
        $dos = $this->servicio()->crear($area, 'Equipo Dos', null);
        $c = $this->colaborador($area->nombre);
        DB::table('talento_equipo_miembros')->insert(['talento_equipo_id' => $uno->id, 'talento_colaborador_id' => $c->id, 'desde' => now()]);

        try {
            DB::transaction(fn () => DB::table('talento_equipo_miembros')->insert(['talento_equipo_id' => $dos->id, 'talento_colaborador_id' => $c->id, 'desde' => now()]));
            $this->fail('La base debió rechazar la segunda membresía abierta.');
        } catch (QueryException $e) {
            $this->assertSame(1062, (int) $e->errorInfo[1]);
        }
    }

    public function test_quitar_un_integrante_no_borra_la_fila_y_guarda_fecha_y_autor(): void
    {
        $area = $this->area();
        $equipo = $this->servicio()->crear($area, 'Equipo Uno', null);
        $c = $this->colaborador($area->nombre);
        $alta = $this->servicio()->agregarIntegrante($equipo, $c, 11);

        $this->servicio()->quitarIntegrante($equipo, $c, 22);

        $fila = TalentoEquipoMiembro::find($alta->id);
        $this->assertNotNull($fila, 'Quitar no borra la membresía.');
        $this->assertNotNull($fila->hasta);
        $this->assertSame(11, (int) $fila->agregado_por);
        $this->assertSame(22, (int) $fila->quitado_por);
        // Ya libre, puede entrar a otro equipo.
        $this->servicio()->agregarIntegrante($this->servicio()->crear($area, 'Equipo Dos', null), $c, null);
        $this->assertSame(2, TalentoEquipoMiembro::where('talento_colaborador_id', $c->id)->count());
    }

    public function test_desactivar_un_equipo_cierra_sus_membresias_y_no_borra_nada(): void
    {
        $area = $this->area();
        $equipo = $this->servicio()->crear($area, 'Equipo Uno', null);
        $a = $this->colaborador($area->nombre);
        $b = $this->colaborador($area->nombre);
        $this->servicio()->agregarIntegrante($equipo, $a, null);
        $this->servicio()->agregarIntegrante($equipo, $b, null);

        $this->servicio()->desactivar($equipo, 5);

        $this->assertFalse($equipo->fresh()->active);
        $this->assertSame(2, TalentoEquipoMiembro::where('talento_equipo_id', $equipo->id)->count());
        $this->assertSame(0, TalentoEquipoMiembro::where('talento_equipo_id', $equipo->id)->whereNull('hasta')->count());
        $this->assertStringContainsString('desactivado', $this->rechazo(fn () => $this->servicio()->agregarIntegrante($equipo, $this->colaborador($area->nombre), null)));
    }

    public function test_un_equipo_admite_mas_de_dos_integrantes(): void
    {
        $area = $this->area();
        $equipo = $this->servicio()->crear($area, 'Cuadrilla grande', null);
        foreach (range(1, 4) as $i) {
            $this->servicio()->agregarIntegrante($equipo, $this->colaborador($area->nombre), null);
        }

        $this->assertSame(4, $equipo->miembrosActuales()->count());
    }

    public function test_solo_entran_colaboradores_del_area_y_al_entrar_su_area_queda_fija(): void
    {
        $area = $this->area();
        $otra = $this->area();
        $equipo = $this->servicio()->crear($area, 'Equipo Uno', null);
        $ajeno = $this->colaborador($otra->nombre);
        $porDepto = $this->colaborador($area->nombre);

        $this->assertStringContainsString('no es del área', $this->rechazo(fn () => $this->servicio()->agregarIntegrante($equipo, $ajeno, null)));

        $this->assertNull($porDepto->talento_area_id);
        $this->servicio()->agregarIntegrante($equipo, $porDepto, null);
        $this->assertSame($area->id, (int) $porDepto->fresh()->talento_area_id, 'El área queda fija al entrar a un equipo.');
    }

    public function test_el_supervisor_no_entra_a_ningun_equipo_y_quien_esta_en_uno_no_puede_ser_supervisor(): void
    {
        $area = $this->area();
        $equipo = $this->servicio()->crear($area, 'Equipo Uno', null);
        $supervisor = $this->colaborador($area->nombre);
        $this->servicio()->cambiarSupervisor($area, $supervisor, null);

        $this->assertStringContainsString('supervisa', $this->rechazo(fn () => $this->servicio()->agregarIntegrante($equipo, $supervisor, null)));

        $integrante = $this->colaborador($area->nombre);
        $this->servicio()->agregarIntegrante($equipo, $integrante, null);
        $this->assertStringContainsString('quítalo antes de nombrarlo supervisor', $this->rechazo(fn () => $this->servicio()->cambiarSupervisor($area, $integrante, null)));
    }

    public function test_un_inactivo_no_entra(): void
    {
        $area = $this->area();
        $equipo = $this->servicio()->crear($area, 'Equipo Uno', null);

        $this->assertStringContainsString('ya no está activo', $this->rechazo(fn () => $this->servicio()->agregarIntegrante($equipo, $this->colaborador($area->nombre, ['status' => 'inactive']), null)));
    }

    public function test_el_nombre_es_unico_dentro_del_area_sin_importar_mayusculas(): void
    {
        $area = $this->area();
        $this->servicio()->crear($area, 'Equipo Norte', null);

        $this->assertStringContainsString('Ya hay un equipo', $this->rechazo(fn () => $this->servicio()->crear($area, '  equipo   NORTE ', null)));
        $this->servicio()->crear($this->area(), 'Equipo Norte', null); // en otra área sí se puede
        $this->assertStringContainsString('caracteres', $this->rechazo(fn () => $this->servicio()->crear($area, 'X', null)));
    }

    public function test_estado_avisa_quien_ya_esta_en_otro_equipo_y_deja_fuera_al_supervisor(): void
    {
        $area = $this->area();
        $uno = $this->servicio()->crear($area, 'Equipo Uno', null);
        $libre = $this->colaborador($area->nombre);
        $ocupado = $this->colaborador($area->nombre);
        $supervisor = $this->colaborador($area->nombre);
        $this->servicio()->agregarIntegrante($uno, $ocupado, null);
        $this->servicio()->cambiarSupervisor($area, $supervisor, null);

        $estado = $this->servicio()->estado($area);
        $candidatos = collect($estado['candidatos'])->keyBy('id');

        $this->assertNull($candidatos[$libre->id]['equipo']);
        $this->assertSame('Equipo Uno', $candidatos[$ocupado->id]['equipo']['nombre']);
        $this->assertFalse($candidatos->has($supervisor->id));
        $this->assertSame($supervisor->id, $estado['area']['supervisor']['id']);
        $this->assertSame([$ocupado->id], collect($estado['equipos'][0]['integrantes'])->pluck('colaborador_id')->all());
    }

    public function test_la_pantalla_y_su_api_exigen_talento_teams_manage(): void
    {
        $sinPermiso = User::find($this->colaborador()->user_id);
        $conPermiso = User::find($this->colaborador()->user_id);
        $conPermiso->givePermissionTo('talento.teams.manage');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($sinPermiso)->getJson('/talento/api/equipos')->assertStatus(403);
        $this->actingAs($sinPermiso)->postJson('/talento/api/equipos', ['area_id' => $this->area()->id, 'nombre' => 'X1'])->assertStatus(403);

        $this->actingAs($conPermiso)->getJson('/talento/api/equipos')->assertOk()->assertJsonStructure(['area' => ['id', 'nombre', 'supervisor'], 'areas', 'equipos', 'candidatos', 'supervisores_posibles']);
        $area = $this->area();
        $this->actingAs($conPermiso)->postJson('/talento/api/equipos', ['area_id' => $area->id, 'nombre' => 'Equipo API'])->assertStatus(201);
        $this->actingAs($conPermiso)->postJson('/talento/api/equipos', ['area_id' => $area->id, 'nombre' => 'equipo api'])
            ->assertStatus(422)->assertJsonPath('message', "Ya hay un equipo «equipo api» en el área «{$area->nombre}».");
    }

    // ── E6: familias de tipos ────────────────────────────────────────────────────────────────

    // 26-nov-2026: el borrador de #1200 E6 se encendió y perdió el «(borrador)» (migración activa_mantenimiento_de_planta_externa).
    public function test_mantenimiento_existe_encendido_con_su_campo_modalidad(): void
    {
        $tipo = TalentoWorkOrderType::where('area', 'planta_externa')->where('name', 'Mantenimiento preventivo y correctivo')->first();

        $this->assertNotNull($tipo, 'Las migraciones crean el tipo de la familia que no lo tenía y lo encienden.');
        $this->assertTrue((bool) $tipo->active);
        $this->assertSame('Mantenimiento preventivo y correctivo', $tipo->familia);
        $this->assertSame(0, (int) $tipo->points);
        $this->assertFalse((bool) $tipo->is_billable);

        $plantilla = TalentoWorkOrderTemplate::where('type_id', $tipo->id)->first();
        $this->assertNotNull($plantilla);
        $this->assertTrue((bool) $plantilla->active);
        $esquema = EsquemaCamposOrden::normalizarEsquema($plantilla->fields);
        $this->assertSame([], $esquema['errors'], 'El campo «Modalidad» respeta el formato de las plantillas.');
        $this->assertSame(['modalidad'], array_column($esquema['fields'], 'key'));
        $campo = $esquema['fields'][0];
        $this->assertSame(['seleccion', 'creacion', true, ['Preventivo', 'Correctivo']], [$campo['type'], $campo['when'], $campo['required'], $campo['options']]);
        // Ya no queda ningún borrador.
        $this->assertSame(0, TalentoWorkOrderType::where('name', 'like', '%(borrador)')->count());
    }

    public function test_la_familia_se_guarda_desde_plantillas_de_orden_y_solo_acepta_las_4(): void
    {
        $admin = User::find($this->colaborador()->user_id);
        $admin->givePermissionTo('talento.work_order_templates.manage');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $proyecto = DB::table('projects')->whereNull('deleted_at')->value('id');
        $nombre = 'Tipo sintético ' . Str::random(6);

        $this->actingAs($admin)->getJson('/talento/api/plantillas-orden/catalogos')
            ->assertOk()->assertJsonPath('familias', TalentoWorkOrderType::FAMILIAS);

        $creado = $this->actingAs($admin)->postJson('/talento/api/plantillas-orden/tipos', [
            'name' => $nombre, 'points' => 0, 'project_id' => $proyecto, 'familia' => 'Obra civil',
        ])->assertStatus(201)->assertJsonPath('familia', 'Obra civil')->json();
        $this->assertSame(TalentoArea::where('nombre', TalentoArea::PLANTA_EXTERNA)->value('id'), (int) TalentoWorkOrderType::find($creado['id'])->talento_area_id,
            'Un tipo nuevo de planta externa queda en su área (E1).');

        $this->actingAs($admin)->putJson("/talento/api/plantillas-orden/tipos/{$creado['id']}", [
            'name' => $nombre, 'points' => 0, 'project_id' => $proyecto, 'familia' => 'Familia inventada',
        ])->assertStatus(422);
        $this->actingAs($admin)->putJson("/talento/api/plantillas-orden/tipos/{$creado['id']}", [
            'name' => $nombre, 'points' => 0, 'project_id' => $proyecto,
        ])->assertOk()->assertJsonPath('familia', 'Obra civil'); // sin enviarla, se conserva
        $this->actingAs($admin)->putJson("/talento/api/plantillas-orden/tipos/{$creado['id']}", [
            'name' => $nombre, 'points' => 0, 'project_id' => $proyecto, 'familia' => null,
        ])->assertOk()->assertJsonPath('familia', null);
    }

    public function test_el_permiso_nuevo_solo_lo_tienen_super_administrator_y_desarrollador(): void
    {
        $roles = DB::table('role_has_permissions as rp')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', 'talento.teams.manage')->pluck('r.name')->sort()->values()->all();

        $esperados = DB::table('roles')->whereIn('name', ['super-administrator', 'DESARROLLADOR'])->pluck('name')->sort()->values()->all();
        $this->assertSame($esperados, $roles);
    }
}
