<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #4281 — ConvertirRedPrincipalController: respuesta OK, validación e idempotencia. Correr SOLO por nombre de archivo. */
class ConvertirRedPrincipalControllerTest extends TestCase
{
    use DatabaseTransactions;

    private int $proyecto;

    private function preparar(): User
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CONVERTIR', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        foreach (['mapa_red_view', 'mapared_convertir_red'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba convertir', 'login_user' => 'prueba_convertir_red',
            'email' => 'prueba_convertir_red@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view', 'mapared_convertir_red');
        $this->actingAs($u);

        return $u;
    }

    private function poste(string $clasificacion = 'project', bool $conCoords = true): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'pole', 'icon' => '', 'label' => 'name', 'project_id' => $this->proyecto,
            'classification' => $clasificacion, 'coords' => json_encode($conCoords ? ['lat' => 19.4, 'lng' => -99.1] : []),
            'data' => json_encode(['name' => 'P']), 'text' => 'P', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_convertir_ok_es_idempotente_y_se_puede_revertir(): void
    {
        $u = $this->preparar();
        $layer = $this->poste();
        $url = "/mapa-red/api/ordenes/task/501/elementos/{$layer}/convertir";

        $this->postJson($url)->assertOk()->assertJson(['ok' => true, 'cambio' => true, 'estado_previo' => 'project']);
        $this->assertSame('network', DB::table('mapared_layers')->where('id', $layer)->value('classification'));
        $this->assertDatabaseHas('mapared_orden_elementos', [
            'orden_tipo' => 'task', 'orden_id' => 501, 'elemento_id' => $layer, 'estado' => 'convertido', 'convertido_por' => $u->id,
        ]);

        // Segunda vez: sin cambio y sin duplicar el vínculo.
        $this->postJson($url)->assertOk()->assertJson(['ok' => true, 'cambio' => false]);
        $this->assertSame(1, DB::table('mapared_orden_elementos')->where('elemento_id', $layer)->count());

        $this->getJson('/mapa-red/api/ordenes/task/501/elementos')->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('elementos.0.elemento_id', $layer)->assertJsonPath('elementos.0.estado', 'convertido');

        $this->postJson("/mapa-red/api/ordenes/task/501/elementos/{$layer}/revertir")->assertOk()->assertJson(['ok' => true, 'cambio' => true]);
        $this->assertSame('project', DB::table('mapared_layers')->where('id', $layer)->value('classification'));
        $this->assertDatabaseHas('mapared_orden_elementos', ['elemento_id' => $layer, 'estado' => 'revertido']);
    }

    public function test_validaciones_y_rechazos(): void
    {
        $this->preparar();
        $layer = $this->poste();

        $this->postJson("/mapa-red/api/ordenes/inventada/1/elementos/{$layer}/convertir")
            ->assertStatus(422)->assertJson(['ok' => false, 'motivo' => 'orden_tipo_invalido']);
        $this->getJson('/mapa-red/api/ordenes/inventada/1/elementos')->assertStatus(422)->assertJson(['motivo' => 'orden_tipo_invalido']);

        $this->postJson('/mapa-red/api/ordenes/task/501/elementos/999999999/convertir')
            ->assertStatus(422)->assertJson(['ok' => false, 'motivo' => 'elemento_no_existe']);

        $sinCoords = $this->poste('project', false);
        $this->postJson("/mapa-red/api/ordenes/task/501/elementos/{$sinCoords}/convertir")
            ->assertStatus(422)->assertJson(['motivo' => 'sin_coordenadas']);

        // Elemento ya ligado a otra orden vigente.
        $this->postJson("/mapa-red/api/ordenes/task/501/elementos/{$layer}/convertir")->assertOk();
        $this->postJson("/mapa-red/api/ordenes/task/502/elementos/{$layer}/convertir")
            ->assertStatus(409)->assertJson(['motivo' => 'elemento_en_otra_orden']);

        // Revertir sin vínculo.
        $this->postJson("/mapa-red/api/ordenes/task/777/elementos/{$layer}/revertir")
            ->assertStatus(404)->assertJson(['motivo' => 'sin_vinculo']);
    }

    public function test_sin_permiso_no_entra(): void
    {
        $this->preparar();
        $layer = $this->poste();
        $sin = User::forceCreate(['name' => 'Prueba sin permiso', 'login_user' => 'prueba_convertir_sin',
            'email' => 'prueba_convertir_sin@sistema.local', 'estado' => 'activo']);
        $sin->givePermissionTo('mapa_red_view');
        $this->actingAs($sin);

        $this->postJson("/mapa-red/api/ordenes/task/501/elementos/{$layer}/convertir")->assertForbidden();
        $this->assertSame('project', DB::table('mapared_layers')->where('id', $layer)->value('classification'));
    }
}
