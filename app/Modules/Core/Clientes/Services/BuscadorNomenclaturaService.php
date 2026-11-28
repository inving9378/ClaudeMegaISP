<?php

namespace App\Modules\Core\Clientes\Services;

use App\Models\Nomenclature;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use App\Services\LogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #1931 (Nomenclatura automática 4/6) — buscador de cajas para el alta de servicio.
 * Lista cajas de segundo nivel EN RED con sus puertos libres (filas de `nomenclatures` sin cliente entre las
 * filas totales de la caja) y ocupa un puerto con un UPDATE condicional (`where client_id is null`), sin la
 * carrera de leer y luego escribir. #2072: una primera página vacía siempre explica por qué (`mensaje`).
 * La liga cliente→fila→caja va por ids: renombrar la caja no la rompe.
 */
class BuscadorNomenclaturaService
{
    public const LIMITE_MAXIMO = 50;

    /** @return array{data:array<int,array<string,mixed>>,has_more:bool,mensaje?:string} */
    public function buscar(?string $q, int $page = 1, int $limite = 20): array
    {
        $limite = max(1, min(self::LIMITE_MAXIMO, $limite));
        $page = max(1, $page);

        $query = DB::table('nomenclatures as n')
            ->join('mapared_layers as l', 'l.id', '=', 'n.mapared_layer_id')
            ->where('l.classification', 'network')
            ->where('l.dialog', 'service_box')
            ->groupBy('l.id', 'l.lat', 'l.lng', 'l.data', 'l.text')
            ->selectRaw('l.id as layer_id, l.lat, l.lng, l.data, l.text, MIN(n.name) as primer_nombre, '
                . 'COUNT(*) as total, SUM(n.client_id IS NULL) as libres')
            ->orderByRaw('SUM(n.client_id IS NULL) > 0 DESC')
            ->orderBy('primer_nombre')
            ->orderBy('l.id');

        $q = trim((string) $q);
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->whereIn('l.id', fn ($s) => $s->select('mapared_layer_id')->from('nomenclatures')
                ->whereNotNull('mapared_layer_id')->where('name', 'like', $like));
        }

        $filas = $query->offset(($page - 1) * $limite)->limit($limite + 1)->get();
        $hayMas = $filas->count() > $limite;

        $data = $filas->take($limite)->map(function ($f) {
            $libres = (int) $f->libres;
            $total = (int) $f->total;

            return [
                'layer_id' => (int) $f->layer_id,
                'nomenclatura' => explode(':', (string) $f->primer_nombre)[0],
                'ubicacion' => $this->ubicacion($f),
                'libres' => $libres,
                'total' => $total,
                'disabled' => $libres < 1,
                'aviso' => $libres < 1 ? 'sin puertos libres' : null,
                'etiqueta' => explode(':', (string) $f->primer_nombre)[0] . ' · ' . $libres . ' de ' . $total . ' libres',
            ];
        })->values()->all();

        $r = ['data' => $data, 'has_more' => $hayMas];
        if (! $data && $page === 1) {
            $r['mensaje'] = $this->porQueNoHayResultados($q);
        }

        return $r;
    }

    private function porQueNoHayResultados(string $q): string
    {
        $clave = NomenclaturaCaja::leer($q)[1];
        if ($clave !== null) {
            $clases = DB::table('mapared_layers')->where('dialog', 'service_box')->select('id', 'classification', 'nombre_gen')->orderBy('id')->cursor()
                ->filter(fn ($c) => NomenclaturaCaja::leer($c->nombre_gen)[1] === $clave)
                ->pluck('classification')->unique();
            if ($clases->contains('network')) {
                return "Hay una caja {$clave} en Red, pero su catálogo de nomenclatura no está ligado a ella (o la búsqueda no coincide). Pide a Mapa de Red que la ligue.";
            }
            if ($clases->isNotEmpty()) {
                return "La caja {$clave} está en Proyectos: todavía no puede recibir clientes.";
            }
        }

        $hayLigadas = DB::table('nomenclatures as n')->join('mapared_layers as l', 'l.id', '=', 'n.mapared_layer_id')
            ->where('l.classification', 'network')->where('l.dialog', 'service_box')->exists();
        if (! $hayLigadas) {
            return 'El catálogo de nomenclatura todavía no está ligado a las cajas en Red, por eso no aparece ninguna. Pide a Mapa de Red que lo ligue.';
        }

        return 'Ninguna caja en Red ligada al catálogo coincide con «' . $q . '».';
    }

    /**
     * Ocupa un puerto libre de la caja para el cliente. Debe correr dentro de la transacción del llamador
     * (o abre la suya). Lanza ValidationException si la caja no está en Red o se quedó sin puertos.
     */
    public function ocupar(int $layerId, int $clientId): Nomenclature
    {
        return DB::transaction(function () use ($layerId, $clientId) {
            $enRed = DB::table('mapared_layers')->where('id', $layerId)->where('classification', 'network')
                ->where('dialog', 'service_box')->lockForUpdate()->exists();
            if (! $enRed) {
                throw ValidationException::withMessages(['nomenclatura_id' => ['Esa caja no está en Red; no puede recibir clientes.']]);
            }

            $anterior = Nomenclature::where('client_id', $clientId)->first();

            for ($i = 0; $i < 5; $i++) {
                $fila = Nomenclature::where('mapared_layer_id', $layerId)->whereNull('client_id')->orderBy('id')->first();
                if (! $fila) {
                    break;
                }
                $afectadas = Nomenclature::where('id', $fila->id)->whereNull('client_id')->update(['client_id' => $clientId]);
                if ($afectadas === 1) {
                    if ($anterior && $anterior->id !== $fila->id) {
                        Nomenclature::where('id', $anterior->id)->where('client_id', $clientId)->update(['client_id' => null]);
                    }
                    DB::table('client_additional_information')->where('client_id', $clientId)->update(['box_nomenclator' => (string) $fila->id]);
                    $this->bitacora($clientId, $anterior, $fila);

                    return $fila->fresh();
                }
            }

            throw ValidationException::withMessages(['nomenclatura_id' => ['La caja se quedó sin puertos libres. Elige otra.']]);
        });
    }

    private function bitacora(int $clientId, ?Nomenclature $anterior, Nomenclature $fila): void
    {
        $client = \App\Models\Client::find($clientId);
        if (! $client) {
            return;
        }
        $quien = auth()->user()->name ?? 'sistema';
        (new LogService())->log($client, $anterior
            ? 'Nomenclatura cambiada de ' . $anterior->name . ' a ' . $fila->name . ' por ' . $quien . ' desde el alta de servicio'
            : 'Nomenclatura Asignada ' . $fila->name . ' por ' . $quien . ' desde el alta de servicio');
    }

    private function ubicacion(object $f): string
    {
        $data = is_string($f->data) ? (json_decode($f->data, true) ?: []) : (array) $f->data;
        foreach (['colonia', 'zona_nombre', 'zona'] as $k) {
            if (! empty($data[$k]) && is_scalar($data[$k])) {
                return ($k === 'zona' && is_numeric($data[$k]) ? 'Zona ' : '') . $data[$k];
            }
        }
        if ($f->lat !== null && $f->lng !== null) {
            return round((float) $f->lat, 5) . ', ' . round((float) $f->lng, 5);
        }

        return (string) ($f->text ?? '');
    }
}
