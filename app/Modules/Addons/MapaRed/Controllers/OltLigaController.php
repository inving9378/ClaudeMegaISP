<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Services\CargaOltService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #1608 — liga de un equipo OLT del mapa con su OLT del módulo OLTs. NUNCA automática: el mapa sugiere por
 * nombre y la persona confirma (PUT). Los datos de la OLT (tarjetas, puertos PON) salen del contrato
 * FuenteDatosOlt (hoy alimentado por SmartOLT), no de SmartOLT directo.
 */
class OltLigaController extends Controller
{
    public function __construct(private FuenteDatosOlt $fuente, private CargaOltService $carga)
    {
    }

    private function equipoOlt(int $id): ?MapaRedDevice
    {
        $d = MapaRedDevice::find($id);

        return $d && $d->type === 'olt' ? $d : null;
    }

    private static function normalizar(string $s): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(\Illuminate\Support\Str::ascii($s)));
    }

    /** Sugerencias por parecido de nombre (0–100), de mayor a menor. Solo sugieren: no ligan nada. */
    private function sugerencias(string $nombre): array
    {
        $n = self::normalizar($nombre);
        $tokens = array_filter(preg_split('/[^A-Z0-9]+/', mb_strtoupper(\Illuminate\Support\Str::ascii($nombre))) ?: [], fn ($t) => strlen($t) >= 2);

        return collect($this->fuente->olts())->map(function ($o) use ($n, $tokens) {
            $m = self::normalizar($o['nombre']);
            similar_text($n, $m, $pct);
            $comunes = count(array_intersect($tokens, array_filter(preg_split('/[^A-Z0-9]+/', mb_strtoupper(\Illuminate\Support\Str::ascii($o['nombre']))) ?: [])));
            $puntaje = (int) round(min(100, $pct + 10 * $comunes));

            return $o + ['puntaje' => $puntaje];
        })->sortByDesc('puntaje')->values()->all();
    }

    /** GET /mapa-red/api/devices/{id}/olt — liga actual, sugerencias, datos y carga estimada de la OLT ligada. */
    public function show(int $id): JsonResponse
    {
        $d = $this->equipoOlt($id);
        if (! $d) {
            return response()->json(['message' => 'Solo un equipo OLT del mapa se liga con el módulo OLTs.'], 422);
        }
        $ligada = $d->olt_id ? $this->fuente->olt((int) $d->olt_id) : null;
        $tarjetas = $ligada ? $this->fuente->tarjetasPon($ligada['id']) : [];
        $data = is_array($d->data) ? $d->data : [];

        return response()->json([
            'device_id' => $d->id,
            'olt_id' => $d->olt_id,
            'olt' => $ligada,
            'origen' => $this->fuente->origen(),
            'sugerencias' => $this->sugerencias((string) $d->name),
            'tarjetas' => $tarjetas,
            'carga' => $ligada ? $this->carga->estimar($ligada['id']) : null,
            'puertos_pon' => $ligada ? $this->fuente->puertosPon($ligada['id']) : [],
            'primera_tarjeta' => (int) ($data['primera_tarjeta'] ?? 1),
            // Si la OLT ligada rotula su primera tarjeta PON con el slot 0, se sugiere 0 (si no, 1).
            'primera_sugerida' => $tarjetas ? (int) min(1, $tarjetas[0]['slot']) : null,
        ]);
    }

    /** PUT /mapa-red/api/devices/{id}/olt — liga (o quita la liga) por confirmación de la persona. */
    public function ligar(Request $request, int $id): JsonResponse
    {
        $v = $request->validate([
            'olt_id' => 'present|nullable|integer',
            'primera_tarjeta' => 'nullable|integer|in:0,1',
        ]);
        $d = $this->equipoOlt($id);
        if (! $d) {
            return response()->json(['message' => 'Solo un equipo OLT del mapa se liga con el módulo OLTs.'], 422);
        }
        $oltId = $v['olt_id'] ?? null;
        if ($oltId !== null && ! $this->fuente->olt((int) $oltId)) {
            return response()->json(['message' => 'Esa OLT no existe en el módulo OLTs.'], 422);
        }
        $antes = $d->olt_id;
        $d->olt_id = $oltId;
        if (array_key_exists('primera_tarjeta', $v) && $v['primera_tarjeta'] !== null) {
            $data = is_array($d->data) ? $d->data : [];
            $data['primera_tarjeta'] = (int) $v['primera_tarjeta'];
            unset($data['primera_tarjeta_supuesta']); // #1790: confirmada por una persona
            $d->data = $data;
        }
        $d->save();
        if ((string) $antes !== (string) $oltId) {
            MapaRedHistorial::registrarEdicion(MapaRedDevice::class, $d->id, 'olt_id', $antes, $oltId);
        }

        return $this->show($id);
    }
}
