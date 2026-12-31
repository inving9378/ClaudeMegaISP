<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * #2463 — crea o mueve el drop (caja NAP → domicilio) cuando el cliente queda con nomenclatura. Un drop por cliente
 * en `mapared_drops` (#2428). Sin interruptor `mapared.drop_automatico` no consulta ni escribe nada. Nunca lanza:
 * un fallo aquí no deshace el guardado del cliente.
 *
 * - Caja en «proyectos» (classification != network) o que no es de servicio: no genera drop.
 * - Sin coordenadas del domicilio: se liga igual, revision = sin_domicilio, sin punto final.
 * - Distancia caja→domicilio > umbral: revision = revisar (no se dibuja como válido hasta confirmar).
 * - Cambio de caja: el mismo drop se mueve (origen nuevo) y conserva las coordenadas del domicilio.
 * - Un drop «dejado» o «retirado» no se reutiliza: se crea uno nuevo y el dejado se queda como estaba (#3107).
 */
class DropAutomaticoService
{
    /**
     * #3107 — drops que NO se reutilizan al volver a ligar al cliente. «dejado» (#2429) es un cable que se quedó
     * instalado en un domicilio anterior: sigue siendo de ese domicilio, no se mueve a la caja nueva.
     */
    public const ESTADOS_NO_REUSABLES = ['retirado', 'dejado'];

    public static function activo(): bool
    {
        return (bool) config('mapared.drop_automatico');
    }

    /** @return ?MapaRedDrop el drop vigente del cliente, o null si no aplica */
    public function alLigar(int $clientId, int $cajaLayerId, ?int $nomenclaturaId = null, ?string $lote = null): ?MapaRedDrop
    {
        if (! self::activo()) {
            return null;
        }
        try {
            $caja = DB::table('mapared_layers')->where('id', $cajaLayerId)->where('dialog', 'service_box')
                ->where('classification', 'network')->first(['id', 'coords']);
            if (! $caja) {
                return null;
            }
            $origen = self::punto(is_string($caja->coords) ? json_decode($caja->coords, true) : $caja->coords);
            $fin = self::puntoDeTexto((string) DB::table('client_main_information')->where('client_id', $clientId)->orderBy('id')
                ->selectRaw(ClientMainInformation::sqlCoordenadas().' AS punto')->value('punto'));

            $drop = MapaRedDrop::where('client_id', $clientId)->whereNotIn('estado', self::ESTADOS_NO_REUSABLES)->orderByDesc('id')->first() ?? new MapaRedDrop(['client_id' => $clientId, 'estado' => 'activo']);
            // Conserva el domicilio ya guardado (puede haberlo corregido el técnico); solo lo toma de la ficha si falta.
            if ($drop->lat_fin === null || $drop->lng_fin === null) {
                [$drop->lat_fin, $drop->lng_fin] = $fin ?? [null, null];
            }
            $cambioCaja = $drop->caja_layer_id !== null && (int) $drop->caja_layer_id !== $cajaLayerId;
            $drop->caja_layer_id = $cajaLayerId;
            $drop->nomenclatura_id = $nomenclaturaId;
            [$drop->lat_origen, $drop->lng_origen] = $origen ?? [null, null];
            $drop->origen = $drop->origen ?? 'automatico';
            $drop->lote = $drop->lote ?? $lote;
            if ($drop->revision !== 'confirmado' || $cambioCaja) {
                $drop->revision = $this->revision($drop);
            }
            $drop->save();

            return $drop;
        } catch (\Throwable $e) {
            Log::warning('MapaRed: no se pudo crear el drop automático', ['client_id' => $clientId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** #3105 — ¿la ficha tiene un punto usable? Lee `geodata` (la única columna de coordenadas). */
    public static function clienteTieneCoordenadas(int $clientId): bool
    {
        return self::coordenadasDeCliente($clientId) !== null;
    }

    /** @return ?array{0:float,1:float} lat y lng de la ficha del cliente. */
    public static function coordenadasDeCliente(int $clientId): ?array
    {
        $f = DB::table('client_main_information')->where('client_id', $clientId)->orderBy('id')->first(['geodata']);

        return $f === null ? null : (self::puntoDeTexto((string) $f->geodata));
    }

    /** ok | sin_domicilio | revisar según el punto final y la distancia. */
    private function revision(MapaRedDrop $d): string
    {
        if ($d->lat_fin === null || $d->lng_fin === null) {
            return 'sin_domicilio';
        }
        if ($d->lat_origen === null || $d->lng_origen === null) {
            return 'revisar';
        }
        $m = MapaRedDrop::haversine((float) $d->lat_origen, (float) $d->lng_origen, (float) $d->lat_fin, (float) $d->lng_fin);

        return $m > (float) config('mapared.drop_umbral_revision_m', 300) ? 'revisar' : 'ok';
    }

    /** @return ?array{0:float,1:float} */
    private static function punto($c): ?array
    {
        if (! is_array($c) || ! isset($c['lat'], $c['lng']) || ! is_numeric($c['lat']) || ! is_numeric($c['lng'])) {
            return null;
        }

        return self::valido((float) $c['lat'], (float) $c['lng']);
    }

    /** @return ?array{0:float,1:float} «lat,lng» */
    public static function puntoDeTexto(string $t): ?array
    {
        $p = array_map('trim', explode(',', $t));

        return count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1]) ? self::valido((float) $p[0], (float) $p[1]) : null;
    }

    private static function valido(float $lat, float $lng): ?array
    {
        return abs($lat) <= 90 && abs($lng) <= 180 && ! ($lat == 0 && $lng == 0) ? [$lat, $lng] : null;
    }
}
