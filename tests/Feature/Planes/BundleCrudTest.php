<?php

namespace Tests\Feature\Planes;

use App\Models\Bundle;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3682 — Pruebas del CRUD de Paquetes (BundleController): alta con Internet + VoIP, edición, tabla y baja.
 * Solo lee el comportamiento actual. Datos inventados; cada prueba va en una transacción que se deshace.
 */
class BundleCrudTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): User
    {
        $u = new User();
        $u->forceFill(['name' => 'Prueba 3682', 'login_user' => 'prueba.3682', 'email' => 'prueba.3682@ejemplo.test', 'password' => base64_encode('x')])->save();
        $u->assignRole('super-administrator');

        return $u;
    }

    private function internet(string $titulo = 'Prueba Internet 3682'): int
    {
        return DB::table('internets')->insertGetId([
            'title' => $titulo, 'service_name' => $titulo, 'price' => 300, 'tax_include' => 1, 'tax' => 16,
            'download_speed' => 51200, 'upload_speed' => 10240, 'guaranteed_speed_limit' => 100, 'priority' => 'Normal',
            'aggregation' => 1, 'burst' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function voz(string $titulo = 'Prueba VoIP 3682'): int
    {
        return DB::table('voises')->insertGetId([
            'title' => $titulo, 'service_name' => $titulo, 'price' => 100, 'type' => 'VoIP', 'tax_include' => 1, 'tax' => 16,
            'priority' => '1', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function datos(array $extra = []): array
    {
        return array_merge(['title' => 'Paquete Prueba 3682', 'price' => '499.9999', 'tax_include' => 1, 'tax' => 16, 'promotion_enable' => 0, 'discount_period' => 0], $extra);
    }

    public function test_alta_con_internet_y_voip_guarda_paquete_y_cantidades(): void
    {
        $i = $this->internet();
        $v = $this->voz();

        $r = $this->actingAs($this->admin())->post('/paquetes/add', $this->datos([
            // dos filas con el mismo plan de internet => cant 2
            'planes_internet' => [['value' => $i], ['value' => $i]],
            'planes_voz' => [['value' => $v]],
        ]));
        $r->assertSuccessful();

        $b = Bundle::where('title', 'Paquete Prueba 3682')->firstOrFail();
        $this->assertSame('499.99', (string) $b->price, 'el precio se trunca a 2 decimales sin redondear');
        $this->assertSame('0.00', (string) $b->cost_instalation);
        $this->assertSame(2, (int) $b->planes_internet()->first()->pivot->cant);
        $this->assertSame($v, $b->planes_voz()->first()->id);
        $this->assertSame(1, (int) $b->planes_voz()->first()->pivot->cant);
        $this->assertCount(0, $b->planes_custom);
    }

    public function test_alta_sin_titulo_se_rechaza(): void
    {
        $antes = Bundle::count();
        $r = $this->actingAs($this->admin())->postJson('/paquetes/add', ['price' => '10']);
        $r->assertStatus(422);
        $this->assertSame($antes, Bundle::count());
    }

    public function test_edicion_cambia_datos_y_reemplaza_los_planes(): void
    {
        $i1 = $this->internet('Prueba Internet A');
        $i2 = $this->internet('Prueba Internet B');
        $v = $this->voz();
        $admin = $this->actingAs($this->admin());

        $admin->post('/paquetes/add', $this->datos(['planes_internet' => [['value' => $i1]], 'planes_voz' => [['value' => $v]]]))->assertSuccessful();
        $b = Bundle::where('title', 'Paquete Prueba 3682')->firstOrFail();

        $admin->post('/paquetes/update/' . $b->id, $this->datos([
            'title' => 'Paquete Prueba 3682 editado', 'price' => '650.505',
            'planes_internet' => [['value' => $i2], ['value' => $i2], ['value' => $i2]],
        ]))->assertSuccessful();

        $b->refresh();
        $this->assertSame('Paquete Prueba 3682 editado', $b->title);
        $this->assertSame('650.50', (string) $b->price);
        $this->assertSame([$i2], $b->planes_internet->pluck('id')->all());
        $this->assertSame(3, (int) $b->planes_internet->first()->pivot->cant);
        $this->assertCount(0, $b->planes_voz, 'update reemplaza (detach) los planes que no vienen');
    }

    public function test_tabla_lista_el_paquete_creado(): void
    {
        $this->actingAs($this->admin())->post('/paquetes/add', $this->datos())->assertSuccessful();

        $r = $this->post('/paquetes/table', ['data' => ['columns' => [['data' => 'id'], ['data' => 'title']]], 'limits' => 0, 'start' => 0]);
        $r->assertSuccessful();
        $this->assertStringContainsString('Paquete Prueba 3682', $r->getContent());
    }

    public function test_baja_elimina_el_paquete(): void
    {
        $admin = $this->actingAs($this->admin());
        $admin->post('/paquetes/add', $this->datos())->assertSuccessful();
        $b = Bundle::where('title', 'Paquete Prueba 3682')->firstOrFail();

        $admin->post('/paquetes/destroy/' . $b->id)->assertRedirect();
        $this->assertNull(Bundle::find($b->id));
    }

    public function test_sin_sesion_no_se_puede_crear(): void
    {
        $antes = Bundle::count();
        $this->post('/paquetes/add', $this->datos())->assertRedirect();
        $this->assertSame($antes, Bundle::count());
    }
}
