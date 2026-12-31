<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #3149 — el drop visto desde la orden. Al cerrar un cambio de domicilio se pregunta si se retiró el del
 * domicilio anterior (Sí = «retirado»; No = «dejado»). Al crear una instalación se avisa si ya hay uno «dejado»
 * en el domicilio; si se elige reconectar, se aplica al cerrar la orden (una orden cancelada no mueve nada).
 */
class DropOrdenService
{
    private const TABLA = 'mapared_drop_orden_respuestas';

    public const RETIRO = 'retiro_anterior';

    public const RECONEXION = 'reconexion';

    /** ¿Falta contestar para poder cerrar? `$canal`: 'portal' o 'app'; otros cierres no se frenan. */
    public function faltaPreguntaRetiro(?string $canal, string $origen, int $ordenId, ?int $tipoId): bool
    {
        if (! $this->preguntaActiva($canal) || ! $this->esCambioDeDomicilio($tipoId)) {
            return false;
        }

        return ! DB::table(self::TABLA)->where(['origen' => $origen, 'orden_id' => $ordenId, 'pregunta' => self::RETIRO])->exists();
    }

    public function preguntaActiva(?string $canal): bool
    {
        $activa = match ($canal) {
            'portal' => (bool) config('mapared.pregunta_drop_domicilio'),
            'app' => config('mapared.pregunta_drop_domicilio') && config('mapared.pregunta_drop_domicilio_app'),
            default => false,
        };

        return $activa && Schema::hasTable(self::TABLA);
    }

    public function esCambioDeDomicilio(?int $tipoId): bool
    {
        return $tipoId !== null && in_array($tipoId, config('mapared.tipos_orden_cambio_domicilio', []), true);
    }

    /**
     * Guarda la respuesta y mueve el estado de los drops que el cliente ya tenía antes de la orden. Uno que se
     * tocó después de crearse la orden y sigue «activo» puede ser ya el del domicilio nuevo: no se toca.
     *
     * @param  int|null  $clientId  `clients.id`
     * @return int drops actualizados
     */
    public function responderRetiro(string $origen, int $ordenId, ?int $clientId, bool $retirado, mixed $ordenCreada, ?int $userId): int
    {
        return DB::transaction(function () use ($origen, $ordenId, $clientId, $retirado, $ordenCreada, $userId) {
            $drops = collect();
            if ($clientId) {
                $drops = MapaRedDrop::where('client_id', $clientId)
                    ->whereIn('estado', [MapaRedDrop::ACTIVO, MapaRedDrop::DEJADO])
                    ->when($ordenCreada, fn ($q) => $q->where('created_at', '<=', $ordenCreada)
                        ->where(fn ($w) => $w->where('estado', MapaRedDrop::DEJADO)->orWhere('updated_at', '<=', $ordenCreada)))
                    ->lockForUpdate()->get();
            }
            foreach ($drops as $d) {
                $d->estado = $retirado ? MapaRedDrop::RETIRADO : MapaRedDrop::DEJADO;
                $d->save();
            }
            DB::table(self::TABLA)->updateOrInsert(
                ['origen' => $origen, 'orden_id' => $ordenId, 'pregunta' => self::RETIRO],
                [
                    'respuesta' => $retirado ? 'si' : 'no', 'client_id' => $clientId, 'user_id' => $userId,
                    'drop_id' => $drops->count() === 1 ? $drops->first()->id : null,
                    'aplicado_at' => $drops->isEmpty() ? null : now(), 'created_at' => now(), 'updated_at' => now(),
                ]
            );

            return $drops->count();
        });
    }

    /**
     * Drops «dejado» a no más de `mapared.aviso_drop_metros` del domicilio del cliente. Solo códigos y metros:
     * nada del cliente anterior. Sin coordenadas del domicilio no hay aviso.
     *
     * @param  int  $clientId  `clients.id`
     * @return array<int,array{drop_id:int,caja:string,folio:?string,metros:int}>
     */
    public function avisoInstalacion(int $clientId): array
    {
        $aqui = $this->coordenadas(DB::table('client_main_information')->where('client_id', $clientId)->value('geodata'));
        if (! $aqui) {
            return [];
        }
        $radio = (float) config('mapared.aviso_drop_metros');
        $filas = DB::table('mapared_drops as d')
            ->leftJoin('mapared_layers as l', 'l.id', '=', 'd.caja_layer_id')
            ->leftJoin('client_main_information as c', 'c.client_id', '=', 'd.client_id')
            ->where('d.estado', MapaRedDrop::DEJADO)
            ->get(['d.id', 'd.caja_layer_id', 'd.folio_etiqueta', 'd.lat_fin', 'd.lng_fin', 'c.geodata', 'l.nombre_gen']);
        $domicilio = app(DropDomicilioService::class);
        $avisos = [];
        foreach ($filas as $f) {
            // El punto final del cable; si no lo tiene, el domicilio de quien lo usaba (solo para medir).
            $alla = $f->lat_fin !== null && $f->lng_fin !== null ? [(float) $f->lat_fin, (float) $f->lng_fin] : $this->coordenadas($f->geodata);
            if (! $alla || ($m = MapaRedDrop::haversine($aqui[0], $aqui[1], $alla[0], $alla[1])) > $radio) {
                continue;
            }
            $avisos[$f->id] = [
                'drop_id' => (int) $f->id,
                'caja' => $domicilio->codigoCaja($f->caja_layer_id === null ? null : (int) $f->caja_layer_id, $f->nombre_gen)['caja'],
                'folio' => $f->folio_etiqueta,
                'metros' => (int) round($m),
            ];
        }
        usort($avisos, fn ($a, $b) => $a['metros'] <=> $b['metros']);

        return array_slice($avisos, 0, 3);
    }

    /** Guarda lo que se eligió en el aviso; 'reconectar' se aplica al cerrar la orden. */
    public function registrarDecision(string $origen, int $ordenId, int $dropId, string $respuesta, ?int $clientId, ?int $userId): void
    {
        if (! Schema::hasTable(self::TABLA)) {
            return;
        }
        DB::table(self::TABLA)->updateOrInsert(
            ['origen' => $origen, 'orden_id' => $ordenId, 'pregunta' => self::RECONEXION],
            ['respuesta' => $respuesta, 'drop_id' => $dropId, 'client_id' => $clientId, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /** Al cerrar la orden: el drop elegido vuelve a quedar en uso, sin consumir fibra. */
    public function aplicarReconexion(string $origen, int $ordenId, ?int $clientId): bool
    {
        if (! Schema::hasTable(self::TABLA)) {
            return false;
        }
        $r = DB::table(self::TABLA)->where(['origen' => $origen, 'orden_id' => $ordenId, 'pregunta' => self::RECONEXION])
            ->where('respuesta', 'reconectar')->whereNull('aplicado_at')->first();
        $drop = $r ? MapaRedDrop::find($r->drop_id) : null;
        $clientId ??= $r?->client_id;
        if (! $drop || ! $clientId || ! app(DropDomicilioService::class)->reconectar($drop, (int) $clientId)['ok']) {
            return false;
        }
        DB::table(self::TABLA)->where('id', $r->id)->update(['aplicado_at' => now(), 'updated_at' => now()]);

        return true;
    }

    /** «lat,lng» → [lat, lng], o null. */
    private function coordenadas(?string $geo): ?array
    {
        $p = array_map('trim', explode(',', (string) $geo));
        if (count($p) !== 2 || ! is_numeric($p[0]) || ! is_numeric($p[1]) || ((float) $p[0] == 0 && (float) $p[1] == 0)) {
            return null;
        }

        return [(float) $p[0], (float) $p[1]];
    }
}
