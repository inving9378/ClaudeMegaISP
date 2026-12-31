<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3149 — folio de etiqueta en la caja y reporte en pantalla. Datos genéricos; correr por nombre de archivo. */
class DropPantallasTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(string ...$permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate([
            'name' => 'Prueba drops', 'login_user' => "prueba_drops_{$n}",
            'email' => "prueba_drops_{$n}@sistema.local", 'estado' => 'activo',
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_el_folio_se_guarda_en_mayusculas_y_no_se_repite_en_la_caja(): void
    {
        $a = MapaRedDrop::create(['caja_layer_id' => 990101, 'estado' => 'activo', 'client_id' => 990020]);
        $b = MapaRedDrop::create(['caja_layer_id' => 990101, 'estado' => 'dejado']);
        $this->actingAs($this->usuario('mapa_red_view', 'maps_service_box_edit', 'mapa_red.caja.salida.editar'));

        $this->putJson("/mapa-red/api/drops/{$a->id}/folio", ['folio' => 'et-7'])->assertOk()->assertJson(['folio' => 'ET-7']);
        $this->putJson("/mapa-red/api/drops/{$b->id}/folio", ['folio' => 'ET-7'])->assertStatus(422)
            ->assertJson(['message' => 'Ese folio ya está en uso en esta caja']);

        $r = $this->getJson('/mapa-red/api/cajas/990101/drops')->assertOk()->json();
        $this->assertTrue($r['puede_editar']);
        $this->assertSame(['id', 'salida', 'estado', 'folio', 'historial'], array_keys($r['drops'][0]));
        $this->assertSame(['fecha', 'estado', 'folio', 'servicio'], array_keys($r['drops'][0]['historial'][0]));
    }

    public function test_solo_ver_el_mapa_no_deja_capturar_el_folio(): void
    {
        $a = MapaRedDrop::create(['caja_layer_id' => 990102, 'estado' => 'activo']);
        $this->actingAs($this->usuario('mapa_red_view'));

        $this->putJson("/mapa-red/api/drops/{$a->id}/folio", ['folio' => 'ET-1'])->assertForbidden();
        $this->assertNull($a->fresh()->folio_etiqueta);
        $this->assertFalse($this->getJson('/mapa-red/api/cajas/990102/drops')->assertOk()->json('puede_editar'));
    }

    public function test_el_reporte_suma_los_drops_sin_cliente(): void
    {
        MapaRedDrop::create(['caja_layer_id' => 990103, 'estado' => 'dejado', 'folio_etiqueta' => 'ET-3']);
        MapaRedDrop::create(['caja_layer_id' => 990103, 'estado' => 'activo']);
        $this->actingAs($this->usuario('mapa_red_view'));

        $fila = collect($this->getJson('/mapa-red/api/drops/sin-cliente')->assertOk()->json('filas'))->firstWhere('caja_id', 990103);
        $this->assertSame(1, $fila['drops']);
        $this->assertSame(['ET-3'], $fila['folios']);
    }
}
