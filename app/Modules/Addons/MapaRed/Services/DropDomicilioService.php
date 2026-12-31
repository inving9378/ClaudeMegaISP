<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Nomenclatura\NumeroCaja;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * #3106 — el cable que se queda en el domicilio: marcarlo al liberar la salida, folio de la etiqueta y reconexión
 * sin consumo. No crea ligas nuevas: usa `mapared_drops` (salida_id, caja_layer_id, client_id).
 */
class DropDomicilioService
{
    /** Interruptor: con él, liberar una salida deja el drop como «dejado» en vez de retirarlo. */
    public static function liberarDejaDrop(): bool
    {
        return (bool) config('mapared.liberar_deja_drop');
    }

    /**
     * Pasa a $estado los drops de una salida de caja de servicio (`mapared_caja_salidas`, fila antes de liberarla).
     * Toma los ligados por salida y el automático del mismo cliente en la caja. Si no hay ninguno, lo registra.
     */
    public function alLiberarSalida(object $salida, string $estado = MapaRedDrop::DEJADO): void
    {
        $cajaId = $salida->layer_id ?? null;
        // `cliente_id` de la salida es client_main_information.id; el drop guarda clients.id.
        $clientId = empty($salida->cliente_id) ? null
            : DB::table('client_main_information')->where('id', $salida->cliente_id)->value('client_id');

        $drops = MapaRedDrop::where(function ($q) use ($salida, $cajaId, $clientId) {
            $q->where('salida_id', $salida->id);
            if ($cajaId && $clientId) {
                $q->orWhere(fn ($w) => $w->whereNull('salida_id')->where('caja_layer_id', $cajaId)->where('client_id', $clientId));
            }
        })->get();
        $vigentes = $drops->where('estado', MapaRedDrop::ACTIVO);

        if ($vigentes->isEmpty()) {
            $yaRegistrado = $drops->contains(fn ($d) => $d->estado === $estado
                && ($clientId === null || $d->client_id === null || (int) $d->client_id === (int) $clientId));
            if (! $yaRegistrado) {
                MapaRedDrop::create(['salida_id' => $salida->id, 'caja_layer_id' => $cajaId, 'client_id' => $clientId, 'estado' => $estado]);
            }

            return;
        }
        foreach ($vigentes as $d) {
            $d->estado = $estado;
            $d->salida_id ??= $salida->id;
            $d->caja_layer_id ??= $cajaId;
            $d->save();
        }
    }

    /**
     * Pone, cambia o quita (null) el folio de la etiqueta. Único por caja de servicio.
     *
     * @return array{ok:bool,motivo:?string}
     */
    public function asignarFolio(MapaRedDrop $drop, ?string $folio): array
    {
        $folio = mb_strtoupper(trim((string) $folio)) ?: null;
        if ($folio !== null) {
            if (mb_strlen($folio) > 40) {
                return ['ok' => false, 'motivo' => 'folio_muy_largo'];
            }
            $drop->caja_layer_id ??= $drop->salida_id
                ? DB::table('mapared_caja_salidas')->where('id', $drop->salida_id)->value('layer_id') : null;
            if (! $drop->caja_layer_id) {
                return ['ok' => false, 'motivo' => 'sin_caja'];
            }
            if (MapaRedDrop::where('caja_layer_id', $drop->caja_layer_id)->where('folio_etiqueta', $folio)
                ->whereKeyNot($drop->getKey())->exists()) {
                return ['ok' => false, 'motivo' => 'folio_en_uso'];
            }
        }
        $drop->folio_etiqueta = $folio;
        try {
            $drop->save();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }

            return ['ok' => false, 'motivo' => 'folio_en_uso'];
        }

        return ['ok' => true, 'motivo' => null];
    }

    /**
     * Zona y código de una caja sin texto libre: el nombre solo sale si sigue la nomenclatura.
     *
     * @return array{zona:string,caja:string}
     */
    public function codigoCaja(?int $cajaId, ?string $nombre): array
    {
        $p = (new NumeroCaja())->reconocer($nombre);

        return [
            'zona' => $p ? $p['distrito'].'Z'.$p['zona'] : 'sin zona',
            'caja' => $p ? mb_strtoupper(trim($nombre)) : ($cajaId ? "CAJA-{$cajaId}" : 'sin caja'),
        ];
    }

    /**
     * SOLO LECTURA: drops «dejado» (instalados sin cliente) por caja. Solo códigos, conteos y metros: el nombre de
     * la caja sale únicamente si sigue la nomenclatura (puede traer texto libre con nombres); si no, «CAJA-{id}».
     * Los metros suman la longitud registrada; los que no la tienen se cuentan aparte.
     *
     * @return array<int,array{zona:string,caja_id:?int,caja:string,drops:int,metros:int,sin_medida:int,folios:string[]}>
     */
    public function reporteDejados(): array
    {
        $filas = [];
        $q = DB::table('mapared_drops as d')->leftJoin('mapared_layers as l', 'l.id', '=', 'd.caja_layer_id')
            ->where('d.estado', MapaRedDrop::DEJADO)->orderBy('d.id')
            ->get(['d.caja_layer_id', 'd.longitud_m', 'd.folio_etiqueta', 'l.nombre_gen']);
        foreach ($q as $d) {
            $id = $d->caja_layer_id === null ? null : (int) $d->caja_layer_id;
            if (! isset($filas[$id ?? 0])) {
                $c = $this->codigoCaja($id, $d->nombre_gen);
                $filas[$id ?? 0] = [
                    'zona' => $c['zona'],
                    'caja_id' => $id,
                    'caja' => $c['caja'],
                    'drops' => 0, 'metros' => 0.0, 'sin_medida' => 0, 'folios' => [],
                ];
            }
            $f = &$filas[$id ?? 0];
            $f['drops']++;
            $f['metros'] += (float) $d->longitud_m;
            $f['sin_medida'] += (float) $d->longitud_m > 0 ? 0 : 1;
            if ($d->folio_etiqueta !== null) {
                $f['folios'][] = $d->folio_etiqueta;
            }
            unset($f);
        }
        $filas = array_map(fn ($f) => [...$f, 'metros' => (int) ceil($f['metros'])], array_values($filas));
        usort($filas, fn ($a, $b) => strnatcmp($a['zona'].'|'.$a['caja'], $b['zona'].'|'.$b['caja']));

        return $filas;
    }

    /**
     * Un cliente vuelve a usar el cable «dejado»: queda en uso y marcado como reconectado (no consume fibra).
     *
     * @param  int  $clientId  `clients.id`
     * @return array{ok:bool,motivo:?string}
     */
    public function reconectar(MapaRedDrop $drop, int $clientId, ?int $enlaceServicioId = null): array
    {
        return DB::transaction(function () use ($drop, $clientId, $enlaceServicioId) {
            $actual = MapaRedDrop::whereKey($drop->getKey())->lockForUpdate()->first();
            if (! $actual || $actual->estado !== MapaRedDrop::DEJADO) {
                return ['ok' => false, 'motivo' => 'no_esta_dejado'];
            }
            $actual->fill([
                'estado' => MapaRedDrop::ACTIVO, 'client_id' => $clientId,
                'enlace_servicio_id' => $enlaceServicioId, 'reconectado_at' => now(),
            ])->save();
            $drop->setRawAttributes($actual->getAttributes(), true);

            return ['ok' => true, 'motivo' => null];
        });
    }
}
