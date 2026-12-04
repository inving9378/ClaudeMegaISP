<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\CarpetasCampoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 3-dic-2026 (jefe de planta externa: «no eliminar, pero que salgan como completadas las tareas y carpetas»): la
 * carpeta con todo cerrado sale completada sola; también se marca a mano y se reabre; completada no recibe pines.
 * Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class CarpetasCompletadasAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private int $categoria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => 'Grupo sintético ' . Str::random(6), 'severidad_sugerida' => 'alta',
            'activo' => true, 'orden' => 999, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Jefe', 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        TalentoColaborador::query()->forceCreate(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa']);
        $jefe = User::find($userId);
        $jefe->givePermissionTo(['talento.work_orders.view', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Sanctum::actingAs($jefe);
    }

    private function pin(int $carpeta): int
    {
        return (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');
    }

    private function carpetaEnLista(int $id): array
    {
        return collect($this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'))->firstWhere('id', $id);
    }

    public function test_con_todo_cerrado_sale_completada_sola_y_un_pin_nuevo_la_reabre(): void
    {
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $this->assertFalse($this->carpetaEnLista($carpeta)['completada'], 'Vacía no está completada');

        $uno = $this->pin($carpeta);
        $dos = $this->pin($carpeta);
        $this->postJson("/talento/api/pines/{$uno}/hecho", ['nota' => 'Ya estaba'])->assertOk();
        $this->assertFalse($this->carpetaEnLista($carpeta)['completada']);

        $this->postJson("/talento/api/pines/{$dos}/hecho")->assertOk();
        $c = $this->carpetaEnLista($carpeta);
        $this->assertTrue($c['completada']);
        $this->assertTrue($c['todo_cerrado']);
        $this->assertNull($c['completada_at']);
        $this->assertCount(2, $c['pines'], 'Los pines cerrados siguen en la carpeta');

        $this->pin($carpeta);
        $this->assertFalse($this->carpetaEnLista($carpeta)['completada']);
    }

    public function test_a_mano_se_completa_no_recibe_pines_y_se_reabre(): void
    {
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Tramo sintético'])->assertCreated()->json('carpeta.id');
        $this->pin($carpeta);

        $r = $this->postJson("/talento/api/carpetas/{$carpeta}/completar")->assertOk();
        $this->assertTrue($r->json('carpeta.completada'));
        $this->assertNotNull($r->json('carpeta.completada_at'));
        $this->assertFalse($r->json('carpeta.todo_cerrado'));
        $this->assertTrue($this->carpetaEnLista($carpeta)['completada'], 'Sigue en la lista, como completada');

        $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.73, 'lng' => -99.09, 'categoria_id' => $this->categoria, 'descripcion' => 'Otro corte', 'foto' => $this->fotoDePin(),
        ])->assertStatus(422);

        $r = $this->postJson("/talento/api/carpetas/{$carpeta}/reabrir")->assertOk();
        $this->assertFalse($r->json('carpeta.completada'));
        $this->pin($carpeta);
    }

    public function test_la_orden_validada_o_eliminada_cuenta_como_cerrada(): void
    {
        $base = ['pines' => [], 'ruta_orden' => null];
        $abierta = ['estado' => 'pendiente', 'orden' => ['estado' => 'Done', 'validada' => false]];
        $validada = ['estado' => 'pendiente', 'orden' => ['estado' => 'Done', 'validada' => true]];
        $eliminada = ['estado' => 'pendiente', 'orden' => ['estado' => 'Eliminada', 'validada' => false]];

        $this->assertFalse(CarpetasCampoService::todoCerrado($base));
        $this->assertFalse(CarpetasCampoService::todoCerrado(['pines' => [$validada, $abierta]] + $base));
        $this->assertTrue(CarpetasCampoService::todoCerrado(['pines' => [$validada, $eliminada, ['estado' => 'descartado', 'orden' => null]]] + $base));
        $this->assertFalse(CarpetasCampoService::todoCerrado(['pines' => [$validada], 'ruta_orden' => ['estado' => 'InProgress', 'validada' => false]]));
        $this->assertTrue(CarpetasCampoService::todoCerrado(['pines' => [], 'ruta_orden' => ['estado' => 'Done', 'validada' => true]]));
    }
}
