<?php

namespace Tests\Feature\Portal;

use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana;
use App\Modules\Addons\PortalCliente\Models\AppLlave;
use App\Modules\Addons\PortalCliente\Models\AppPromocion;
use App\Modules\Addons\PortalCliente\Models\PortalClient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * App de clientes «Mi Meganet» 2.0 (19-dic-2026): API con llave propia, cuenta, facturas, promociones por audiencia y
 * enlace de un solo uso al portal.
 */
class AppClientesApiTest extends PortalTestCase
{
    private const API = '/portal/api/app';

    private const CLAVE = 'TestPassword123!';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('portal_app_promociones')->delete();
    }

    private function entrar(PortalClient $cmi): string
    {
        return $this->postJson(self::API . '/entrar', ['identificador' => (string) $cmi->client_id, 'contrasena' => self::CLAVE])
            ->assertOk()->json('token');
    }

    private function promo(string $titulo, array $audiencia = [], int $orden = 0): int
    {
        $imagen = DB::table('portal_cliente_apariencia_imagenes')->insertGetId([
            'uuid' => (string) Str::uuid(), 'tipo' => 'promocion', 'disco' => 'local', 'ruta' => 'x/' . Str::random(8) . '.png',
            'mime' => 'image/png', 'peso' => 10, 'ancho' => 1200, 'alto' => 400, 'sha256' => hash('sha256', Str::random(16)),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('portal_app_promociones')->insertGetId([
            'titulo' => $titulo, 'imagen_id' => $imagen, 'activa' => true, 'al_abrir' => false, 'orden' => $orden,
            'segmentos'    => isset($audiencia['segmentos']) ? json_encode($audiencia['segmentos']) : null,
            'estados_pago' => isset($audiencia['estados_pago']) ? json_encode($audiencia['estados_pago']) : null,
            'servicios'    => isset($audiencia['servicios']) ? json_encode($audiencia['servicios']) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function internet(int $clientId): void
    {
        $plan = DB::table('internets')->insertGetId([
            'title' => 'Plan prueba 100', 'service_name' => 'prueba', 'price' => 399, 'tax_include' => 0, 'tax' => 0,
            'download_speed' => 102400, 'upload_speed' => 51200, 'guaranteed_speed_limit' => 0, 'priority' => 'normal',
            'aggregation' => 1, 'burst' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_internet_services')->insert([
            'client_id' => $clientId, 'internet_id' => $plan, 'estado' => 'Activo', 'pay_period' => 'mensual',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_entra_con_su_numero_y_la_llave_solo_se_guarda_como_huella(): void
    {
        $cmi = $this->crearClientePortal();

        $r = $this->postJson(self::API . '/entrar', ['identificador' => (string) $cmi->client_id, 'contrasena' => self::CLAVE])
            ->assertOk()
            ->assertJsonPath('cliente.numero', (int) $cmi->client_id);

        $llave = $r->json('token');
        $this->assertSame(64, strlen($llave));
        $this->assertDatabaseHas('portal_app_llaves', ['cliente_portal_id' => $cmi->id, 'huella' => hash('sha256', $llave)]);
        $this->assertDatabaseMissing('portal_app_llaves', ['huella' => $llave]);
    }

    public function test_contrasena_mala_da_422_y_sin_llave_da_401(): void
    {
        $cmi = $this->crearClientePortal();

        $this->postJson(self::API . '/entrar', ['identificador' => (string) $cmi->client_id, 'contrasena' => 'otra'])
            ->assertStatus(422)->assertJsonPath('message', 'Datos incorrectos. Revisa tu número de cliente o correo y tu contraseña.');
        $this->postJson(self::API . '/entrar', ['identificador' => '99999999', 'contrasena' => 'otra'])->assertStatus(422);

        $this->getJson(self::API . '/inicio')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer ' . Str::random(64))->getJson(self::API . '/inicio')->assertStatus(401);
    }

    public function test_la_llave_de_un_cliente_no_abre_las_rutas_de_la_app_de_campo(): void
    {
        $llave = $this->entrar($this->crearClientePortal());

        $this->withHeader('Authorization', "Bearer {$llave}")->getJson('/talento/api/tiempos/mio')->assertStatus(401);
    }

    public function test_inicio_trae_su_cuenta_su_plan_y_solo_las_promociones_que_le_tocan(): void
    {
        $cmi = $this->crearClientePortal();
        $clientId = (int) $cmi->client_id;
        DB::table('client_additional_information')->insert(['client_id' => $clientId, 'tipo_cliente' => 'pyme', 'created_at' => now(), 'updated_at' => now()]);
        $this->crearFactura($clientId, ['estado' => 'Atrasado', 'total' => 250]);
        $this->internet($clientId);

        $general    = $this->promo('General', [], 1);
        $pyme       = $this->promo('PyME', ['segmentos' => ['PYME']], 2);
        $this->promo('Residencial', ['segmentos' => ['RES']], 3);
        $adeudo     = $this->promo('Con adeudo', ['estados_pago' => ['con_adeudo']], 4);
        $this->promo('Al corriente', ['estados_pago' => ['al_corriente']], 5);
        $internet   = $this->promo('Internet', ['servicios' => ['internet']], 6);
        $this->promo('Telefonía', ['servicios' => ['telefonia']], 7);
        $combinada  = $this->promo('PyME con adeudo', ['segmentos' => ['PYME'], 'estados_pago' => ['con_adeudo']], 8);
        $this->promo('PyME al corriente', ['segmentos' => ['PYME'], 'estados_pago' => ['al_corriente']], 9);

        $r = $this->withHeader('Authorization', 'Bearer ' . $this->entrar($cmi))->getJson(self::API . '/inicio')->assertOk();

        $r->assertJsonPath('cliente.segmento.codigo', 'PYME')
            ->assertJsonPath('cuenta.estado_pago', 'con_adeudo')
            ->assertJsonPath('cuenta.texto', 'Tienes 1 factura vencida')
            ->assertJsonPath('cuenta.vencidas.conteo', 1)
            ->assertJsonPath('plan.nombre', 'Plan prueba 100')
            ->assertJsonPath('plan.bajada', '100 Mbps')
            ->assertJsonPath('plan.subida', '50 Mbps');
        $this->assertSame([$general, $pyme, $adeudo, $internet, $combinada], array_column($r->json('promociones'), 'id'));
        $this->assertSame([true, false, false, false, false], array_column($r->json('promociones'), 'general'));
    }

    public function test_bloqueado_y_al_corriente(): void
    {
        $bloqueado = $this->crearClientePortal(['estado' => 'Bloqueado']);
        $alCorriente = $this->crearClientePortal(['estado' => 'Activo']);
        $soloBloqueados = $this->promo('Reactívate', ['estados_pago' => ['bloqueado']]);

        $this->withHeader('Authorization', 'Bearer ' . $this->entrar($bloqueado))->getJson(self::API . '/inicio')
            ->assertJsonPath('cuenta.estado_pago', 'bloqueado')
            ->assertJsonPath('cuenta.texto', 'Tu servicio está suspendido')
            ->assertJsonPath('promociones.0.id', $soloBloqueados);

        $this->withHeader('Authorization', 'Bearer ' . $this->entrar($alCorriente))->getJson(self::API . '/inicio')
            ->assertJsonPath('cuenta.estado_pago', 'al_corriente')
            ->assertJsonPath('cliente.segmento.codigo', 'RES')
            ->assertJsonCount(0, 'promociones');
    }

    public function test_sin_sesion_solo_salen_las_generales(): void
    {
        $general = $this->promo('General');
        $this->promo('Solo bloqueados', ['estados_pago' => ['bloqueado']]);

        $this->getJson('/portal/app/promociones')->assertOk()->assertJsonCount(1, 'promociones')
            ->assertJsonPath('promociones.0.id', $general);
        $this->assertSame(['General'], array_column(app(ConmutadorCampana::class)->promocionesVigentes(), 'titulo'));
    }

    public function test_facturas_solo_las_suyas_con_su_estado(): void
    {
        $cmi = $this->crearClientePortal();
        $otro = $this->crearClientePortal();
        $atrasada = $this->crearFactura((int) $cmi->client_id, ['estado' => 'Atrasado', 'document_date' => '01/12/2026']);
        $pagada = $this->crearFactura((int) $cmi->client_id, ['estado' => 'Pagado', 'document_date' => '01/11/2026']);
        $ajena = $this->crearFactura((int) $otro->client_id);
        $llave = $this->entrar($cmi);

        $r = $this->withHeader('Authorization', "Bearer {$llave}")->getJson(self::API . '/facturas')->assertOk();
        $this->assertSame([$atrasada, $pagada], array_column($r->json('facturas'), 'id'));
        $r->assertJsonPath('facturas.0.estado', 'atrasada')->assertJsonPath('facturas.0.pagable', true)
            ->assertJsonPath('facturas.1.estado', 'pagada')->assertJsonPath('facturas.1.pagable', false);

        $this->withHeader('Authorization', "Bearer {$llave}")->getJson(self::API . "/facturas/{$atrasada}")
            ->assertOk()->assertJsonPath('factura.estado_texto', 'Atrasada');
        $this->withHeader('Authorization', "Bearer {$llave}")->getJson(self::API . "/facturas/{$ajena}")->assertStatus(404);
    }

    public function test_el_enlace_al_portal_abre_su_sesion_una_sola_vez(): void
    {
        $cmi = $this->crearClientePortal();
        $llave = $this->entrar($cmi);

        $this->withHeader('Authorization', "Bearer {$llave}")->postJson(self::API . '/portal', ['destino' => 'https://otro.sitio'])->assertStatus(422);
        $this->withHeader('Authorization', "Bearer {$llave}")->postJson(self::API . '/portal', ['destino' => '//otro.sitio'])->assertStatus(422);
        $url = $this->withHeader('Authorization', "Bearer {$llave}")->postJson(self::API . '/portal', ['destino' => '/facturas'])
            ->assertOk()->json('url');
        $this->assertStringContainsString('/portal/app/entrar/', $url);

        $this->flushHeaders();
        $this->get($url)->assertRedirect('/portal/facturas');
        $this->assertSame($cmi->id, Auth::guard('cliente')->id());

        Auth::guard('cliente')->logout();
        $this->get($url)->assertRedirect('/portal/login');
        $this->assertNull(Auth::guard('cliente')->id());
    }

    public function test_salir_o_cambiar_la_contrasena_cierra_la_sesion_de_la_app(): void
    {
        $cmi = $this->crearClientePortal();
        $llave = $this->entrar($cmi);
        $this->withHeader('Authorization', "Bearer {$llave}")->postJson(self::API . '/salir')->assertOk();
        $this->withHeader('Authorization', "Bearer {$llave}")->getJson(self::API . '/inicio')->assertStatus(401);

        $otra = $this->entrar($cmi);
        DB::table('client_main_information')->where('id', $cmi->id)->update(['password' => 'NuevaClave456!']);
        $this->withHeader('Authorization', "Bearer {$otra}")->getJson(self::API . '/inicio')->assertStatus(401);
        $this->assertSame(0, AppLlave::where('cliente_portal_id', $cmi->id)->count());
    }

    public function test_cada_lista_vacia_de_la_promocion_es_para_todos(): void
    {
        $p = new AppPromocion(['segmentos' => ['NEG'], 'servicios' => ['internet', 'paquete']]);
        $perfil = ['segmento' => 'NEG', 'estado_pago' => 'bloqueado', 'servicios' => ['paquete']];

        $this->assertFalse($p->esGeneral());
        $this->assertTrue($p->aplicaA($perfil));
        $this->assertFalse($p->aplicaA(['segmento' => 'RES'] + $perfil));
        $this->assertFalse($p->aplicaA(['servicios' => ['telefonia']] + $perfil));
        $this->assertTrue((new AppPromocion())->esGeneral());
    }
}
