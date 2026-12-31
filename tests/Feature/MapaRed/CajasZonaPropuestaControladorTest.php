<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #4409 — rutas HTTP de CajasNombreController (propuesta y pendientes): solo lectura. Cajas inventadas; correr por nombre de archivo en megaisp_test. */
class CajasZonaPropuestaControladorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
    }

    private function caja(string $nombre, string $dialog = 'service_box', string $type = 'marker'): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => $type, 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => $dialog, 'data' => json_encode(['name' => $nombre]),
        ]);
    }

    public function test_propuesta_devuelve_el_siguiente_numero_de_la_zona(): void
    {
        $a = $this->caja('QXZ9C1');
        $this->caja('QXZ9C3', 'junction_box');

        $this->getJson("/mapa-red/api/cajas/{$a}/propuesta-nombre")
            ->assertOk()
            ->assertJson(['caja_id' => $a, 'zona' => 'QXZ9', 'propuesta' => 'QXZ9C4', 'zona_sin_determinar' => false]);
    }

    public function test_propuesta_de_algo_que_no_es_caja_responde_422(): void
    {
        $poste = $this->caja('poste', 'pole');

        $this->getJson("/mapa-red/api/cajas/{$poste}/propuesta-nombre")->assertStatus(422);
        $this->getJson('/mapa-red/api/cajas/987654321/propuesta-nombre')->assertStatus(422);
    }

    public function test_pendientes_lista_la_caja_sin_patron_y_no_escribe(): void
    {
        $libre = $this->caja('nombre libre');
        $this->caja('QXZ9C1');
        $antes = DB::table('mapared_layers')->orderBy('id')->get()->toArray();

        $r = $this->getJson('/mapa-red/api/cajas/pendientes-nombre?por_pagina=100')->assertOk();

        $fila = collect($r->json('items'))->firstWhere('caja_id', $libre);
        $this->assertNotNull($fila);
        $this->assertSame('sin_patron', $fila['motivo']);
        $this->assertTrue($fila['propuesta_bajo_pedido']);
        $this->assertEquals($antes, DB::table('mapared_layers')->orderBy('id')->get()->toArray());
    }

    public function test_pendientes_marca_repetida_la_segunda_caja_con_el_mismo_numero(): void
    {
        $a = $this->caja('QXZ9C2');
        $b = $this->caja('QXZ9C2');

        $r = $this->getJson('/mapa-red/api/cajas/pendientes-nombre?por_pagina=100')->assertOk();

        $filas = collect($r->json('items'))->keyBy('caja_id');
        $this->assertFalse($filas->has($a));
        $this->assertSame('repetido', $filas[$b]['motivo']);
    }
}
