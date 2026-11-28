<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #2037 — troncales ya conectadas a un organizador del ODF del site. SOLO LECTURA: no copia ni escribe datos.
 * Fuente 1: conexiones hilo → puerto del mapa viejo (ruta = cable con el mismo nombre; hilo = buffer y número).
 * Fuente 2 (complemento): troncal que entra al site con el mismo nombre normalizado que un organizador del
 * site → todo el cable conectado; sin puerto guardado = «puerto sin registrar». Un empate ambiguo no marca y avisa.
 * `buffer` es el buffer corrido del cable (con buffers padre: 1.1…1.8, 2.1… → 1…8, 9…), como en `mapared_hilos`.
 * Consultas fijas por site, ninguna por hilo.
 */
class TroncalesOrganizador
{
    private const TIPOS = ['organizer', 'odf'];

    /** Nombre comparable: sin mayúsculas, acentos, espacios dobles, prefijos ODF/ORGANIZADOR y T-/TRONCAL ni el tipo FOnn(-n). */
    public static function normalizar(?string $nombre): string
    {
        $s = mb_strtoupper(Str::ascii((string) $nombre));
        $s = preg_replace('/\bFO\s?\d+(\s?-\s?\d+)?\b/', ' ', $s);
        $s = trim(preg_replace('/\s+/', ' ', $s));
        $s = preg_replace('/^(?:(?:ODF|ORGANIZADOR|TRONCAL)\b\s*|T\s?-\s*)+/', '', $s);
        $s = trim($s);

        // «Organizador 2» o «ODF» a secas no nombran a nada: no empatan.
        return preg_match('/[A-Z]/', $s) ? $s : '';
    }

    /**
     * @return array{troncales:array<int,array{nombre:string,cable_id:?int,capa_id:?int,total:int,organizadores:array,hilos:array}>,avisos:array<int,string>}
     */
    public static function delSite(int $site): array
    {
        $vacio = ['troncales' => [], 'avisos' => []];
        $orgs = DB::table('mapared_devices')->where('layer_id', $site)->whereIn('type', self::TIPOS)->orderBy('id')->get(['id', 'name'])->keyBy('id');
        if ($orgs->isEmpty()) {
            return $vacio;
        }
        $puertos = DB::table('mapared_devices_ports')->whereIn('device_id', $orgs->keys())->get(['id', 'name', 'device_id'])->keyBy('id');
        $viejas = self::conexionesViejas($puertos->keys()); // fiber_id → puerto_id

        $rutas = DB::table('mapared_layers_routes as r')->join('mapared_layers as l', 'l.id', '=', 'r.route_id')
            ->where('r.layer_id', $site)->get(['l.id', 'l.nombre_gen as nombre']);
        $conectadas = $viejas ? DB::table('mapared_fibers as f')->join('mapared_layers as l', 'l.id', '=', 'f.fiber_id')
            ->whereIn('f.id', array_keys($viejas))->distinct()->get(['l.id', 'l.nombre_gen as nombre']) : collect();
        $entradas = DB::table('mapared_site_entradas')->where('layer_id', $site)->whereNotNull('cable_id')->pluck('cable_id')
            ->merge(DB::table('mapared_site_entrada_cables')->where('layer_id', $site)->pluck('cable_id'))->unique()->values();

        $capas = $rutas->merge($conectadas)->unique('id')->filter(fn ($c) => self::clave($c->nombre) !== '');
        $nombres = $capas->pluck('nombre')->map(fn ($n) => trim($n))->unique()->values();
        $cables = ($entradas->isEmpty() && $nombres->isEmpty()) ? collect() : DB::table('mapared_cables')
            ->where(fn ($q) => $q->whereIn('id', $entradas)->orWhereIn('nombre', $nombres))->get(['id', 'nombre', 'numero_hilos']);

        // Una «troncal» = un nombre: su capa del mapa viejo y/o su cable del modelo nuevo.
        $capasDe = $capas->groupBy(fn ($c) => self::clave($c->nombre));
        $cablesDe = $cables->filter(fn ($c) => self::clave($c->nombre) !== '')->groupBy(fn ($c) => self::clave($c->nombre));
        $claves = $capasDe->keys()->merge($cablesDe->keys())->unique()->values();

        $orgsPorNombre = $orgs->groupBy(fn ($o) => self::normalizar($o->name));
        $entran = $rutas->pluck('nombre')->map(fn ($n) => self::clave($n))
            ->merge($cables->whereIn('id', $entradas)->pluck('nombre')->map(fn ($n) => self::clave($n)))->filter()->unique();
        $troncalesPorNombre = $entran->groupBy(fn ($clave) => self::normalizar($clave));

        $avisos = [];
        $porNombre = []; // clave de troncal → organizador (regla del nombre)
        foreach ($troncalesPorNombre as $n => $tr) {
            $os = $orgsPorNombre[$n] ?? null;
            if ($n === '' || ! $os) {
                continue;
            }
            if ($os->count() > 1 || $tr->count() > 1) {
                $avisos[] = "No se marcó por nombre «{$n}»: ".($os->count() > 1 ? "hay {$os->count()} organizadores" : "hay {$tr->count()} troncales").' con ese nombre en el site.';

                continue;
            }
            $porNombre[$tr->first()] = $os->first();
        }

        $capaIds = $capas->pluck('id');
        $fibras = $capaIds->isEmpty() ? collect() : DB::table('mapared_fibers')->whereIn('fiber_id', $capaIds)
            ->get(['id', 'fiber_id', 'parent_buffer', 'buffer', 'number'])->groupBy('fiber_id');
        $hilos = $cables->isEmpty() ? collect() : DB::table('mapared_hilos')->whereIn('cable_id', $cables->pluck('id'))
            ->get(['id', 'cable_id', 'buffer', 'numero'])->groupBy('cable_id');

        $troncales = [];
        foreach ($claves as $clave) {
            $cs = $capasDe[$clave] ?? collect();
            $cbs = $cablesDe[$clave] ?? collect();
            if ($cbs->count() > 1) {
                $cbs = $cbs->whereIn('id', $entradas)->values();
            }
            $nombre = trim((string) ($cs->first()->nombre ?? ($cablesDe[$clave] ?? collect())->first()?->nombre));
            // Dos capas con el mismo nombre y conexiones: no se sabe cuál es el cable.
            $conPuerto = $cs->filter(fn ($c) => ($fibras[$c->id] ?? collect())->contains(fn ($f) => isset($viejas[$f->id])));
            $dudosa = $conPuerto->count() > 1 || (($cablesDe[$clave] ?? collect())->count() > 1 && $cbs->count() !== 1);
            if ($dudosa) {
                if ($conPuerto->isNotEmpty() || isset($porNombre[$clave])) {
                    $avisos[] = "No se marcó la troncal «{$nombre}»: hay más de una con ese nombre.";
                }

                continue;
            }
            $capa = $conPuerto->first() ?? $cs->first();
            $cable = $cbs->first();
            $hs = $cable ? ($hilos[$cable->id] ?? collect()) : collect();
            $idDe = $hs->mapWithKeys(fn ($h) => [$h->buffer.':'.$h->numero => (int) $h->id]);
            $delCapa = $capa ? self::conBufferCorrido($fibras[$capa->id] ?? collect()) : collect();

            $marcados = [];
            foreach ($delCapa as $f) {
                $puerto = isset($viejas[$f->id]) ? $puertos[$viejas[$f->id]] : null;
                if ($puerto) {
                    $marcados[$f->corrido.':'.$f->number] = self::fila((int) $f->corrido, (int) $f->number, $orgs[$puerto->device_id], $puerto);
                }
            }
            if ($org = $porNombre[$clave] ?? null) {
                $todos = $hs->isNotEmpty() ? $hs->map(fn ($h) => [(int) $h->buffer, (int) $h->numero]) : $delCapa->map(fn ($f) => [(int) $f->corrido, (int) $f->number]);
                foreach ($todos as [$b, $n]) {
                    $marcados[$b.':'.$n] ??= self::fila($b, $n, $org, null);
                }
            }
            if (! $marcados) {
                continue;
            }
            foreach ($marcados as $k => &$m) {
                $m['hilo_id'] = $idDe[$k] ?? null;
            }
            unset($m);
            ksort($marcados, SORT_NATURAL);
            $lista = array_values($marcados);
            $troncales[] = [
                'nombre' => $nombre, 'cable_id' => $cable ? (int) $cable->id : null, 'capa_id' => $capa ? (int) $capa->id : null,
                'total' => $hs->count() ?: $delCapa->count(),
                // El organizador con más hilos va primero.
                'organizadores' => collect($lista)->countBy('equipo_id')->sortDesc()->keys()
                    ->map(fn ($id) => ['id' => (int) $id, 'nombre' => $orgs[$id]->name])->values()->all(),
                'hilos' => $lista,
            ];
        }

        return ['troncales' => $troncales, 'avisos' => $avisos];
    }

    /** Hilos (`mapared_hilos.id`) de un cable ya conectados a un organizador de ese site. @return array<int,array> por hilo_id */
    public static function hilosDeCable(int $site, int $cable): array
    {
        foreach (self::delSite($site)['troncales'] as $t) {
            if ($t['cable_id'] === $cable) {
                return collect($t['hilos'])->whereNotNull('hilo_id')->keyBy('hilo_id')->all();
            }
        }

        return [];
    }

    /**
     * #2067 — conexiones del mapa viejo de los cables dados (id => nombre) hacia esos puertos.
     * Misma correspondencia que `delSite`: ruta = cable con el mismo nombre; hilo = buffer corrido y número.
     *
     * @return array<int,array{cable_id:int,puerto_id:int,buffer:int,numero:int,hilo_id:?int}>
     */
    public static function conexionesAEquipos(Collection $puertoIds, Collection $cables): array
    {
        $viejas = self::conexionesViejas($puertoIds);
        if (! $viejas) {
            return [];
        }
        $porNombre = $cables->mapWithKeys(fn ($nombre, $id) => [self::clave($nombre) => $id]);
        $capas = DB::table('mapared_fibers as f')->join('mapared_layers as l', 'l.id', '=', 'f.fiber_id')
            ->whereIn('f.id', array_keys($viejas))->distinct()->pluck('l.nombre_gen', 'l.id')
            ->filter(fn ($n) => isset($porNombre[self::clave($n)]));
        if ($capas->isEmpty()) {
            return [];
        }
        $hilos = DB::table('mapared_hilos')->whereIn('cable_id', $capas->map(fn ($n) => $porNombre[self::clave($n)])->values())
            ->get(['id', 'cable_id', 'buffer', 'numero'])->keyBy(fn ($h) => $h->cable_id.':'.$h->buffer.':'.$h->numero);
        $fibras = DB::table('mapared_fibers')->whereIn('fiber_id', $capas->keys())
            ->get(['id', 'fiber_id', 'parent_buffer', 'buffer', 'number'])->groupBy('fiber_id');

        $salida = [];
        foreach ($fibras as $capa => $delCapa) {
            $cable = (int) $porNombre[self::clave($capas[$capa])];
            foreach (self::conBufferCorrido($delCapa) as $f) {
                if (isset($viejas[$f->id])) {
                    $h = $hilos[$cable.':'.$f->corrido.':'.$f->number] ?? null;
                    $salida[] = ['cable_id' => $cable, 'puerto_id' => $viejas[$f->id], 'buffer' => (int) $f->corrido, 'numero' => (int) $f->number, 'hilo_id' => $h ? (int) $h->id : null];
                }
            }
        }

        return $salida;
    }

    /** Puertos (de entre los dados) que en el mapa viejo ya tienen un hilo conectado. @return array<int,int> puerto_id => fiber_id */
    public static function puertosConHilo(iterable $puertoIds): array
    {
        return array_flip(self::conexionesViejas(collect($puertoIds)));
    }

    /** @return array<int,int> fiber_id => port_id (la primera conexión de cada hilo) */
    private static function conexionesViejas(Collection $puertoIds): array
    {
        if ($puertoIds->isEmpty()) {
            return [];
        }
        $p = MapaRedDevicePort::class;
        $f = MapaRedFiber::class;
        $filas = DB::table('mapared_devices_ports_connections')
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('to_type', $p)->whereIn('to_id', $puertoIds)->where('from_type', $f))
                ->orWhere(fn ($a) => $a->where('from_type', $p)->whereIn('from_id', $puertoIds)->where('to_type', $f)))
            ->orderBy('id')->get(['from_type', 'from_id', 'to_id']);
        $salida = [];
        foreach ($filas as $c) {
            [$fibra, $puerto] = $c->from_type === $f ? [$c->from_id, $c->to_id] : [$c->to_id, $c->from_id];
            $salida[(int) $fibra] ??= (int) $puerto;
        }

        return $salida;
    }

    /** Fibras de UNA capa con `corrido` = número de buffer corrido del cable (como en `mapared_hilos`). */
    public static function conBufferCorrido(Collection $fibras): Collection
    {
        $orden = $fibras->map(fn ($f) => [(int) $f->parent_buffer, (int) $f->buffer])->unique()->sort()->values()
            ->mapWithKeys(fn ($par, $i) => [$par[0].':'.$par[1] => $i + 1]);

        return $fibras->each(fn ($f) => $f->corrido = $orden[(int) $f->parent_buffer.':'.(int) $f->buffer]);
    }

    private static function fila(int $buffer, int $numero, object $org, ?object $puerto): array
    {
        return ['buffer' => $buffer, 'numero' => $numero, 'equipo_id' => (int) $org->id,
            'puerto_id' => $puerto ? (int) $puerto->id : null, 'puerto' => $puerto->name ?? null];
    }

    private static function clave(?string $nombre): string
    {
        return mb_strtolower(trim((string) $nombre));
    }
}
