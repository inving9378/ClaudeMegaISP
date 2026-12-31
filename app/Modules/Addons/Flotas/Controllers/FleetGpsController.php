<?php

namespace App\Modules\Addons\Flotas\Controllers;

use App\Modules\Addons\Flotas\Models\FleetDevice;
use App\Modules\Addons\Flotas\Models\FleetVehicle;
use App\Modules\Addons\Flotas\Services\FleetGpsDeviceService;
use App\Modules\Addons\Flotas\Services\FleetPositionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FleetGpsController extends FleetBaseController
{
    public function __construct(private FleetPositionService $positions)
    {
    }

    // GET /flotas/api/gps/flota — última posición de todos los vehículos con GPS (mapa global)
    public function fleet(): JsonResponse
    {
        $this->autorizar('fleet.gps.view');

        return response()->json([
            'vehicles' => $this->positions->getCurrentPositions($this->clientId())->values(),
        ]);
    }

    // GET /flotas/api/vehiculos/{id}/gps — estado actual + dispositivo + estadísticas de hoy
    public function status(int $id): JsonResponse
    {
        $this->autorizar('fleet.gps.view');

        $vehicle = FleetVehicle::forClient($this->clientId())->findOrFail($id);
        $device  = FleetDevice::where('vehicle_id', $vehicle->id)->first();
        $last    = $this->positions->getLastPosition($vehicle->id);

        return response()->json([
            'has_gps'     => (bool) $vehicle->has_gps,
            'device'      => $device,
            'last'        => $last,
            'live_status' => $this->positions->liveStatus($last),
            'stats_today' => $this->statsForToday($vehicle->id),
        ]);
    }

    // GET /flotas/api/vehiculos/{id}/gps/history?from=&to=
    public function history(Request $request, int $id): JsonResponse
    {
        $this->autorizar('fleet.gps.view');

        $vehicle = FleetVehicle::forClient($this->clientId())->findOrFail($id);

        $to   = $request->filled('to') ? Carbon::parse($request->input('to')) : Carbon::now();
        $from = $request->filled('from') ? Carbon::parse($request->input('from')) : (clone $to)->subDay();

        $positions = $this->positions->getHistory($vehicle->id, $from, $to)
            ->map(fn($p) => [
                'lat'         => (float) $p->lat,
                'lng'         => (float) $p->lng,
                'speed'       => (float) $p->speed,
                'heading'     => (float) $p->heading,
                'recorded_at' => $p->recorded_at?->toIso8601String(),
            ]);

        return response()->json([
            'from'      => $from->toIso8601String(),
            'to'        => $to->toIso8601String(),
            'count'     => $positions->count(),
            'positions' => $positions->values(),
        ]);
    }

    // POST /flotas/api/vehiculos/{id}/gps/device — activa tracking registrando el dispositivo
    public function activateDevice(Request $request, int $id): JsonResponse
    {
        $this->autorizar('fleet.gps.manage');

        $vehicle = FleetVehicle::forClient($this->clientId())->findOrFail($id);

        $r = app(FleetGpsDeviceService::class)->vincular($vehicle, $request->all(), true);

        return response()->json(['ok' => true, 'device' => $r['device'], 'listener' => $r['listener']], 201);
    }

    // DELETE /flotas/api/vehiculos/{id}/gps/device — quita el GPS vinculado (el device queda sin unidad)
    public function deactivateDevice(int $id): JsonResponse
    {
        $this->autorizar('fleet.gps.manage');

        $vehicle = $this->vehicleForClient($id);

        app(FleetGpsDeviceService::class)->quitar($vehicle);

        return response()->json(['ok' => true]);
    }

    // GET /flotas/api/vehiculos/{id}/geofence-events?limit=20 — últimos eventos de geocercas
    public function geofenceEvents(Request $request, int $id): JsonResponse
    {
        $this->autorizar('fleet.geofences.view');

        $vehicle = FleetVehicle::forClient($this->clientId())->findOrFail($id);
        $limit = min(100, max(1, (int) $request->input('limit', 20)));

        $events = \App\Modules\Addons\Flotas\Models\FleetGeofenceEvent::with([
                'geofence:id,name,color',
                'position:id,lat,lng',
            ])
            ->where('vehicle_id', $vehicle->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn($e) => [
                'id'            => $e->id,
                'type'          => $e->event_type, // 'enter' | 'exit'
                'geofence_id'   => $e->geofence_id,
                'geofence_name' => $e->geofence?->name ?? 'Geocerca eliminada',
                'color'         => $e->geofence?->color,
                'lat'           => $e->position ? (float) $e->position->lat : null,
                'lng'           => $e->position ? (float) $e->position->lng : null,
                'occurred_at'   => $e->occurred_at?->toIso8601String(),
            ]);

        return response()->json(['events' => $events]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** Estadísticas del día: km recorridos, minutos en movimiento y número de paradas. */
    private function statsForToday(int $vehicleId): array
    {
        $points = $this->positions->getHistory($vehicleId, Carbon::today(), Carbon::now());

        $km = 0.0;
        $movingSeconds = 0;
        $stops = 0;
        $prev = null;
        $wasMoving = false;

        foreach ($points as $p) {
            if ($prev) {
                $km += $this->haversine($prev->lat, $prev->lng, $p->lat, $p->lng);
                $gap = $prev->recorded_at->diffInSeconds($p->recorded_at);
                if ($p->speed > 3) {
                    $movingSeconds += $gap;
                }
            }
            $moving = $p->speed > 3;
            if ($wasMoving && !$moving) {
                $stops++;
            }
            $wasMoving = $moving;
            $prev = $p;
        }

        return [
            'km'            => round($km, 1),
            'moving_minutes' => (int) round($movingSeconds / 60),
            'stops'         => $stops,
            'pings'         => $points->count(),
        ];
    }

    /** Distancia en km entre dos coordenadas (Haversine). */
    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371; // km
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

}
