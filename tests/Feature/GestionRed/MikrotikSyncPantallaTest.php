<?php

namespace Tests\Feature\GestionRed;

use App\Jobs\CreateClientWithServiceJob;
use App\Models\ClientInternetService;
use App\Modules\Addons\GestionRed\Controllers\Router\MikrotikSyncController;
use App\Modules\Addons\GestionRed\Repositories\MikrotikSyncRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/**
 * Item #3702: lista de servicios con sync Mikrotik pendiente/fallido y reintento manual
 * (MikrotikSyncController + MikrotikSyncRepository). Datos inventados; el reintento con el job en fake.
 * Ejecutar: php artisan test tests/Feature/GestionRed/MikrotikSyncPantallaTest.php
 */
class MikrotikSyncPantallaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plan = DB::table('internets')->insertGetId(['title' => 'Plan Prueba Sync', 'service_name' => 'Plan Prueba Sync', 'price' => 0,
            'tax_include' => 0, 'tax' => 0, 'download_speed' => 1, 'upload_speed' => 1, 'guaranteed_speed_limit' => 1,
            'priority' => 1, 'aggregation' => 1, 'burst' => 0]);
    }

    private function servicio(string $status, ?string $error = null, int $clientId = 910001): int
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table('client_internet_services')->insertGetId(['client_id' => $clientId, 'internet_id' => $this->plan,
            'pay_period' => 'x', 'mikrotik_sync_status' => $status, 'mikrotik_sync_error' => $error]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function ids(array $items): array
    {
        return array_map(fn ($r) => $r['tipo'] . '#' . $r['id'], array_values(array_filter($items, fn ($r) => $r['tipo'] === 'internet')));
    }

    public function test_lista_pendientes_y_fallidos_sin_los_sincronizados(): void
    {
        $p = $this->servicio('pending');
        $f = $this->servicio('failed', 'Router sin respuesta');
        $s = $this->servicio('synced');

        $ids = $this->ids((new MikrotikSyncRepository)->pendientesOFallidos());

        $this->assertContains("internet#$p", $ids);
        $this->assertContains("internet#$f", $ids);
        $this->assertNotContains("internet#$s", $ids);
    }

    public function test_filtra_por_estado_y_trae_el_error(): void
    {
        $p = $this->servicio('pending');
        $f = $this->servicio('failed', 'Router sin respuesta');
        $repo = new MikrotikSyncRepository;

        $fallidos = $repo->pendientesOFallidos('failed');
        $this->assertContains("internet#$f", $this->ids($fallidos));
        $this->assertNotContains("internet#$p", $this->ids($fallidos));

        $fila = collect($fallidos)->firstWhere('id', $f);
        $this->assertSame('failed', $fila['status']);
        $this->assertSame('Router sin respuesta', $fila['error']);
        $this->assertSame('Internet', $fila['tipo_label']);
        $this->assertSame('Cliente #910001', $fila['client_name']);
    }

    public function test_filtrar_por_router_excluye_bundles_y_otros_routers(): void
    {
        $this->servicio('pending');
        $items = (new MikrotikSyncRepository)->pendientesOFallidos(null, 987654);

        $this->assertSame([], $this->ids($items));
        $this->assertNotContains('bundle', array_column($items, 'tipo'));
    }

    public function test_endpoint_servicios_ignora_estado_invalido(): void
    {
        $p = $this->servicio('pending');
        $f = $this->servicio('failed');
        $ctrl = app(MikrotikSyncController::class);

        $r = $ctrl->servicios(Request::create('/x', 'GET', ['status' => 'cualquiera']))->getData(true);
        $this->assertSame(count($r['items']), $r['total']);
        $this->assertContains("internet#$p", $this->ids($r['items']));
        $this->assertContains("internet#$f", $this->ids($r['items']));

        $r = $ctrl->servicios(Request::create('/x', 'GET', ['status' => 'pending']))->getData(true);
        $this->assertContains("internet#$p", $this->ids($r['items']));
        $this->assertNotContains("internet#$f", $this->ids($r['items']));
    }

    public function test_reintentar_despacha_el_job_con_el_servicio(): void
    {
        Bus::fake();
        $id = $this->servicio('failed', 'x');

        $resp = app(MikrotikSyncController::class)->reintentar(Request::create('/x', 'POST'), 'internet', $id);

        $this->assertSame(200, $resp->getStatusCode());
        Bus::assertDispatched(CreateClientWithServiceJob::class);
    }

    public function test_reintentar_servicio_inexistente_o_tipo_malo_da_404(): void
    {
        Bus::fake();
        $ctrl = app(MikrotikSyncController::class);

        $this->assertSame(404, $ctrl->reintentar(Request::create('/x', 'POST'), 'internet', 999999999)->getStatusCode());
        $this->assertSame(404, $ctrl->reintentar(Request::create('/x', 'POST'), 'inexistente', 1)->getStatusCode());
        Bus::assertNotDispatched(CreateClientWithServiceJob::class);
    }

    public function test_encontrar_resuelve_el_modelo_por_tipo(): void
    {
        $id = $this->servicio('pending');
        $this->assertInstanceOf(ClientInternetService::class, (new MikrotikSyncRepository)->encontrar('internet', $id));
        $this->assertNull((new MikrotikSyncRepository)->encontrar('otro', $id));
    }
}
