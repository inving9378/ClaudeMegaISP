<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use App\Modules\Addons\PortalCliente\Models\AparienciaImagen;
use App\Modules\Addons\PortalCliente\Models\AppPromocion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Promociones de la app de clientes (25-nov-2026): alta con permiso, lo que la app lee (solo vigentes, en orden) y la
 * imagen que solo se sirve mientras la promoción esté vigente. DatabaseTransactions y disco falso.
 */
class PromocionesAppTest extends PortalTestCase
{
    private const BASE = '/configuracion/portal-cliente/promociones';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Storage::fake('local');
        config(['portalcliente.apariencia.disco' => 'local']);
        AppPromocion::query()->delete();
    }

    private function usuario(array $permisos = []): User
    {
        $usuario = User::findOrFail(DB::table('users')->insertGetId([
            'name' => 'Prueba Promociones', 'login_user' => 'prueba_promos_' . Str::random(8),
            'email' => Str::random(8) . '@promociones.test', 'password' => bcrypt(Str::random(32)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        foreach ($permisos as $p) {
            $usuario->givePermissionTo("portal-cliente.promociones.{$p}");
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $usuario->fresh();
    }

    private function imagen(int $ancho = 1200, int $alto = 400): UploadedFile
    {
        $gd = imagecreatetruecolor($ancho, $alto);
        imagefilledrectangle($gd, 10, 10, (int) ($ancho / 2), (int) ($alto / 2), imagecolorallocate($gd, 0, 140, 255));
        $ruta = tempnam(sys_get_temp_dir(), 'promo');
        imagepng($gd, $ruta);
        imagedestroy($gd);

        return new UploadedFile($ruta, 'promo.png', null, null, true);
    }

    private function alta(User $u, array $campos)
    {
        return $this->actingAs($u)->post(self::BASE, $campos + ['archivo' => $this->imagen()], ['Accept' => 'application/json']);
    }

    public function test_dar_de_alta_pide_permiso_de_editar(): void
    {
        $this->actingAs($this->usuario())->get(self::BASE . '/lista')->assertForbidden();
        $this->actingAs($this->usuario(['ver']))->getJson(self::BASE . '/lista')->assertOk()->assertJsonPath('puede_editar', false);
        $this->alta($this->usuario(['ver']), ['titulo' => 'No pasa'])->assertForbidden();

        $this->alta($this->usuario(['ver', 'editar']), ['titulo' => 'Doble de velocidad', 'al_abrir' => 1, 'activa' => 1])
            ->assertOk()->assertJsonPath('promocion.titulo', 'Doble de velocidad')->assertJsonPath('promocion.vigente', true);
        $this->assertSame(1, AppPromocion::count());
        $this->assertSame('promocion', AppPromocion::first()->imagen->tipo);
    }

    public function test_valida_imagen_fechas_y_enlace(): void
    {
        $u = $this->usuario(['ver', 'editar']);
        $this->actingAs($u)->post(self::BASE, ['titulo' => 'Sin imagen'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('archivo');
        $this->actingAs($u)->post(self::BASE, ['titulo' => 'Chica', 'archivo' => $this->imagen(600, 200)], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->alta($u, ['titulo' => 'Fechas', 'desde' => '2026-12-10', 'hasta' => '2026-12-01'])
            ->assertStatus(422)->assertJsonValidationErrors('hasta');
        foreach (['javascript:alert(1)', 'http://inseguro.test', '//otro.test/x', 'servicios'] as $malo) {
            $this->alta($u, ['titulo' => 'Enlace', 'enlace' => $malo])->assertStatus(422)->assertJsonValidationErrors('enlace');
        }
        foreach (['/servicios', 'https://meganet.example/promo'] as $bueno) {
            $this->alta($u, ['titulo' => 'Enlace', 'enlace' => $bueno])->assertOk();
        }
    }

    public function test_la_app_recibe_solo_las_vigentes_en_orden_y_su_imagen(): void
    {
        $u = $this->usuario(['ver', 'editar']);
        $hoy = now()->toDateString();
        $this->alta($u, ['titulo' => 'Segunda', 'orden' => 2, 'activa' => 1]);
        $this->alta($u, ['titulo' => 'Primera', 'orden' => 1, 'al_abrir' => 1, 'enlace' => '/servicios', 'activa' => 1, 'hasta' => $hoy]);
        $this->alta($u, ['titulo' => 'Apagada', 'activa' => 0]);
        $this->alta($u, ['titulo' => 'Programada', 'desde' => now()->addDay()->toDateString(), 'activa' => 1]);
        $this->alta($u, ['titulo' => 'Vencida', 'hasta' => now()->subDay()->toDateString(), 'activa' => 1]);

        $app = $this->getJson('/portal/app/promociones')->assertOk();
        $this->assertSame(['Primera', 'Segunda'], array_column($app->json('promociones'), 'titulo'));
        $primera = $app->json('promociones.0');
        $this->assertTrue($primera['al_abrir']);
        $this->assertSame('/servicios', $primera['enlace']);
        $this->assertStringEndsWith('/portal/app/promociones/imagen/' . AppPromocion::where('titulo', 'Primera')->first()->imagen->uuid, $primera['imagen_url']);

        $this->get(parse_url($primera['imagen_url'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $apagada = AppPromocion::where('titulo', 'Apagada')->first()->imagen->uuid;
        $this->get("/portal/app/promociones/imagen/{$apagada}")->assertNotFound();
        $logo = AparienciaImagen::where('tipo', '!=', 'promocion')->value('uuid') ?? (string) Str::uuid();
        $this->get("/portal/app/promociones/imagen/{$logo}")->assertNotFound();
    }

    public function test_guarda_a_quien_va_y_cada_lista_vacia_es_para_todos(): void
    {
        $u = $this->usuario(['ver', 'editar']);

        $this->alta($u, ['titulo' => 'Mala', 'segmentos' => ['NO-EXISTE']])->assertStatus(422)->assertJsonValidationErrors('segmentos.0');
        $id = $this->alta($u, ['titulo' => 'Para PyME', 'segmentos' => ['PYME'], 'estados_pago' => ['con_adeudo']])
            ->assertOk()
            ->assertJsonPath('promocion.segmentos', ['PYME'])
            ->assertJsonPath('promocion.estados_pago', ['con_adeudo'])
            ->assertJsonPath('promocion.general', false)
            ->json('promocion.id');
        // Lista vacía se guarda NULL: así la buscan las pantallas sin sesión (solo generales).
        $this->assertNull(DB::table('portal_app_promociones')->where('id', $id)->value('servicios'));
        $this->alta($u, ['titulo' => 'General'])->assertOk()->assertJsonPath('promocion.general', true);

        $this->actingAs($u)->getJson(self::BASE . '/lista')->assertOk()
            ->assertJsonStructure(['audiencias' => ['segmentos', 'estados_pago', 'servicios']]);
    }

    public function test_cambiar_la_imagen_borra_la_anterior_y_borrar_quita_todo(): void
    {
        $u = $this->usuario(['ver', 'editar']);
        $id = $this->alta($u, ['titulo' => 'Con imagen', 'activa' => 1])->json('promocion.id');
        $vieja = AppPromocion::find($id)->imagen;

        $this->actingAs($u)->post(self::BASE . "/{$id}", ['titulo' => 'Con imagen nueva', 'activa' => 1, 'archivo' => $this->imagen()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('promocion.titulo', 'Con imagen nueva');
        $this->assertNull(AparienciaImagen::find($vieja->id));
        Storage::disk('local')->assertMissing($vieja->ruta);

        // Sin archivo, el cambio conserva la imagen.
        $actual = AppPromocion::find($id)->imagen_id;
        $this->actingAs($u)->post(self::BASE . "/{$id}", ['titulo' => 'Solo texto', 'activa' => 0], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('promocion.activa', false);
        $this->assertSame($actual, AppPromocion::find($id)->imagen_id);

        $this->actingAs($u)->deleteJson(self::BASE . "/{$id}")->assertOk();
        $this->assertNull(AppPromocion::find($id));
        $this->assertNull(AparienciaImagen::find($actual));
    }
}
