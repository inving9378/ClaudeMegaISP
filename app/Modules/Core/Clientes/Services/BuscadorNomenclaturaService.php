<?php

namespace App\Modules\Core\Clientes\Services;

use App\Models\Nomenclature;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\DropAutomaticoService;
use App\Modules\Addons\MapaRed\Services\PuertoClienteService;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use App\Services\LogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #1931 (Nomenclatura automática 4/6) — buscador de cajas para el alta de servicio.
 * Lista cajas de segundo nivel EN RED con sus puertos libres y ocupa un puerto con un UPDATE condicional
 * (`where client_id is null`), sin la carrera de leer y luego escribir. #2331: un puerto está libre si existe
 * en el splitter de la caja, no lo ocupa nadie en el mapa y su fila de `nomenclatures` no tiene cliente. #2072: una primera página vacía siempre explica por qué (`mensaje`).
 * La liga cliente→fila→caja va por ids: renombrar la caja no la rompe.
 * #3155: orden antes de paginar; primero las que se pueden elegir y, entre ellas, de la más cercana al cliente
 * a la más lejana o, sin ubicación, por distrito, zona y caja (numérico).
 */
class BuscadorNomenclaturaService
{
    public const LIMITE_MAXIMO = 50;

    /** Aviso de la última asignación (p. ej. el puerto anterior no se pudo liberar en el mapa). */
    public ?string $aviso = null;

    /** #2345 — la última asignación dio un puerto que el cliente no tenía. */
    public bool $nueva = false;

    public function __construct(private PuertoClienteService $mapa)
    {
    }

    /** @return array{data:array<int,array<string,mixed>>,has_more:bool,mensaje?:string} */
    public function buscar(?string $q, int $page = 1, int $limite = 20, ?int $clientId = null): array
    {
        $limite = max(1, min(self::LIMITE_MAXIMO, $limite));
        $page = max(1, $page);

        $query = DB::table('nomenclatures as n')
            ->join('mapared_layers as l', 'l.id', '=', 'n.mapared_layer_id')
            ->where('l.classification', 'network')
            ->where('l.dialog', 'service_box')
            ->groupBy('l.id', 'l.lat', 'l.lng', 'l.data', 'l.text')
            ->selectRaw('l.id as layer_id, l.lat, l.lng, l.data, l.text, MIN(n.name) as primer_nombre, '
                . 'SUM(n.client_id IS NULL) as libres');

        $q = trim((string) $q);
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->whereIn('l.id', fn ($s) => $s->select('mapared_layer_id')->from('nomenclatures')
                ->whereNotNull('mapared_layer_id')->where('name', 'like', $like));
        }

        $filas = $this->ordenar($query->get(), $clientId ? DropAutomaticoService::coordenadasDeCliente($clientId) : null);
        $hayMas = $filas->count() > $page * $limite;

        $pagina = $filas->slice(($page - 1) * $limite, $limite);
        $cajas = $pagina->pluck('layer_id')->map(fn ($i) => (int) $i)->all();
        $enMapa = $this->mapa->puertosDeCajas($cajas);
        $catalogo = DB::table('nomenclatures')->whereIn('mapared_layer_id', $cajas)->orderBy('id')
            ->get(['id', 'name', 'client_id', 'mapared_layer_id'])->groupBy('mapared_layer_id');
        $mios = $clientId ? $this->mapa->idsEnMapa($clientId) : [];
        $enFichas = $this->filasEnFichasDeOtros($catalogo->flatten(1)->pluck('id')->all(), $clientId);

        $data = $pagina->map(function ($f) use ($enMapa, $catalogo, $mios, $clientId, $enFichas) {
            $splitter = $enMapa[(int) $f->layer_id] ?? [];
            $puertos = $this->ofrecibles($catalogo[$f->layer_id] ?? collect(), $splitter, $clientId, $mios, $enFichas);
            $libres = count(array_filter($puertos, fn ($p) => ! $p['propio']));
            $total = count($splitter);
            $codigo = explode(':', (string) $f->primer_nombre)[0];
            $aviso = $puertos ? null : ($total ? 'sin puertos libres' : 'sin splitter en el mapa');

            return [
                'layer_id' => (int) $f->layer_id,
                'nomenclatura' => $codigo,
                'ubicacion' => $this->ubicacion($f),
                'zona' => $this->zona($codigo),
                'distancia_m' => $f->distancia === null ? null : (int) round($f->distancia),
                'libres' => $libres,
                'total' => $total,
                'puertos' => $puertos,
                'disabled' => ! $puertos,
                'aviso' => $aviso,
                'etiqueta' => $codigo . ' · ' . ($total ? $libres . ' de ' . $total . ' libres' : $aviso),
            ];
        })->values()->all();

        $r = ['data' => $data, 'has_more' => $hayMas];
        if (! $data && $page === 1) {
            $r['mensaje'] = $this->porQueNoHayResultados($q);
        }

        return $r;
    }

    /** @param ?array{0:float,1:float} $cliente */
    private function ordenar(Collection $filas, ?array $cliente): Collection
    {
        // Aparte y una sola vez: como EXISTS dentro de la consulta agrupada se evalúa por cada fila del catálogo.
        $ids = $filas->pluck('layer_id')->all();
        $conSplitter = DB::table('mapared_devices')->whereIn('layer_id', $ids)->where('type', 'splitter')->select('layer_id')
            ->union(DB::table('mapared_caja_salidas')->whereIn('layer_id', $ids)->select('layer_id'))
            ->pluck('layer_id')->flip();

        foreach ($filas as $f) {
            $f->con_splitter = isset($conSplitter[$f->layer_id]);
            $f->distancia = $cliente && is_numeric($f->lat) && is_numeric($f->lng)
                ? MapaRedDrop::haversine($cliente[0], $cliente[1], (float) $f->lat, (float) $f->lng)
                : null;
        }

        return $filas->sort(fn ($a, $b) => [(int) $b->con_splitter, $b->libres > 0, $a->distancia ?? INF]
            <=> [(int) $a->con_splitter, $a->libres > 0, $b->distancia ?? INF]
            ?: strnatcasecmp($a->primer_nombre, $b->primer_nombre)
            ?: $a->layer_id <=> $b->layer_id)->values();
    }

    /** «Distrito 1 · Zona 12» sacado del código de la caja; null si el código no lo trae. */
    private function zona(string $codigo): ?string
    {
        return preg_match('/^D(\d+)Z(\d+)C/i', $codigo, $m) ? "Distrito {$m[1]} · Zona {$m[2]}" : null;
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
     * #3281 — «un cliente por puerto» también contra las fichas: filas que la ficha de OTRO cliente vigente tiene
     * puestas (`box_nomenclator`), aunque el catálogo no las marque. Es validación de aplicación, sin índice único, y
     * no corrige nada de lo ya duplicado (eso lo lista `mapared:descuadres-nomenclatura`). La fila que la ficha del
     * propio cliente ya tiene no cuenta: lo existente no se bloquea. Con el interruptor apagado, ninguna.
     *
     * @param  int[]  $filaIds
     * @return array<int,true>
     */
    public function filasEnFichasDeOtros(array $filaIds, ?int $clientId): array
    {
        if (! $filaIds || ! config('mapared.un_cliente_por_puerto')) {
            return [];
        }
        $valores = array_map('strval', $filaIds);
        $propia = $clientId ? (string) DB::table('client_additional_information')->where('client_id', $clientId)
            ->whereNull('deleted_at')->value('box_nomenclator') : '';

        return DB::table('client_additional_information as a')
            ->join('client_main_information as m', 'm.client_id', '=', 'a.client_id')
            ->whereNull('a.deleted_at')->whereNull('m.deleted_at')
            ->whereIn('m.estado', ['Activo', 'Bloqueado', 'Inactivo'])
            ->whereIn('a.box_nomenclator', array_diff($valores, [$propia]))
            ->when($clientId, fn ($q) => $q->where('a.client_id', '<>', $clientId))
            ->pluck('a.box_nomenclator')
            ->mapWithKeys(fn ($v) => [(int) $v => true])
            ->all();
    }

    /**
     * Puertos que se pueden dar: fila del catálogo sin cliente (o del propio cliente), con salida «N» en el
     * splitter y sin otro ocupante en el mapa. Una fila por puerto, en orden.
     *
     * @param  array<int,int[]>  $splitter  puerto N => ocupantes en el mapa
     * @param  array<int,true>  $enFichas  filas puestas en la ficha de otro cliente (`filasEnFichasDeOtros`)
     * @return array<int,array{id:int,puerto:int,nombre:string,etiqueta:string,propio:bool}>
     */
    private function ofrecibles(iterable $catalogo, array $splitter, ?int $clientId, array $mios, array $enFichas): array
    {
        $out = [];
        $tomados = [];
        foreach ($catalogo as $fila) {
            $n = PuertoClienteService::puertoDeNombre($fila->name);
            if ($n !== null && (isset($enFichas[(int) $fila->id]) || ($fila->client_id !== null && (int) $fila->client_id !== $clientId))) {
                $tomados[$n] = true;
            }
        }
        foreach ($catalogo as $fila) {
            $n = PuertoClienteService::puertoDeNombre($fila->name);
            $propio = $clientId !== null && $fila->client_id !== null && (int) $fila->client_id === $clientId;
            if ($n === null || ! isset($splitter[$n]) || (! $propio && ($fila->client_id !== null || isset($tomados[$n]) || array_diff($splitter[$n], $mios)))) {
                continue;
            }
            if (! isset($out[$n]) || $propio) {
                $out[$n] = ['id' => (int) $fila->id, 'puerto' => $n, 'nombre' => (string) $fila->name,
                    'etiqueta' => $fila->name . ($propio ? ' (actual)' : ''), 'propio' => $propio];
            }
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * Asigna al cliente el puerto elegido (`$filaId`; sin él, el primero libre) de la caja. Debe correr dentro de
     * la transacción del llamador (o abre la suya). Lanza ValidationException si la caja no está en Red y
     * PuertoNoDisponible si el puerto no existe o ya no está libre.
     */
    public function ocupar(int $layerId, int $clientId, ?int $filaId = null): Nomenclature
    {
        $this->aviso = null;
        $this->nueva = false;

        return DB::transaction(function () use ($layerId, $clientId, $filaId) {
            $enRed = DB::table('mapared_layers')->where('id', $layerId)->where('classification', 'network')
                ->where('dialog', 'service_box')->lockForUpdate()->exists();
            if (! $enRed) {
                throw ValidationException::withMessages(['nomenclatura_id' => ['Esa caja no está en Red; no puede recibir clientes.']]);
            }

            $anterior = Nomenclature::where('client_id', $clientId)->first();
            $splitter = $this->mapa->puertosDeCajas([$layerId])[$layerId] ?? [];
            $catalogo = Nomenclature::where('mapared_layer_id', $layerId)->orderBy('id')->lockForUpdate()->get();
            $puertos = $this->ofrecibles($catalogo, $splitter, $clientId, $this->mapa->idsEnMapa($clientId),
                $this->filasEnFichasDeOtros($catalogo->pluck('id')->all(), $clientId));

            if ($filaId) {
                $elegido = collect($puertos)->firstWhere('id', $filaId);
                if (! $elegido) {
                    throw PuertoNoDisponible::withMessages(['nomenclatura_id' => [$this->porQueNoSePuede($catalogo->firstWhere('id', $filaId), $splitter)]]);
                }
            } else {
                $elegido = collect($puertos)->firstWhere('propio', false);
                if (! $elegido) {
                    throw PuertoNoDisponible::withMessages(['nomenclatura_id' => ['La caja se quedó sin puertos libres. Elige otra.']]);
                }
            }

            $fila = $catalogo->firstWhere('id', $elegido['id']);
            if (! $elegido['propio'] && Nomenclature::where('id', $fila->id)->whereNull('client_id')->update(['client_id' => $clientId]) !== 1) {
                throw PuertoNoDisponible::withMessages(['nomenclatura_id' => ['El puerto ' . $elegido['puerto'] . ' ya está ocupado.']]);
            }
            if ($anterior && $anterior->id !== $fila->id) {
                Nomenclature::where('id', $anterior->id)->where('client_id', $clientId)->update(['client_id' => null]);
                $this->aviso = $this->mapa->alQuitarNomenclatura($anterior, $clientId);
            }
            DB::table('client_additional_information')->where('client_id', $clientId)->update(['box_nomenclator' => (string) $fila->id]);
            $this->nueva = ! $elegido['propio'];
            if ($this->nueva) {
                $this->bitacora($clientId, $anterior, $fila);
            }

            return $fila->fresh();
        });
    }

    /**
     * #3128 — asigna una fila concreta del catálogo (Configuración y «Nomenclatura ONU») con el mismo candado que
     * ocupar(): bloqueo de la caja y de la fila, UPDATE condicional y ficha al día. A diferencia de ocupar(),
     * admite filas sin caja o de cajas sin splitter en el mapa. Las validaciones de «reservada» son del llamador.
     *
     * @return ?Nomenclature la nomenclatura que el cliente tenía antes
     */
    public function asignarFila(int $filaId, int $clientId): ?Nomenclature
    {
        $this->aviso = null;

        return DB::transaction(function () use ($filaId, $clientId) {
            $layerId = (int) Nomenclature::where('id', $filaId)->value('mapared_layer_id');
            if ($layerId) {
                DB::table('mapared_layers')->where('id', $layerId)->lockForUpdate()->exists();
            }
            $fila = Nomenclature::where('id', $filaId)->lockForUpdate()->first();
            if (! $fila || ($fila->client_id !== null && (int) $fila->client_id !== $clientId)) {
                throw PuertoNoDisponible::withMessages(['nomenclatura_id' => ['Esta Nomenclatura esta siendo Usada']]);
            }
            $splitter = $layerId ? ($this->mapa->puertosDeCajas([$layerId])[$layerId] ?? []) : [];
            if ($splitter) {
                $catalogo = Nomenclature::where('mapared_layer_id', $layerId)->orderBy('id')->lockForUpdate()->get();
                $libres = $this->ofrecibles($catalogo, $splitter, $clientId, $this->mapa->idsEnMapa($clientId));
                if (! collect($libres)->firstWhere('id', $fila->id)) {
                    throw PuertoNoDisponible::withMessages(['nomenclatura_id' => [$this->porQueNoSePuede($fila, $splitter)]]);
                }
            }

            $anterior = Nomenclature::where('client_id', $clientId)->where('id', '<>', $fila->id)->first();
            Nomenclature::where('id', $fila->id)->update(['client_id' => $clientId]);
            Nomenclature::where('client_id', $clientId)->where('id', '<>', $fila->id)->update(['client_id' => null]);
            if ($anterior) {
                $this->aviso = $this->mapa->alQuitarNomenclatura($anterior, $clientId);
            }
            DB::table('client_additional_information')->where('client_id', $clientId)->update(['box_nomenclator' => (string) $fila->id]);

            return $anterior;
        });
    }

    private function porQueNoSePuede(?Nomenclature $fila, array $splitter): string
    {
        $n = $fila ? PuertoClienteService::puertoDeNombre($fila->name) : null;
        if ($n === null) {
            return 'Ese puerto no es de la caja elegida.';
        }

        return isset($splitter[$n]) ? "El puerto {$n} ya está ocupado." : "El puerto {$n} no existe en el splitter de la caja.";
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
