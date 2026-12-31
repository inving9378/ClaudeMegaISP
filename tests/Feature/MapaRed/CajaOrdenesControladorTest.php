<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\CajaOrdenesService;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #4350 — endpoints que consumen CajaOrdenesService: PotenciaCajaController@ordenes y
 * CajaComentarioController. Solo lo que no cubren HistorialCajaComentariosTest, PermisoCajaAccionTest
 * ni CajaFotosOrdenesTest. Datos inventados; solo megaisp_test.
 */
class CajaOrdenesControladorTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => "Prueba C{$n}", 'login_user' => "prueba_cordctl_{$n}", 'email' => "prueba_cordctl_{$n}@sistema.local", 'estado' => 'activo']);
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
        $this->mock(AlcanceOrdenesService::class)->shouldReceive('colaboradorIdsVisibles')->andReturn(null);
    }

    private function caja(string $dialog = 'service_box'): int
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());

        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => $dialog, 'data' => '{}', 'text' => 'X']);
    }

    private function comentar(int $caja, int $usuario, string $texto, ?string $retirado = null): int
    {
        return DB::table(CajaOrdenesService::COMENTARIOS)->insertGetId(['layer_id' => $caja, 'caja_tipo' => 'service_box', 'fecha' => '2027-01-05',
            'texto' => $texto, 'usuario_id' => $usuario, 'retirado_at' => $retirado, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function url(int $caja, ?int $id = null): string
    {
        return "/mapa-red/api/cajas/{$caja}/comentarios".($id ? "/{$id}" : '');
    }

    public function test_ordenes_sin_permiso_de_talento_solo_trae_comentarios_y_marca_sin_permiso(): void
    {
        $caja = $this->caja();
        $u = $this->usuario(['mapa_red_view']);
        $this->comentar($caja, $u->id, 'Revisado en sitio');
        $this->actingAs($u);

        $r = $this->getJson("/mapa-red/api/cajas/{$caja}/ordenes")->assertOk()->json();

        $this->assertTrue($r['sin_permiso']);
        $this->assertFalse($r['puede_comentar']);
        $this->assertSame(0, $r['total_ordenes']);
        $this->assertSame('service_box', $r['caja_tipo']);
        $this->assertSame('Revisado en sitio', $r['datos'][0]['comentario']['texto']);
    }

    public function test_ordenes_pagina_de_a_20_y_puede_comentar_segun_el_tipo_de_caja(): void
    {
        $caja = $this->caja();
        $u = $this->usuario(['mapa_red_view', 'maps_service_box_edit', 'talento.work_orders.view']);
        foreach (range(1, 22) as $n) {
            $this->comentar($caja, $u->id, "Nota {$n}");
        }
        $this->actingAs($u);

        $p1 = $this->getJson("/mapa-red/api/cajas/{$caja}/ordenes")->assertOk()->json();
        $p2 = $this->getJson("/mapa-red/api/cajas/{$caja}/ordenes?page=2")->json();
        $cero = $this->getJson("/mapa-red/api/cajas/{$caja}/ordenes?page=0")->json();

        $this->assertFalse($p1['sin_permiso']);
        $this->assertTrue($p1['puede_comentar']);
        $this->assertSame([22, 20, 2, 1], [$p1['total'], count($p1['datos']), count($p2['datos']), $cero['pagina']]);

        // El permiso de editar cajas de servicio no alcanza para una caja de empalme.
        $empalme = $this->caja('junction_box');
        $this->assertFalse($this->getJson("/mapa-red/api/cajas/{$empalme}/ordenes")->json('puede_comentar'));
    }

    public function test_comentar_valida_texto_y_fecha(): void
    {
        $caja = $this->caja();
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_service_box_edit']));

        $this->postJson($this->url($caja), ['texto' => '', 'fecha' => '2027-01-05'])->assertStatus(422);
        $this->postJson($this->url($caja), ['texto' => 'Algo', 'fecha' => '05/01/2027'])->assertStatus(422);
        $this->postJson($this->url($caja), ['texto' => str_repeat('a', 2001), 'fecha' => '2027-01-05'])->assertStatus(422);
        $this->assertSame(0, DB::table(CajaOrdenesService::COMENTARIOS)->where('layer_id', $caja)->count());
    }

    public function test_comentar_en_una_capa_que_no_es_caja_o_no_existe_da_404(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_service_box_edit', 'maps_junction_box_edit']));

        $this->postJson($this->url($this->caja('pole')), ['texto' => 'Algo', 'fecha' => '2027-01-05'])->assertNotFound();
        $this->postJson($this->url(999999999), ['texto' => 'Algo', 'fecha' => '2027-01-05'])->assertNotFound();
    }

    public function test_comentar_ligado_a_una_orden_exige_permiso_de_talento_y_que_la_orden_sea_de_la_caja(): void
    {
        $caja = $this->caja();
        $datos = ['texto' => 'Sobre la orden', 'fecha' => '2027-01-05', 'orden' => 'L-999999999'];

        $this->actingAs($this->usuario(['mapa_red_view', 'maps_service_box_edit']));
        $this->postJson($this->url($caja), $datos)->assertForbidden();

        $this->actingAs($this->usuario(['mapa_red_view', 'maps_service_box_edit', 'talento.work_orders.view']));
        $this->postJson($this->url($caja), $datos)->assertStatus(422);
        $this->assertSame(0, DB::table(CajaOrdenesService::COMENTARIOS)->where('layer_id', $caja)->count());
    }

    public function test_comentario_nuevo_guarda_autor_tipo_y_texto_sin_espacios_sobrantes(): void
    {
        $caja = $this->caja();
        $u = $this->usuario(['mapa_red_view', 'maps_service_box_edit']);
        $this->actingAs($u);

        $id = $this->postJson($this->url($caja), ['texto' => '  Con espacios  ', 'fecha' => '2027-01-05'])->assertCreated()->json('id');

        $f = DB::table(CajaOrdenesService::COMENTARIOS)->find($id);
        $this->assertSame(['Con espacios', 'service_box', $u->id], [$f->texto, $f->caja_tipo, (int) $f->usuario_id]);
        $this->assertNull($f->orden_id);
    }

    public function test_editar_o_quitar_un_comentario_retirado_o_de_otra_caja_da_404(): void
    {
        $caja = $this->caja();
        $otra = $this->caja();
        $u = $this->usuario(['mapa_red_view', 'maps_service_box_edit']);
        $retirado = $this->comentar($caja, $u->id, 'Ya retirado', now()->toDateTimeString());
        $deOtra = $this->comentar($otra, $u->id, 'En otra caja');
        $this->actingAs($u);

        $this->putJson($this->url($caja, $retirado), ['texto' => 'X', 'fecha' => '2027-01-05'])->assertNotFound();
        $this->deleteJson($this->url($caja, $retirado))->assertNotFound();
        $this->putJson($this->url($caja, $deOtra), ['texto' => 'X', 'fecha' => '2027-01-05'])->assertNotFound();
        $this->assertSame('En otra caja', DB::table(CajaOrdenesService::COMENTARIOS)->find($deOtra)->texto);
    }
}
