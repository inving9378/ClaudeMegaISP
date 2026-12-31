<?php

namespace Tests\Feature\Flotas;

use App\Modules\Addons\Flotas\Jobs\SendGeofenceNotificationsJob;
use App\Modules\Addons\Flotas\Models\FleetDevice;
use App\Modules\Addons\Flotas\Models\FleetGeofence;
use App\Modules\Addons\Flotas\Models\FleetGeofenceEvent;
use App\Modules\Addons\Flotas\Models\FleetGeofenceRule;
use App\Modules\Addons\Flotas\Models\FleetPosition;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use App\Modules\Addons\Flotas\Services\GeofenceDetectionService;
use App\Modules\Addons\Flotas\Services\Notifications\RuleEvaluator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Queue;
use Tests\CreatesApplication;

/**
 * #3621: motor de geocercas (reglas por horario, detección y reproceso). Datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class DeteccionGeocercasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const CUADRADO = [[10.0, 20.0], [10.0, 21.0], [11.0, 21.0], [11.0, 20.0]];

    private function regla(array $attrs): FleetGeofenceRule
    {
        return new FleetGeofenceRule($attrs + ['event_types' => ['enter', 'exit']]);
    }

    private function evento(string $tipo, string $cuando, int $vehiculo = 1, int $geocerca = 1): FleetGeofenceEvent
    {
        $e = new FleetGeofenceEvent(['vehicle_id' => $vehiculo, 'geofence_id' => $geocerca, 'event_type' => $tipo]);
        $e->occurred_at = $cuando;
        return $e;
    }

    public function test_regla_con_ventana_que_cruza_medianoche(): void
    {
        $ev = new RuleEvaluator();
        $r = $this->regla(['time_from' => '22:00', 'time_to' => '06:00']);
        $this->assertTrue($ev->ruleMatches($r, $this->evento('enter', '2026-12-28 02:00:00')));
        $this->assertTrue($ev->ruleMatches($r, $this->evento('enter', '2026-12-28 23:30:00')));
        $this->assertFalse($ev->ruleMatches($r, $this->evento('enter', '2026-12-28 12:00:00')));
    }

    public function test_regla_de_lunes_a_viernes_no_aplica_en_sabado(): void
    {
        $ev = new RuleEvaluator();
        $r = $this->regla(['days_of_week' => [1, 2, 3, 4, 5]]);
        $this->assertTrue($ev->ruleMatches($r, $this->evento('enter', '2026-12-30 10:00:00')));  // miércoles
        $this->assertFalse($ev->ruleMatches($r, $this->evento('enter', '2026-12-26 10:00:00'))); // sábado
    }

    public function test_regla_tipo_distinto_y_vehiculos_vacios(): void
    {
        $ev = new RuleEvaluator();
        $soloSalida = $this->regla(['event_types' => ['exit']]);
        $this->assertFalse($ev->ruleMatches($soloSalida, $this->evento('enter', '2026-12-30 10:00:00')));

        $todos = $this->regla(['vehicle_ids' => []]);
        $this->assertTrue($ev->ruleMatches($todos, $this->evento('enter', '2026-12-30 10:00:00', 99)));

        $uno = $this->regla(['vehicle_ids' => [5]]);
        $this->assertFalse($ev->ruleMatches($uno, $this->evento('enter', '2026-12-30 10:00:00', 99)));
    }

    /** @return array{0: FleetVehicle, 1: FleetGeofence} */
    private function escenario(string $tipo): array
    {
        $v = FleetVehicle::create([
            'client_id' => null, 'plates' => 'GEO' . random_int(100, 999), 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
            'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
        ]);
        $g = FleetGeofence::create([
            'client_id' => null, 'name' => 'Zona de prueba', 'type' => $tipo, 'polygon' => self::CUADRADO, 'active' => true,
        ]);
        $g->vehicles()->attach($v->id);

        return [$v, $g];
    }

    private function posiciones(FleetVehicle $v): array
    {
        $dev = FleetDevice::create(['vehicle_id' => $v->id, 'imei' => (string) random_int(100000000000000, 999999999999999), 'brand' => 'mock']);
        $base = now()->subHours(2);
        $pts = [[12.0, 22.0], [10.5, 20.5], [12.0, 22.0]]; // fuera, dentro, fuera
        $out = [];
        foreach ($pts as $i => [$lat, $lng]) {
            $out[] = FleetPosition::create([
                'vehicle_id' => $v->id, 'device_id' => $dev->id, 'lat' => $lat, 'lng' => $lng,
                'recorded_at' => $base->copy()->addMinutes($i * 10), 'received_at' => now(),
            ]);
        }
        return $out;
    }

    public function test_geocerca_both_genera_una_entrada_y_una_salida_y_encola_aviso(): void
    {
        Queue::fake();
        [$v, $g] = $this->escenario('both');
        $eventos = (new GeofenceDetectionService())->processBatch($this->posiciones($v));

        $this->assertSame(['enter', 'exit'], array_column($eventos, 'event_type'));
        $this->assertSame(2, FleetGeofenceEvent::where('geofence_id', $g->id)->count());
        Queue::assertPushed(SendGeofenceNotificationsJob::class);
    }

    public function test_geocerca_enter_solo_registra_la_entrada(): void
    {
        Queue::fake();
        [$v] = $this->escenario('enter');
        $eventos = (new GeofenceDetectionService())->processBatch($this->posiciones($v));

        $this->assertSame(['enter'], array_column($eventos, 'event_type'));
    }

    public function test_reproceso_dos_veces_deja_los_mismos_dos_eventos(): void
    {
        Queue::fake();
        [$v, $g] = $this->escenario('both');
        $this->posiciones($v);

        $this->artisan('flotas:reprocess-geofences', ['vehicle_id' => $v->id, '--hours' => 24])->assertExitCode(0);
        $this->artisan('flotas:reprocess-geofences', ['vehicle_id' => $v->id, '--hours' => 24])->assertExitCode(0);

        $this->assertSame(2, FleetGeofenceEvent::where('vehicle_id', $v->id)->count());
    }
}
