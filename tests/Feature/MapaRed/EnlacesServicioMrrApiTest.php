<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #4385 — API de EnlacesServicioController (solo lectura: por-nap). Clientes y montos inventados; no lee facturación.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class EnlacesServicioMrrApiTest extends TestCase
{
    use DatabaseTransactions;

    private const TIPO = 'App\\Prueba\\CajaSintetica4385';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['mapa_red_view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba enlaces', 'login_user' => 'prueba_enlaces_4385', 'email' => 'prueba_enlaces_4385@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo(['mapa_red_view']);
        $this->actingAs($u);
    }

    private function enlace(string $cliente, int $puertoId, string $estado = 'activo'): MapaRedEnlaceServicio
    {
        return MapaRedEnlaceServicio::create([
            'cliente_nombre' => $cliente, 'ont_serie' => 'ONT-4385-' . $puertoId, 'puerto_nap_id' => $puertoId,
            'fecha_alta' => '2026-01-01', 'estado' => $estado,
        ]);
    }

    public function test_por_nap_lista_enlaces_ficticios_con_conteo_por_estado(): void
    {
        $p1 = MapaRedPuerto::create(['puertable_type' => self::TIPO, 'puertable_id' => 94385, 'numero' => 1, 'rol' => MapaRedPuerto::ROL_NAP_SALIDA, 'estado' => 'ocupado']);
        $p2 = MapaRedPuerto::create(['puertable_type' => self::TIPO, 'puertable_id' => 94385, 'numero' => 2, 'rol' => MapaRedPuerto::ROL_NAP_SALIDA, 'estado' => 'ocupado']);
        $this->enlace('CLIENTE SINTETICO B', $p2->id, 'suspendido');
        $this->enlace('CLIENTE SINTETICO A', $p1->id);

        $r = $this->getJson('/mapa-red/api/enlaces-servicio/por-nap?puertable_type=' . urlencode(self::TIPO) . '&puertable_id=94385');

        $this->assertSame(200, $r->status(), $r->getContent());
        $this->assertSame(2, $r->json('total'));
        $this->assertSame(1, $r->json('por_estado.activo'));
        $this->assertSame(1, $r->json('por_estado.suspendido'));
        $this->assertSame(['CLIENTE SINTETICO A', 'CLIENTE SINTETICO B'], array_column($r->json('enlaces'), 'cliente_nombre'));
    }

    public function test_por_nap_sin_enlaces_y_validacion(): void
    {
        $r = $this->getJson('/mapa-red/api/enlaces-servicio/por-nap?puertable_type=' . urlencode(self::TIPO) . '&puertable_id=94399');
        $this->assertSame(200, $r->status());
        $this->assertSame(0, $r->json('total'));

        $this->assertSame(422, $this->getJson('/mapa-red/api/enlaces-servicio/por-nap')->status());
    }

    public function test_mrr_por_enlace(): void
    {
        $this->markTestSkipped(
            'Discrepancia #4385: EnlacesServicioController no devuelve MRR por enlace (porNap lista enlaces sin montos). '
            . 'El MRR vive en MapaRedEnlaceMrrService / ImpactoController (#4384). No se corrige aquí; ver item de seguimiento.'
        );
    }
}
