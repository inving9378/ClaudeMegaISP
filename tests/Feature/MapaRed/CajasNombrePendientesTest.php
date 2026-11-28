<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1650 — pendientes de nombre de caja: proponer no escribe; PUT escribe con historial; 409/422/403. Datos sintéticos. */
class CajasNombrePendientesTest extends TestCase
{
    use DatabaseTransactions;

    private int $a;
    private int $b;
    private int $libre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->a = $this->caja('service_box', 'Z7C1');
        $this->b = $this->caja('junction_box', 'Z7C2');
        $this->libre = $this->caja('service_box', 'nombre libre');
    }

    private function caja(string $dialog, string $nombre): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => $dialog, 'data' => json_encode(['name' => $nombre]),
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba nombre caja', 'login_user' => "prueba_nombre_caja_{$n}", 'email' => "prueba_nombre_caja_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_proponer_no_escribe_y_lista_la_caja_sin_patron(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $antes = DB::table('mapared_layers')->orderBy('id')->get()->toArray();
        $r = $this->getJson('/mapa-red/api/cajas/pendientes-nombre?por_pagina=100')->assertOk();
        $fila = collect($r->json('items'))->firstWhere('caja_id', $this->libre);
        $this->assertSame('sin_patron', $fila['motivo']);
        // La lista no infiere la zona (recorre la ruta de luz): queda para pedirla caja por caja.
        $this->assertTrue($fila['propuesta_bajo_pedido']);
        $this->assertNull($fila['zona_sin_determinar']);
        $this->assertNull($fila['propuesta']);

        $p = $this->getJson("/mapa-red/api/cajas/{$this->libre}/propuesta-nombre")->assertOk();
        $p->assertJsonPath('zona_sin_determinar', true)->assertJsonPath('propuesta', null);
        // Con patrón: la zona sale de su nombre y propone el siguiente libre de la zona (Z7C1 y Z7C2 existen).
        $this->getJson("/mapa-red/api/cajas/{$this->a}/propuesta-nombre")->assertOk()->assertJsonPath('propuesta', 'Z7C3');
        $sitio = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => 'x', 'text' => 's', 'icon' => 'x', 'label' => 'x', 'coords' => '[]', 'dialog' => 'site', 'data' => '{}']);
        $this->getJson("/mapa-red/api/cajas/{$sitio}/propuesta-nombre")->assertStatus(422);
        $this->assertEquals($antes, DB::table('mapared_layers')->where('id', '<>', $sitio)->orderBy('id')->get()->toArray());
    }

    public function test_put_con_permiso_escribe_y_deja_historial(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/cajas/{$this->libre}/nombre", ['nombre' => 'z7c3'])->assertOk()->assertJsonPath('nombre', 'Z7C3');
        $capa = DB::table('mapared_layers')->where('id', $this->libre)->first();
        $this->assertSame('Z7C3', json_decode($capa->data, true)['name']);
        $this->assertSame('Z7C3', $capa->text);
        $this->assertTrue(DB::table('mapared_historial')->where('entidad_id', $this->libre)->where('campo', 'name')->exists());
    }

    public function test_repetido_en_la_zona_da_409_y_formato_invalido_422(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/cajas/{$this->libre}/nombre", ['nombre' => 'Z7C1'])->assertStatus(409)->assertJsonPath('caja_id', $this->a);
        $this->putJson("/mapa-red/api/cajas/{$this->libre}/nombre", ['nombre' => 'cualquiera'])->assertStatus(422);
    }

    public function test_sin_permiso_de_edicion_da_403(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->putJson("/mapa-red/api/cajas/{$this->libre}/nombre", ['nombre' => 'Z7C9'])->assertStatus(403);
        $this->assertSame('nombre libre', json_decode(DB::table('mapared_layers')->where('id', $this->libre)->value('data'), true)['name']);
    }
}
