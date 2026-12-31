<?php

namespace Tests\Feature\Flotas;

use App\Modules\Addons\Flotas\Models\FleetClientAlertDelivery;
use App\Modules\Addons\Flotas\Models\FleetGeofenceRule;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use App\Modules\Addons\Flotas\Services\FleetSubscriptionService;
use Tests\Feature\Portal\PortalTestCase;

/**
 * #3623: la bitácora de notificaciones del portal muestra los envíos al cliente
 * (fleet_client_alert_deliveries). Datos inventados. Correr SOLO por nombre de archivo.
 */
class PortalBitacoraNotificacionesTest extends PortalTestCase
{
    private function unidad(int $clientId, string $placas): FleetVehicle
    {
        return FleetVehicle::create([
            'client_id' => $clientId, 'plates' => $placas, 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);
    }

    private function envio(int $clientId, FleetVehicle $v, FleetGeofenceRule $r, string $status): void
    {
        FleetClientAlertDelivery::create([
            'client_id' => $clientId, 'rule_id' => $r->id, 'vehicle_id' => $v->id, 'channel' => 'portal',
            'destination' => 'secreto@ejemplo.invalid', 'status' => $status, 'motivo' => 'error interno',
        ]);
    }

    private function regla(string $nombre, int $clientId): FleetGeofenceRule
    {
        return FleetGeofenceRule::forceCreate([
            'name' => $nombre, 'client_id' => $clientId, 'tipo' => 'geocerca', 'active' => true,
            'vehicle_ids' => [], 'days_of_week' => [], 'geofence_ids' => [], 'event_types' => ['enter'], 'channels' => ['portal'], 'origen' => 'cliente',
        ]);
    }

    public function test_el_cliente_ve_solo_sus_envios_sin_destino_y_filtra_por_estado(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $va = $this->unidad($a->client_id, 'ZZA001');
        $vb = $this->unidad($b->client_id, 'ZZB001');
        $ra = $this->regla('Regla A inventada', $a->client_id);
        $rb = $this->regla('Regla B inventada', $b->client_id);

        $this->envio($a->client_id, $va, $ra, 'sent');
        $this->envio($a->client_id, $va, $ra, 'failed');
        $this->envio($b->client_id, $vb, $rb, 'sent');

        $subs = \Mockery::mock(FleetSubscriptionService::class);
        $subs->shouldReceive('clientHasAccess')->andReturn(true);
        $this->app->instance(FleetSubscriptionService::class, $subs);

        $r = $this->actingAs($a, 'cliente')->getJson('/portal/flotas/api/notificaciones-log');
        $r->assertOk()->assertJsonPath('total', 2);
        $fila = $r->json('items.0');
        $this->assertSame('Regla A inventada', $fila['geofence']);
        $this->assertSame('geocerca', $fila['event_type']);
        $this->assertStringContainsString('ZZA001', $fila['vehicle']);
        $this->assertNull($fila['destination']);
        $this->assertNull($fila['error_message']);

        $f = $this->actingAs($a, 'cliente')->getJson('/portal/flotas/api/notificaciones-log?status=failed');
        $f->assertOk()->assertJsonPath('total', 1);
    }
}
