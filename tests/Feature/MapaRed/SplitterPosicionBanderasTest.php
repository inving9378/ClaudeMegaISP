<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * #2231 — la posición del splitter en «Banderas»: la migración sube, baja y sube sin tocar los equipos, y se guarda
 * por el mismo camino de la disposición de la caja, con historial. Sin DatabaseTransactions (DDL). Solo megaisp_test.
 */
class SplitterPosicionBanderasTest extends TestCase
{
    public function test_migracion_reversible_y_guardado_con_historial(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_27_231000_add_posicion_banderas_to_mapared_devices.php');
        $now = now()->toDateTimeString();
        $caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'dialog' => 'junction_box', 'data' => '{"name":"Caja A"}',
            'text' => 'Caja A', 'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $m->down();
        $id = DB::table('mapared_devices')->insertGetId([
            'name' => 'Splitter de prueba', 'type' => 'splitter', 'layer_id' => $caja, 'data' => '{"ports":4}',
            'position_x' => 20, 'position_y' => 20, 'created_at' => $now, 'updated_at' => $now,
        ]);
        try {
            $this->assertFalse(Schema::hasColumn('mapared_devices', 'banderas_dx'));
            $m->up();
            $this->assertNull(DB::table('mapared_devices')->where('id', $id)->value('banderas_dx'), 'Sin posición: donde está hoy');

            foreach (['mapa_red_view', 'maps_junction_box_edit'] as $p) {
                Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            }
            $usuario = User::forceCreate(['name' => 'Prueba sp', 'login_user' => 'prueba_sp_2231', 'email' => 'prueba_sp_2231@sistema.local', 'estado' => 'activo']);
            $usuario->givePermissionTo(['mapa_red_view', 'maps_junction_box_edit']);
            $url = "/mapa-red/api/layers/{$caja}/disposicion";
            $this->actingAs($usuario)->putJson($url, ['splitters_banderas' => [['id' => $id, 'dx' => -40, 'dy' => 65]]])->assertOk();
            $fila = DB::table('mapared_devices')->where('id', $id)->first();
            $this->assertSame([-40, 65, 20, 20], [(int) $fila->banderas_dx, (int) $fila->banderas_dy, (int) $fila->position_x, (int) $fila->position_y]);
            $this->assertSame(1, DB::table('mapared_historial')->where('entidad_id', $id)->where('campo', 'banderas_posicion')->count());

            // Deshacer = guardar lo de antes (nulo).
            $this->actingAs($usuario)->putJson($url, ['splitters_banderas' => [['id' => $id, 'dx' => null, 'dy' => null]]])->assertOk();
            $this->assertNull(DB::table('mapared_devices')->where('id', $id)->value('banderas_dx'));
            // Un splitter de otra caja no se mueve.
            $this->actingAs($usuario)->putJson($url, ['splitters_banderas' => [['id' => $id + 999999, 'dx' => 1, 'dy' => 1]]])->assertStatus(422);
            // Tope razonable: una posición absurda (fuera de la caja) no se guarda.
            $this->actingAs($usuario)->putJson($url, ['splitters_banderas' => [['id' => $id, 'dx' => 0, 'dy' => 5000]]])->assertStatus(422);
        } finally {
            if (! Schema::hasColumn('mapared_devices', 'banderas_dx')) {
                $m->up();
            }
            DB::table('mapared_historial')->where('entidad_id', $id)->delete();
            DB::table('mapared_devices')->where('id', $id)->delete();
            DB::table('mapared_layers')->where('id', $caja)->delete();
            User::where('login_user', 'prueba_sp_2231')->get()->each(function ($u) {
                $u->syncPermissions([]);
                $u->forceDelete();
            });
        }
    }
}
