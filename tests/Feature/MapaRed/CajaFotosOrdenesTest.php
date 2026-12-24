<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #3256 — fotos de órdenes en las Evidencias de la caja. Datos inventados; solo megaisp_test. */
class CajaFotosOrdenesTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => "Prueba F{$n}", 'login_user' => "prueba_fotord_{$n}", 'email' => "prueba_fotord_{$n}@sistema.local", 'estado' => 'activo']);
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

    private function caja(string $dialog = 'service_box'): int
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());

        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => $dialog, 'data' => '{}', 'text' => 'X']);
    }

    /** Orden antigua ligada a la caja por el puerto del cliente; devuelve su id. */
    private function orden(int $caja, int $cliente, string $programada): int
    {
        DB::table('nomenclatures')->insert(['client_id' => $cliente, 'mapared_layer_id' => $caja, 'name' => "Prueba {$cliente}"]);

        return DB::table('talento_work_orders')->insertGetId(['client_id' => $cliente, 'colaborador_id' => 1, 'type_id' => 1, 'points' => 0,
            'is_billable' => 0, 'status' => 'completed', 'scheduled_at' => $programada, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function foto(int $orden, array $extra = []): int
    {
        return DB::table('talento_work_order_media')->insertGetId($extra + ['work_order_id' => $orden, 'type' => 'completion',
            'file_path' => 'prueba/foto.jpg', 'captured_at' => now(), 'created_at' => now()]);
    }

    private function url(int $caja, int $page = 1): string
    {
        return "/mapa-red/api/cajas/{$caja}/ordenes-fotos?page={$page}";
    }

    public function test_agrupa_por_orden_sin_documentos_ni_firmas_y_pagina(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $caja = $this->caja();
        $firma = DB::table('talento_evidence_types')->insertGetId(['name' => 'Firma de prueba', 'es_firma' => 1]);
        $ids = [];
        foreach (range(1, 6) as $n) {
            $orden = $this->orden($caja, 990500 + $n, "2027-0{$n}-01 10:00:00");
            $ids[$n] = [$orden, $this->foto($orden)];
        }
        $this->foto($ids[6][0], ['type' => 'ine_front']);
        $this->foto($ids[6][0], ['evidence_type_id' => $firma]);
        $this->orden($caja, 990599, '2027-07-01 10:00:00'); // sin fotos: no sale
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->actingAs($this->usuario(['mapa_red_view', 'talento.work_orders.view', 'talento.media.view']));

        $r = $this->getJson($this->url($caja))->assertOk()->json();

        $this->assertSame([6, 6], [$r['total'], $r['total_fotos']]);
        $this->assertCount(5, $r['datos']);
        $this->assertSame("L-{$ids[6][0]}", $r['datos'][0]['ref']);
        $this->assertSame([$ids[6][1]], array_column($r['datos'][0]['fotos'], 'id'));
        $this->assertSame("/talento/media/{$ids[6][1]}", $r['datos'][0]['fotos'][0]['url']);
        $this->assertSame("L-{$ids[1][0]}", $this->getJson($this->url($caja, 2))->json('datos.0.ref'));
    }

    public function test_sin_permiso_de_orden_o_de_fotos_no_sale_ninguna(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $caja = $this->caja('junction_box');
        $orden = DB::table('talento_work_orders')->insertGetId(['client_id' => 990601, 'colaborador_id' => 1, 'type_id' => 1, 'points' => 0,
            'is_billable' => 0, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mapared_orden_elementos')->insert(['orden_tipo' => 'talento_work_order', 'orden_id' => $orden, 'elemento_tipo' => 'layer',
            'elemento_id' => $caja, 'estado' => 'planeado', 'created_at' => now(), 'updated_at' => now()]);
        $this->foto($orden);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        foreach (['talento.work_orders.view', 'talento.media.view'] as $solo) {
            $this->actingAs($this->usuario(['mapa_red_view', $solo]));
            $this->getJson($this->url($caja))->assertOk()->assertJson(['sin_permiso' => true, 'datos' => []]);
        }

        $this->actingAs($this->usuario(['mapa_red_view', 'talento.work_orders.view', 'talento.media.view']));
        $this->assertSame(1, $this->getJson($this->url($caja))->json('total_fotos'));
        $this->getJson($this->url($this->caja('site')))->assertNotFound();
    }
}
