<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #3069 — tabla editable de colores por tamaño de cable. Correr por nombre de archivo. */
class ColorTamanoTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/mapa-red/api/catalogos/colores-tamano';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function entra(string ...$permisos): void
    {
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $login = 'prueba_color_tamano_'.count($permisos);
        $u = User::forceCreate(['name' => 'Prueba colores', 'login_user' => $login, 'email' => $login.'@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo($permisos);
        $this->actingAs($u);
    }

    public function test_con_solo_ver_el_mapa_se_leen_los_valores_iniciales_pero_no_se_cambian(): void
    {
        $this->entra('mapa_red_view');

        $filas = collect($this->getJson(self::URL)->assertOk()->json())->pluck('color', 'numero_hilos');
        $this->assertSame('#E53935', $filas[96]);
        $this->assertSame('#1E88E5', $filas[24]);
        $this->assertSame('#212121', $filas[1]);
        $this->assertCount(8, $filas);
        $this->postJson(self::URL, ['numero_hilos' => 6, 'etiqueta' => 'FO6'])->assertForbidden();
    }

    public function test_quien_administra_catalogos_da_de_alta_edita_y_borra(): void
    {
        $this->entra('mapa_red_view', 'mapa_red_catalogo_manage');

        $id = $this->postJson(self::URL, ['numero_hilos' => 6, 'etiqueta' => 'FO6'])->assertCreated()->json('id');
        $this->putJson(self::URL."/{$id}", ['numero_hilos' => 6, 'etiqueta' => 'FO6', 'color' => '#00FF00', 'orden' => 45])->assertOk()->assertJsonPath('color', '#00FF00');
        $this->postJson(self::URL, ['numero_hilos' => 6, 'etiqueta' => 'Otro'])->assertStatus(422);
        $this->putJson(self::URL."/{$id}", ['numero_hilos' => 6, 'etiqueta' => 'FO6', 'color' => 'verde'])->assertStatus(422);
        $this->deleteJson(self::URL."/{$id}")->assertOk();
    }
}
