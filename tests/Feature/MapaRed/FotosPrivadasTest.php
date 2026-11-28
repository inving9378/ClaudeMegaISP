<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedFoto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1732 — fotos en disco privado: sin sesión no se ven, con permiso sí, la subida nueva va al disco privado. */
class FotosPrivadasTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba F', 'login_user' => "prueba_fotos_{$n}", 'email' => "prueba_fotos_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    public function test_subida_nueva_va_al_disco_privado_y_se_sirve_con_permiso_y_bitacora(): void
    {
        Storage::fake('fotos_privadas');
        Storage::fake('public');
        $id = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => 'service_box', 'data' => '{}', 'text' => 'X']);

        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_fotos_subir', 'mapa_red_fotos_ver']));
        $r = $this->postJson("/mapa-red/api/fotos/layer/{$id}", ['foto' => UploadedFile::fake()->image('a.jpg', 400, 300)]);
        $r->assertStatus(201);

        $foto = MapaRedFoto::firstOrFail();
        $this->assertSame('fotos_privadas', $foto->disk);
        Storage::disk('fotos_privadas')->assertExists($foto->path);
        Storage::disk('public')->assertMissing($foto->path);
        $this->assertStringStartsWith('/mapa-red/api/fotos/', $foto->url);

        $this->get($foto->url)->assertOk();
        $this->assertDatabaseHas('activity_log', ['log_name' => 'fotos', 'description' => 'Acceso a foto']);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        auth()->logout();
        $this->getJson($foto->url)->assertStatus(401);
    }

    public function test_sin_permiso_no_se_ve(): void
    {
        Storage::fake('fotos_privadas');
        Storage::disk('fotos_privadas')->put('uploads/task/7/closure/foto_1_abc.jpg', 'x');

        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->getJson('/tareas/7/cierre/foto/foto_1_abc.jpg')->assertStatus(403);

        $this->actingAs($this->usuario(['fotos_cierre_ver']));
        $this->get('/tareas/7/cierre/foto/foto_1_abc.jpg')->assertOk();
        $this->getJson('/tareas/7/cierre/foto/no_valido.jpg')->assertStatus(404);
    }
}
