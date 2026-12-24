<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #3231 — comentarios del Historial de la caja. Datos inventados; solo megaisp_test. */
class HistorialCajaComentariosTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => "Prueba H{$n}", 'login_user' => "prueba_hist_{$n}", 'email' => "prueba_hist_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // El alcance por equipo tiene sus propias pruebas; aquí se ven todas las órdenes.
        $this->mock(AlcanceOrdenesService::class)->shouldReceive('colaboradorIdsVisibles')->andReturn(null);
    }

    private function editor(): User
    {
        return $this->usuario(['mapa_red_view', 'maps_service_box_edit', 'talento.work_orders.view']);
    }

    private function caja(string $dialog = 'service_box'): int
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());

        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => $dialog, 'data' => '{}', 'text' => 'X']);
    }

    private function url(int $caja, ?int $id = null): string
    {
        return "/mapa-red/api/cajas/{$caja}/comentarios".($id ? "/{$id}" : '');
    }

    /** Orden antigua ligada a la caja por el puerto (nomenclatura) del cliente. */
    private function orden(int $caja, string $programada): string
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $cmi = DB::table('client_main_information')->insertGetId(['client_id' => 990001, 'name' => 'Prueba']);
        DB::table('nomenclatures')->insert(['client_id' => 990001, 'mapared_layer_id' => $caja, 'name' => 'Prueba']);
        $id = DB::table('talento_work_orders')->insertGetId(['client_id' => 990001, 'colaborador_id' => 1, 'type_id' => 1, 'points' => 0, 'is_billable' => 0,
            'status' => 'completed', 'notes' => 'Revisión de prueba', 'scheduled_at' => $programada, 'created_at' => now(), 'updated_at' => now()]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        return "L-{$id}";
    }

    /** Cliente y ficha con ids desfasados; la ficha usa el id que le tocaría a OTRO cliente. */
    private function cliente(int $clientId, int $fichaId): void
    {
        DB::table('client_main_information')->insert(['id' => $fichaId, 'client_id' => $clientId, 'name' => 'Prueba']);
    }

    /** @return array{string,string} referencias de la orden nueva (por ficha) y la antigua (por cliente) */
    private function ordenesDe(int $clientId, int $fichaId): array
    {
        $tarea = DB::table('tasks')->insertGetId(['title' => 'Prueba', 'talento_type_id' => 1, 'client_main_information_id' => $fichaId,
            'start_date' => '2027-04-01', 'created_at' => now(), 'updated_at' => now()]);
        $antigua = DB::table('talento_work_orders')->insertGetId(['client_id' => $clientId, 'colaborador_id' => 1, 'type_id' => 1,
            'points' => 0, 'is_billable' => 0, 'status' => 'completed', 'scheduled_at' => '2027-03-01 10:00:00',
            'created_at' => now(), 'updated_at' => now()]);

        return ["T-{$tarea}", "L-{$antigua}"];
    }

    public function test_cliente_y_ficha_con_ids_distintos_solo_salen_las_ordenes_de_su_cliente(): void
    {
        $caja = $this->caja();
        $this->actingAs($this->editor());

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->cliente(990101, 990202); // el de la caja
        $this->cliente(990202, 990303); // otro: su cliente.id es la ficha.id del de la caja
        $this->cliente(990303, 990101); // otro: su ficha.id es el cliente.id del de la caja
        DB::table('nomenclatures')->insert(['client_id' => 990101, 'mapared_layer_id' => $caja, 'name' => 'Prueba']);
        $propias = $this->ordenesDe(990101, 990202);
        $this->ordenesDe(990202, 990303);
        $this->ordenesDe(990303, 990101);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $h = $this->historial($caja);
        $this->assertSame($propias, array_column($h['datos'], 'ref'));
        $this->assertSame(2, $h['total_ordenes']);
    }

    private function historial(int $caja): array
    {
        return $this->getJson("/mapa-red/api/cajas/{$caja}/ordenes")->assertOk()->json();
    }

    public function test_comentario_con_fecha_pasada_se_ordena_por_fecha_con_las_ordenes(): void
    {
        $caja = $this->caja();
        $this->actingAs($this->editor());
        $ref = $this->orden($caja, '2027-03-10 10:00:00');

        $this->postJson($this->url($caja), ['texto' => 'Nota vieja', 'fecha' => '2027-01-05'])->assertStatus(201);
        $this->postJson($this->url($caja), ['texto' => 'Nota nueva', 'fecha' => '2027-05-20'])->assertStatus(201);

        $h = $this->historial($caja);
        $this->assertSame(['2027-05-20', '2027-03-10', '2027-01-05'], array_column($h['datos'], 'fecha'));
        $this->assertSame(['comentario', 'orden', 'comentario'], array_column($h['datos'], 'tipo'));
        $this->assertSame($ref, $h['datos'][1]['ref']);
        $this->assertSame(0, $h['datos'][1]['evidencias']);
        $this->assertNull($h['datos'][1]['valido']);
        $this->assertTrue($h['puede_comentar']);
        $this->assertSame(1, $h['total_ordenes']);
    }

    public function test_comentario_ligado_a_orden_va_dentro_del_renglon(): void
    {
        $caja = $this->caja();
        $this->actingAs($this->editor());
        $ref = $this->orden($caja, '2027-03-10 10:00:00');

        $this->postJson($this->url($caja), ['texto' => 'De esa orden', 'fecha' => '2027-03-11', 'orden' => $ref])->assertStatus(201);
        $this->postJson($this->url($caja), ['texto' => 'Ajena', 'fecha' => '2027-03-11', 'orden' => 'L-999999'])->assertStatus(422);

        $h = $this->historial($caja);
        $this->assertSame(1, $h['total']);
        $this->assertSame('De esa orden', $h['datos'][0]['comentarios'][0]['texto']);
    }

    public function test_sin_permiso_de_editar_la_caja_no_comenta(): void
    {
        $caja = $this->caja();
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->postJson($this->url($caja), ['texto' => 'x', 'fecha' => '2027-01-05'])->assertForbidden();
        $this->assertSame(0, DB::table('mapared_caja_comentarios')->where('layer_id', $caja)->count());
        $h = $this->historial($caja);
        $this->assertFalse($h['puede_comentar']);
        $this->assertTrue($h['sin_permiso']);
    }

    public function test_solo_el_autor_edita_y_quitar_no_borra(): void
    {
        $caja = $this->caja();
        $autor = $this->editor();
        $this->actingAs($autor);
        $id = $this->postJson($this->url($caja), ['texto' => 'Original', 'fecha' => '2027-01-05'])->assertStatus(201)->json('id');

        $this->actingAs($this->editor());
        $this->putJson($this->url($caja, $id), ['texto' => 'Otro', 'fecha' => '2027-01-05'])->assertForbidden();
        $this->deleteJson($this->url($caja, $id))->assertForbidden();

        $this->actingAs($autor);
        $this->putJson($this->url($caja, $id), ['texto' => 'Corregido', 'fecha' => '2027-01-06'])->assertOk();
        $this->deleteJson($this->url($caja, $id))->assertOk();

        $f = DB::table('mapared_caja_comentarios')->find($id);
        $this->assertSame('Corregido', $f->texto);
        $this->assertNotNull($f->retirado_at);
        $this->assertSame((int) $autor->id, (int) $f->retirado_por);
        $this->assertNotNull($this->historial($caja)['datos'][0]['comentario']['retirado_por']);
        $this->putJson($this->url($caja, $id), ['texto' => 'z', 'fecha' => '2027-01-06'])->assertNotFound();
    }

    public function test_caja_de_empalme_lista_ordenes_ligadas_y_fusiones_con_fecha_y_responsable(): void
    {
        $caja = $this->caja('junction_box');
        $editor = $this->usuario(['mapa_red_view', 'maps_junction_box_edit', 'talento.work_orders.view']);
        $this->actingAs($editor);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        [$tarea, $antigua] = $this->ordenesDe(990401, 990402);
        foreach ([['task', $tarea, 'vinculado'], ['talento_work_order', $antigua, 'revertido']] as [$tipo, $ref, $estado]) {
            DB::table('mapared_orden_elementos')->insert(['orden_tipo' => $tipo, 'orden_id' => (int) substr($ref, 2),
                'elemento_tipo' => 'layer', 'elemento_id' => $caja, 'estado' => $estado]);
        }
        foreach ([[$editor->id, '2027-02-02 09:00:00'], [$editor->id, '2027-02-02 11:00:00'], [null, '2027-02-03 09:00:00'], [$editor->id, null]] as [$quien, $cuando]) {
            DB::table('mapared_caja_empalmes')->insert(['layer_id' => $caja, 'union' => 'fusion', 'tipo' => 'fusion', 'medido_por' => $quien, 'medido_en' => $cuando]);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->postJson($this->url($caja), ['texto' => 'En empalme', 'fecha' => '2027-01-05'])->assertStatus(201);

        $h = $this->historial($caja);
        $this->assertSame('junction_box', $h['caja_tipo']);
        $this->assertSame(['orden', 'fusion', 'comentario'], array_column($h['datos'], 'tipo'));
        $this->assertSame($tarea, $h['datos'][0]['ref']);
        $this->assertSame(2, $h['datos'][1]['total']);
        $this->assertTrue($h['puede_comentar']);
        $this->assertSame('junction_box', DB::table('mapared_caja_comentarios')->where('layer_id', $caja)->value('caja_tipo'));
    }

    public function test_cada_caja_exige_su_propio_permiso_de_edicion(): void
    {
        $empalme = $this->caja('junction_box');
        $servicio = $this->caja();
        $nota = ['texto' => 'x', 'fecha' => '2027-01-05'];

        $this->actingAs($this->editor());
        $this->postJson($this->url($empalme), $nota)->assertForbidden();
        $this->assertFalse($this->historial($empalme)['puede_comentar']);

        $this->actingAs($this->usuario(['mapa_red_view', 'maps_junction_box_edit']));
        $this->postJson($this->url($servicio), $nota)->assertForbidden();
        $this->postJson($this->url($this->caja('pole')), $nota)->assertNotFound();
    }
}
