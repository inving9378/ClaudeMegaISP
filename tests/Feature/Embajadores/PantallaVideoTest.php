<?php

namespace Tests\Feature\Embajadores;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3583: pantalla /embajadores/video sin proveedor ni ruta interna, insignias Bootstrap 5 y duraciones calculadas.
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class PantallaVideoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ?string $appJsProvisional = null;

    protected function setUp(): void
    {
        parent::setUp();
        $js = public_path('js/app.js');
        if (! file_exists($js)) {
            if (! is_dir(dirname($js))) {
                mkdir(dirname($js), 0775, true);
            }
            file_put_contents($js, '');
            $this->appJsProvisional = $js;
        }
    }

    protected function tearDown(): void
    {
        if ($this->appJsProvisional && file_exists($this->appJsProvisional)) {
            @unlink($this->appJsProvisional);
        }
        parent::tearDown();
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        Permission::firstOrCreate(['name' => 'embajadores.view', 'guard_name' => 'web']);
        $u->givePermissionTo('embajadores.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_pantalla_sin_proveedor_ni_ruta_y_con_insignias_bootstrap5(): void
    {
        $r = $this->actingAs($this->usuario())->get('/embajadores/video')->assertOk();

        $r->assertDontSee('OpenAI')
            ->assertDontSee('public/storage')
            ->assertDontSee('badge-secondary')
            ->assertSee('bg-secondary')
            ->assertSee('Video explicativo del programa')
            ->assertSee('Breadcrumb', false);
        // 3.ª sección (inicio 3:06): dura 3:47 hasta el inicio de la 4.ª
        $r->assertSee('3:47');
    }

    public function test_rama_sin_video_en_el_blade_no_enseña_la_ruta(): void
    {
        $blade = file_get_contents(base_path('app/Modules/Addons/Embajadores/views/video/index.blade.php'));
        $this->assertStringContainsString('El video aún no está disponible.', $blade);
        $this->assertStringNotContainsString('public/storage', $blade);
        $this->assertStringNotContainsString('OpenAI', $blade);
    }
}
