<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedEvidencia;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #2360 — evidencias fotográficas del mapa (imágenes sintéticas). */
class EvidenciasApiTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba E', 'login_user' => "prueba_evid_{$n}", 'email' => "prueba_evid_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function capa(): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => 'service_box', 'data' => '{}', 'text' => 'X']);
    }

    public function test_subir_listar_servir_y_borrado_logico(): void
    {
        Storage::fake('fotos_privadas');
        $id = $this->capa();
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_junction_box_edit']));

        $r = $this->postJson("/mapa-red/api/evidencias/caja_empalme/{$id}", [
            'fotos' => [UploadedFile::fake()->image('a.jpg', 2400, 1200), UploadedFile::fake()->image('b.png', 400, 300)],
            'tipo_evidencia' => 'despues',
        ]);
        $r->assertStatus(201)->assertJsonCount(2, 'creadas');

        $ev = MapaRedEvidencia::firstOrFail();
        Storage::disk('fotos_privadas')->assertExists($ev->path);
        Storage::disk('fotos_privadas')->assertExists($ev->thumb_path);
        [$w] = getimagesize(Storage::disk('fotos_privadas')->path($ev->path));
        $this->assertLessThanOrEqual(1600, $w);

        $this->getJson("/mapa-red/api/evidencias/caja_empalme/{$id}")->assertOk()->assertJsonCount(2);
        $this->get("/mapa-red/api/evidencias/{$ev->id}/archivo")->assertOk();

        $this->deleteJson("/mapa-red/api/evidencias/{$ev->id}")->assertOk();
        $this->assertSoftDeleted('mapared_evidencias', ['id' => $ev->id]);
        Storage::disk('fotos_privadas')->assertExists($ev->path);
    }

    public function test_rechaza_no_imagen_y_tipo_invalido(): void
    {
        Storage::fake('fotos_privadas');
        $id = $this->capa();
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_junction_box_edit']));

        $this->postJson("/mapa-red/api/evidencias/caja_empalme/{$id}", ['fotos' => [UploadedFile::fake()->createWithContent('x.jpg', 'no soy imagen')]])->assertStatus(422);
        $this->postJson("/mapa-red/api/evidencias/otro/{$id}", ['fotos' => [UploadedFile::fake()->image('a.jpg')]])->assertStatus(404);
        $this->assertSame(0, MapaRedEvidencia::count());
    }

    public function test_solo_ver_no_puede_subir(): void
    {
        Storage::fake('fotos_privadas');
        $id = $this->capa();
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->postJson("/mapa-red/api/evidencias/site/{$id}", ['fotos' => [UploadedFile::fake()->image('a.jpg')]])->assertStatus(403);
        $this->getJson("/mapa-red/api/evidencias/site/{$id}")->assertOk();
    }
}
