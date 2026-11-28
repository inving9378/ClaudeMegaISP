<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1649 (cajas F-E) — QR por caja. Correr por nombre de archivo, solo sobre BD de pruebas. */
class CajasQrTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog, ?string $codigo = null): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja prueba', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 1, 'lng' => 1, 'codigo_qr' => $codigo]);
    }

    private function usuario(array $permisos, string $n): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate(['name' => 'Prueba qr caja', 'login_user' => 'prueba_qr_caja_'.$n, 'email' => "prueba_qr_caja_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_vista_previa_no_escribe_y_aplicar_no_pisa(): void
    {
        $a = $this->caja('service_box');
        $b = $this->caja('junction_box', 'ABCDEFGH');
        $otra = $this->caja('site');

        $this->artisan('mapared:cajas-qr')->assertSuccessful();
        $this->assertNull(DB::table('mapared_layers')->where('id', $a)->value('codigo_qr'));

        $this->artisan('mapared:cajas-qr', ['--aplicar' => true])->assertSuccessful();
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{8}$/', DB::table('mapared_layers')->where('id', $a)->value('codigo_qr'));
        $this->assertSame('ABCDEFGH', DB::table('mapared_layers')->where('id', $b)->value('codigo_qr'));
        $this->assertNull(DB::table('mapared_layers')->where('id', $otra)->value('codigo_qr'));
    }

    public function test_redireccion_404_login_y_permiso(): void
    {
        $id = $this->caja('service_box', 'QRTEST12');

        $this->get('/mapa-red/c/QRTEST12')->assertRedirect('/login');

        // #1660: la ficha del QR exige el permiso de mediciones; ver el mapa no basta.
        $this->actingAs($this->usuario(['mapa_red_view'], 'a0'))->get('/mapa-red/c/QRTEST12')->assertForbidden();
        $this->actingAs($this->usuario(['mapa_red_medicion_registrar'], 'a'))->get('/mapa-red/c/QRTEST12')
            ->assertOk()->assertSee('ficha-caja-movil', false)->assertSee(':caja-id="'.$id.'"', false);
        $this->actingAs($this->usuario(['mapa_red_medicion_registrar'], 'b'))->get('/mapa-red/c/ZZZZZZZZ')->assertNotFound();
        $this->actingAs($this->usuario(['mapa_red_view'], 'c'))->getJson('/mapa-red/api/cajas/qr/QRTEST12')
            ->assertOk()->assertJson(['layer_id' => $id, 'tipo' => 'service_box', 'nombre_caja' => 'caja prueba']);
        $this->actingAs($this->usuario(['mapa_red_view'], 'd'))->getJson('/mapa-red/api/cajas/qr/ZZZZZZZZ')->assertNotFound();
        $this->actingAs($this->usuario([], 'e'))->getJson('/mapa-red/api/cajas/qr/QRTEST12')->assertForbidden();
        $this->actingAs($this->usuario(['mapa_red_view'], 'f'))->getJson('/mapa-red/api/cajas/'.$id.'/ficha')->assertJsonPath('codigo_qr', 'QRTEST12');
    }

    public function test_etiquetas_validan_site_y_solo_incluyen_cajas_con_codigo(): void
    {
        $site = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'site', 'text' => 'Site prueba', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 1, 'lng' => 1, 'project_id' => 987001]);
        $con = $this->caja('service_box', 'ETIQ0001');
        $sin = $this->caja('service_box');
        DB::table('mapared_layers')->whereIn('id', [$con, $sin])->update(['project_id' => 987001, 'text' => 'Caja de prueba']);
        $u = $this->usuario(['mapa_red_view'], 'g');

        $this->get('/mapa-red/cajas/etiquetas?site='.$site)->assertRedirect('/login');
        $this->actingAs($u)->getJson('/mapa-red/cajas/etiquetas')->assertStatus(422);
        $this->actingAs($u)->get('/mapa-red/cajas/etiquetas?site=999999999')->assertNotFound();
        $r = $this->actingAs($u)->get('/mapa-red/cajas/etiquetas?site='.$site)->assertOk();
        $r->assertSee('ETIQ0001')->assertSee('<svg', false)->assertSee('Etiquetas de cajas');
        $this->assertSame(1, substr_count($r->getContent(), 'class="etiqueta"'));
        // #1662 — aviso de cajas sin código (1 sin código) con el comando para asignarlo.
        $r->assertSee('1 caja de este site no tiene código QR todavía')->assertSee('mapared:cajas-qr --site='.$site.' --aplicar', false);
        $this->actingAs($this->usuario([], 'h'))->get('/mapa-red/cajas/etiquetas?site='.$site)->assertRedirect();
    }
}
