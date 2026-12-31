<?php

namespace Tests\Feature\Clientes;

use App\Modules\Core\Clientes\Models\Client;
use App\Models\ClientPlanPromotion;
use App\Models\OltOnu;
use App\Modules\Core\Clientes\Controllers\ClientPlanPromotionController;
use App\Modules\Core\Clientes\Requests\ActualizarPromocionPlanRequest;
use App\Modules\Core\Clientes\Requests\GuardarPromocionMasivaRequest;
use App\Modules\Core\Clientes\Requests\GuardarPromocionPlanRequest;
use Illuminate\Validation\ValidationException;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * Item #3708: pruebas de ClientPlanPromotionController (store, update, cancel, bulkStore).
 * SmartOLT se simula con un cliente Guzzle de respuestas fijas: nada sale a la red.
 * Se llama al controlador directo (el permiso por ruta ya lo cubre RutasClientesPermisoTest).
 * Ejecutar: php artisan test tests/Feature/Clientes/PromocionesPlanClienteTest.php
 */
class PromocionesPlanClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private MockHandler $mock;

    private ?int $olt = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $this->mock = new MockHandler();
        $this->app->instance('SmartOlt', new Guzzle(['handler' => HandlerStack::create($this->mock), 'base_uri' => 'http://smartolt.invalid/api/']));
    }

    private function ok(array $extra = []): Response
    {
        return new Response(200, [], json_encode(array_merge(['status' => true], $extra)));
    }

    private function detalle(string $sub = '50M', string $baja = '100M'): Response
    {
        $claves = ['address', 'administrative_status', 'board', 'catv', 'contact', 'custom_template_name', 'default_gateway',
            'dns1', 'dns2', 'ip_address', 'latitude', 'longitude', 'mgmt_ip_address', 'mgmt_ip_cvlan', 'mgmt_ip_default_gateway',
            'mgmt_ip_dns1', 'mgmt_ip_dns2', 'mgmt_ip_mode', 'mgmt_ip_service_port', 'mgmt_ip_subnet_mask', 'mgmt_ip_svlan',
            'mgmt_ip_tag_transform_mode', 'mgmt_ip_vlan', 'mode', 'name', 'odb_name', 'olt_name', 'onu', 'onu_type_id',
            'onu_type_name', 'password', 'pon_type', 'port', 'signal', 'status', 'subnet_mask', 'tr069', 'tr069_profile',
            'username', 'vlan', 'voip_service', 'wan_mode', 'zone_name'];

        return $this->ok(['onu_details' => array_merge(array_fill_keys($claves, ''), [
            'sn' => 'SNSINTETICO', 'olt_id' => $this->olt, 'onu_type_id' => null, 'zone_id' => null, 'authorization_date' => null,
            'signal_1310' => null, 'signal_1490' => null,
            'ethernet_ports' => [], 'wifi_ports' => [], 'voip_ports' => [],
            'service_ports' => [['upload_speed' => $sub, 'download_speed' => $baja]],
        ])]);
    }

    private function clienteConOnu(string $ext, ?array $puertos = [['upload_speed' => '10M', 'download_speed' => '20M']]): Client
    {
        $c = Client::factory()->create();
        $this->olt ??= DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA 3708', 'olt_hardware_version' => 'M', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('olt_onus')->insert([
            'sn' => 'SN' . $ext . uniqid(),
            'unique_external_id' => $ext,
            'client_id' => $c->id,
            'olt_id' => $this->olt,
            'service_ports' => $puertos === null ? null : json_encode($puertos),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $c;
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'current_upload_profile' => '50M',
            'current_download_profile' => '100M',
            'end_at' => now()->addDays(10)->format('Y-m-d'),
        ], $extra);
    }

    private function llamar(string $metodo, array $datos, ...$args)
    {
        $clase = ['bulkStore' => GuardarPromocionMasivaRequest::class, 'store' => GuardarPromocionPlanRequest::class, 'update' => ActualizarPromocionPlanRequest::class][$metodo] ?? null;
        $peticion = new Request($datos);
        if ($clase) {
            $peticion = $this->formRequest($clase, $datos, $args[0] ?? null);
        }
        $resp = app(ClientPlanPromotionController::class)->$metodo($peticion, ...$args);

        return is_array($resp) ? $resp : $resp->getData(true);
    }

    /** Arma el FormRequest como lo haría el router (valida y lanza ValidationException → 422). */
    private function formRequest(string $clase, array $datos, $id = null)
    {
        $r = $clase::create('/x', 'POST', $datos);
        $r->headers->set('Accept', 'application/json');
        $r->setContainer($this->app)->setRedirector($this->app->make('redirect'));
        $r->setRouteResolver(fn () => new class($id) {
            public function __construct(private $id) {}

            public function parameter($k, $d = null)
            {
                return $k === 'id' ? $this->id : $d;
            }
        });
        $r->validateResolved();

        return $r;
    }

    private function promo(Client $c, string $status = 'active'): ClientPlanPromotion
    {
        $p = ClientPlanPromotion::create([
            'client_id' => $c->id,
            'before_upload_profile' => '10M', 'before_download_profile' => '20M',
            'current_upload_profile' => '50M', 'current_download_profile' => '100M',
            'end_at' => now()->addDays(5),
        ]);
        $p->forceFill(['status' => $status])->save();

        return $p;
    }

    public function test_store_valido_crea_la_promocion(): void
    {
        $c = $this->clienteConOnu('EXT3708A');
        $this->mock->append($this->ok(), $this->detalle());

        $r = $this->llamar('store', $this->datos(['client_id' => $c->id]));

        $this->assertTrue($r['success']);
        $p = ClientPlanPromotion::where('client_id', $c->id)->first();
        $this->assertNotNull($p);
        $this->assertSame('active', $p->status);
        $this->assertSame('10M', $p->before_upload_profile);
        $this->assertSame('20M', $p->before_download_profile);
        $this->assertSame('100M', $p->current_download_profile);
    }

    public function test_store_con_cliente_sin_onu_no_crea_nada(): void
    {
        $c = Client::factory()->create();

        $r = $this->llamar('store', $this->datos(['client_id' => $c->id]));

        $this->assertFalse($r['success']);
        $this->assertSame(0, ClientPlanPromotion::where('client_id', $c->id)->count());
    }

    public function test_store_con_error_de_smartolt_no_crea_la_promocion(): void
    {
        $c = $this->clienteConOnu('EXT3708B');
        $this->mock->append(new Response(400, [], json_encode(['status' => false, 'message' => 'perfil inexistente'])));

        $r = $this->llamar('store', $this->datos(['client_id' => $c->id]));

        $this->assertFalse($r['success']);
        $this->assertSame(0, ClientPlanPromotion::where('client_id', $c->id)->count());
    }

    public function test_store_con_fecha_invalida_o_invertida_responde_422_y_no_crea_nada(): void
    {
        $c = $this->clienteConOnu('EXT3708C');

        foreach (['no-es-fecha', now()->subDays(3)->format('Y-m-d')] as $fecha) {
            try {
                $this->llamar('store', $this->datos(['client_id' => $c->id, 'end_at' => $fecha]));
                $this->fail('Debió responder 422');
            } catch (ValidationException $e) {
                $this->assertSame(422, $e->status);
                $this->assertArrayHasKey('end_at', $e->errors());
            }
        }

        $this->assertSame(0, ClientPlanPromotion::where('client_id', $c->id)->count());
    }

    public function test_store_sin_perfiles_responde_422(): void
    {
        $c = $this->clienteConOnu('EXT3708F');

        try {
            $this->llamar('store', ['client_id' => $c->id, 'end_at' => now()->addDay()->format('Y-m-d')]);
            $this->fail('Debió responder 422');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
            $this->assertEqualsCanonicalizing(['current_upload_profile', 'current_download_profile'], array_keys($e->errors()));
        }
    }

    public function test_update_con_fin_anterior_al_inicio_responde_422(): void
    {
        $c = $this->clienteConOnu('EXT3708G', [['upload_speed' => '50M', 'download_speed' => '100M']]);
        $p = $this->promo($c);

        try {
            $this->llamar('update', $this->datos(['end_at' => now()->subDays(2)->format('Y-m-d')]), $p->id);
            $this->fail('Debió responder 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('end_at', $e->errors());
        }
    }

    public function test_update_cambia_la_fecha_de_fin(): void
    {
        $c = $this->clienteConOnu('EXT3708D', [['upload_speed' => '50M', 'download_speed' => '100M']]);
        $p = $this->promo($c);
        $nueva = now()->addDays(30)->format('Y-m-d');

        $r = $this->llamar('update', $this->datos(['end_at' => $nueva]), $p->id);

        $this->assertTrue($r['success']);
        $this->assertSame($nueva, $p->fresh()->end_at->format('Y-m-d'));
    }

    public function test_update_de_promocion_inexistente_falla(): void
    {
        $r = $this->llamar('update', $this->datos(), 99999999);

        $this->assertFalse($r['success']);
    }

    public function test_cancel_marca_la_promocion_cancelada(): void
    {
        $c = $this->clienteConOnu('EXT3708E');
        $p = $this->promo($c);
        $this->mock->append($this->ok(), $this->detalle());

        $r = app(ClientPlanPromotionController::class)->cancel($p->id);

        $this->assertTrue($r['success']);
        $this->assertSame('canceled', $p->fresh()->status);
    }

    public function test_cancel_de_promocion_inexistente_falla(): void
    {
        $this->assertFalse(app(ClientPlanPromotionController::class)->cancel(99999999)->getData(true)['success']);
    }

    public function test_bulk_con_tres_clientes_crea_tres_promociones(): void
    {
        $cs = [$this->clienteConOnu('EXT3708F1'), $this->clienteConOnu('EXT3708F2'), $this->clienteConOnu('EXT3708F3')];
        $this->mock->append($this->ok(), $this->detalle(), $this->detalle(), $this->detalle());

        $r = $this->llamar('bulkStore', $this->datos(['clients' => array_map(fn ($c) => ['id' => $c->id], $cs)]));

        $this->assertTrue($r['success']);
        $this->assertSame(3, ClientPlanPromotion::whereIn('client_id', array_map(fn ($c) => $c->id, $cs))->count());
    }

    public function test_bulk_con_un_cliente_sin_onu_falla_completo_y_no_crea_nada(): void
    {
        $a = $this->clienteConOnu('EXT3708G1');
        $b = Client::factory()->create(); // sin ONU

        $r = $this->llamar('bulkStore', $this->datos(['clients' => [['id' => $a->id], ['id' => $b->id]]]));

        $this->assertFalse($r['success']);
        $this->assertSame([$b->id], $r['invalid']);
        $this->assertSame(0, ClientPlanPromotion::whereIn('client_id', [$a->id, $b->id])->count());
    }

    public function test_bulk_sin_clientes_responde_422(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->llamar('bulkStore', $this->datos());
    }

    public function test_bulk_con_promocion_activa_no_crea_nada(): void
    {
        $c = $this->clienteConOnu('EXT3708H');
        $this->promo($c);
        $r = $this->llamar('bulkStore', $this->datos(['clients' => [['id' => $c->id]]]));

        $this->assertFalse($r['success']);
        $this->assertSame(1, ClientPlanPromotion::where('client_id', $c->id)->count());
    }

    public function test_bulk_si_smartolt_rechaza_no_inserta(): void
    {
        $c = $this->clienteConOnu('EXT3708I');
        $this->mock->append(new Response(500, [], json_encode(['status' => false, 'message' => 'falla'])));

        $r = $this->llamar('bulkStore', $this->datos(['clients' => [['id' => $c->id]]]));

        $this->assertFalse($r['success']);
        $this->assertSame(0, ClientPlanPromotion::where('client_id', $c->id)->count());
    }
}
