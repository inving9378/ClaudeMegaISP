<?php

namespace Tests\Feature\Flotas;

use App\Modules\Addons\Flotas\Models\FleetDevice;
use App\Modules\Addons\Flotas\Models\FleetDocument;
use App\Modules\Addons\Flotas\Models\FleetGeofenceRule;
use App\Modules\Addons\Flotas\Models\FleetMaintenance;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use App\Modules\Addons\Flotas\Services\Notifications\ClientRuleEngine;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\CreatesApplication;

/**
 * #3625: ClientRuleEngine::sweep() no debe hacer consultas por unidad. Se mide con 1 y con 20
 * unidades (reglas sin_conexion, documento y mantenimiento que no disparan) y el número de
 * consultas debe ser el mismo. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasReglasClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const CLIENTE = 987654;

    private function sembrar(int $cuantos, string $prefijo, bool $documentoPorVencer = false): void
    {
        for ($i = 1; $i <= $cuantos; $i++) {
            $v = FleetVehicle::create([
                'client_id' => self::CLIENTE, 'plates' => $prefijo . $i, 'brand' => 'Marca', 'model' => 'M', 'year' => 2020,
                'vehicle_type' => 'car', 'fuel_type' => 'gasoline', 'current_km' => 1000, 'status' => 'active',
            ]);
            FleetDevice::forceCreate([
                'vehicle_id' => $v->id, 'imei' => $prefijo . str_pad((string) $i, 9, '0', STR_PAD_LEFT),
                'status' => 'active', 'last_seen_at' => now()->subMinutes(1),
            ]);
            foreach ([now()->subDays(1000), now()->subDays(10)] as $f) {
                FleetMaintenance::forceCreate([
                    'vehicle_id' => $v->id, 'type' => 'preventive', 'service_date' => $f->toDateString(),
                    'labor_cost' => 0, 'parts_cost' => 0, 'other_cost' => 0,
                ]);
            }
            FleetDocument::forceCreate([
                'vehicle_id' => $v->id, 'document_type' => 'other',
                'expiration_date' => ($documentoPorVencer ? now()->addDays(3) : now()->addDays(200))->toDateString(),
            ]);
        }
    }

    private function reglas(): void
    {
        $base = ['origen' => 'cliente', 'client_id' => self::CLIENTE, 'active' => true, 'channels' => ['email'],
            'vehicle_ids' => [], 'geofence_ids' => [], 'event_types' => [], 'days_of_week' => []];
        FleetGeofenceRule::create($base + ['name' => 'Sin conexión', 'tipo' => 'sin_conexion', 'params' => ['minutos' => 120]]);
        FleetGeofenceRule::create($base + ['name' => 'Documento', 'tipo' => 'documento', 'params' => ['dias_antes' => 10]]);
        FleetGeofenceRule::create($base + ['name' => 'Mantenimiento', 'tipo' => 'mantenimiento', 'params' => ['km_antes' => 1, 'dias_antes' => 1]]);
    }

    private function consultasDeSweep(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ClientRuleEngine::class)->sweep();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        return $n;
    }

    public function test_sweep_no_hace_consultas_por_unidad(): void
    {
        Mail::fake();
        Http::fake();
        $this->reglas();

        $this->sembrar(1, 'ZA');
        $con1 = $this->consultasDeSweep();
        $this->sembrar(19, 'ZB');
        $con20 = $this->consultasDeSweep();

        $this->assertSame($con1, $con20, "sweep() con 1 unidad: {$con1} consultas; con 20: {$con20}");
        $this->assertSame(0, DB::table('fleet_client_alerts')->where('client_id', self::CLIENTE)->count());
    }

    public function test_documento_por_vencer_genera_una_sola_alerta(): void
    {
        Mail::fake();
        Http::fake();
        $this->reglas();
        $this->sembrar(1, 'ZC', true);

        $this->assertSame(1, app(ClientRuleEngine::class)->sweep());
        $this->assertSame(1, DB::table('fleet_client_alerts')->where('client_id', self::CLIENTE)->count());
    }
}
