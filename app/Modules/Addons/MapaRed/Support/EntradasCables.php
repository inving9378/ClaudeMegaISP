<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedAsignacionHilo;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntradaCable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #1976 — entradas del site con VARIOS cables (tabla puente). Contrato: docs/mapared/contrato-entradas-cables.md.
 * `cable_id` de la entrada se conserva como espejo del primer cable.
 */
class EntradasCables
{
    /** @return array{entradas:array,sin_entrada:array} */
    public static function listar(int $site): array
    {
        $entradas = MapaRedSiteEntrada::where('layer_id', $site)->orderBy('id')->get();
        $puente = MapaRedSiteEntradaCable::where('layer_id', $site)->orderBy('orden')->orderBy('id')->get();
        $asig = DB::table('mapared_asignaciones_hilo')->where('layer_id', $site)->get(['cable_id', 'hilo_id'])->groupBy('cable_id');
        // #2037: troncales ya conectadas a un organizador (mapa viejo o mismo nombre).
        $org = TroncalesOrganizador::delSite($site);
        $orgDe = collect($org['troncales'])->whereNotNull('cable_id')->keyBy('cable_id');
        $cablesIds = $puente->pluck('cable_id')->merge($asig->keys())->unique()->values();
        $cables = $cablesIds->isEmpty() ? collect() : DB::table('mapared_cables')->whereIn('id', $cablesIds)->get(['id', 'nombre', 'numero_hilos'])->keyBy('id');
        $hilos = $cablesIds->isEmpty() ? collect() : DB::table('mapared_hilos')->whereIn('cable_id', $cablesIds)->selectRaw('cable_id, count(*) c')->groupBy('cable_id')->pluck('c', 'cable_id');
        $rutas = MapaRedRutaRejilla::where('layer_id', $site)->get(['connection_id', 'entrada_id', 'largo_px']);

        $fila = function ($id, $orden = null) use ($cables, $hilos, $asig, $orgDe) {
            $total = (int) ($hilos[$id] ?? $cables[$id]->numero_hilos ?? 0);
            $asignados = ($asig[$id] ?? collect())->pluck('hilo_id')->flip();
            $extra = [];
            $conectados = $asignados->count();
            if ($t = $orgDe[$id] ?? null) {
                // Un hilo con asignación nueva y conexión de organizador cuenta una sola vez (y con puerto).
                $solo = collect($t['hilos'])->reject(fn ($h) => $h['hilo_id'] && isset($asignados[$h['hilo_id']]));
                $conPuerto = $conectados + $solo->whereNotNull('puerto_id')->count();
                $conectados += $solo->count();
                $extra = ['organizador' => implode(', ', array_column($t['organizadores'], 'nombre')), 'con_puerto' => $conPuerto,
                    'sin_puerto' => $conectados - $conPuerto, 'libres' => max(0, $total - $conectados)];
            }

            return array_filter(['cable_id' => (int) $id, 'nombre' => $cables[$id]->nombre ?? null, 'orden' => $orden,
                'hilos' => $total, 'conectados' => $conectados], fn ($v) => $v !== null) + $extra;
        };
        $troncal = fn ($r) => ['connection_id' => (int) $r->connection_id, 'largo_px' => (int) $r->largo_px];

        $salida = $entradas->map(function ($e) use ($puente, $fila, $rutas, $troncal) {
            $cs = $puente->where('entrada_id', $e->id)->map(fn ($p) => $fila($p->cable_id, $p->orden))->values()->all();

            return ['id' => $e->id, 'nombre' => $e->nombre, 'lado' => $e->lado, 'posicion' => $e->posicion, 'tipo' => $e->tipo,
                'cables' => $cs, 'troncales' => $rutas->where('entrada_id', $e->id)->map($troncal)->values()->all(),
                'hilos' => array_sum(array_column($cs, 'hilos')), 'conectados' => array_sum(array_column($cs, 'conectados'))];
        })->all();

        $enPuente = $puente->pluck('cable_id')->all();
        $huerfanos = $asig->keys()->reject(fn ($c) => in_array($c, $enPuente))->map(fn ($c) => $fila($c))->values()->all();
        $entradaIds = $entradas->pluck('id')->all();

        return ['entradas' => $salida, 'avisos' => $org['avisos'], 'sin_entrada' => [
            'cables' => $huerfanos,
            'troncales' => $rutas->filter(fn ($r) => ! $r->entrada_id || ! in_array($r->entrada_id, $entradaIds))->map($troncal)->values()->all(),
        ]];
    }

    public static function entrada(int $site, int $entradaId): array
    {
        foreach (self::listar($site)['entradas'] as $e) {
            if ($e['id'] === $entradaId) {
                return $e;
            }
        }
        abort(404);
    }

    public static function agregar(int $site, int $entradaId, int $cableId): array
    {
        $entrada = MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entradaId);
        if (! DB::table('mapared_cables')->where('id', $cableId)->exists()) {
            throw ValidationException::withMessages(['cable_id' => 'El cable no existe.']);
        }
        DB::transaction(function () use ($site, $entrada, $cableId) {
            $ya = MapaRedSiteEntradaCable::where('layer_id', $site)->where('cable_id', $cableId)->lockForUpdate()->first();
            if ($ya) {
                $otra = MapaRedSiteEntrada::find($ya->entrada_id);
                throw ValidationException::withMessages(['cable_id' => $ya->entrada_id === $entrada->id
                    ? 'El cable ya está en esta entrada.'
                    : 'El cable ya está en la entrada «'.($otra->nombre ?? $ya->entrada_id).'» de este site.']);
            }
            $orden = (int) MapaRedSiteEntradaCable::where('entrada_id', $entrada->id)->max('orden') + 1;
            MapaRedSiteEntradaCable::create(['layer_id' => $site, 'entrada_id' => $entrada->id, 'cable_id' => $cableId, 'orden' => $orden]);
            if (! $entrada->cable_id) {
                $entrada->update(['cable_id' => $cableId]);
            }
            MapaRedHistorial::registrarEdicion('site_entrada', $entrada->id, 'cables', null, '+cable '.$cableId);
        });

        return self::entrada($site, $entradaId);
    }

    /** #2060 — agrega una troncal dibujada: asegura su cable (aditivo) y lo mete a la entrada; todo o nada. */
    public static function agregarRuta(int $site, int $entradaId, int $rutaId): array
    {
        return DB::transaction(function () use ($site, $entradaId, $rutaId) {
            MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entradaId);

            return self::agregar($site, $entradaId, CableDeRuta::asegurar($rutaId));
        });
    }

    /** Qué se desconectaría al quitar el cable, en datos y en palabras sencillas. Solo lectura. */
    public static function vistaPrevia(int $site, int $entradaId, int $cableId): array
    {
        $entrada = MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entradaId);
        MapaRedSiteEntradaCable::where('layer_id', $site)->where('entrada_id', $entradaId)->where('cable_id', $cableId)->firstOrFail();
        $cable = DB::table('mapared_cables')->where('id', $cableId)->first(['id', 'nombre']);
        $filas = DB::table('mapared_asignaciones_hilo as a')
            ->join('mapared_hilos as h', 'h.id', '=', 'a.hilo_id')
            ->leftJoin('mapared_devices_ports as p', 'p.id', '=', 'a.device_port_id')
            ->leftJoin('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('a.layer_id', $site)->where('a.cable_id', $cableId)
            ->orderBy('h.buffer')->orderBy('h.numero')
            ->get(['h.id as hilo_id', 'h.buffer', 'h.numero', 'p.id as puerto_id', 'p.name as puerto', 'd.id as equipo_id', 'd.name as equipo']);
        $buffers = $filas->groupBy('buffer')->map(fn ($g, $b) => ['buffer' => (int) $b, 'hilos' => $g->count()])->values()->all();
        $equipos = $filas->pluck('equipo')->filter()->unique()->values()->all();
        $nombre = $cable->nombre ?? "#$cableId";
        $resumen = $filas->isEmpty()
            ? "Quitar $nombre de «{$entrada->nombre}» no desconecta ningún hilo."
            : "Quitar $nombre de «{$entrada->nombre}» desconecta {$filas->count()} hilos (".count($buffers).' buffers) de '.count($equipos).' equipo(s)'.($equipos ? ' ('.implode(', ', $equipos).')' : '').'.';

        return [
            'cable' => ['cable_id' => $cableId, 'nombre' => $cable->nombre ?? null],
            'entrada' => ['id' => $entrada->id, 'nombre' => $entrada->nombre],
            'troncales' => MapaRedRutaRejilla::where('layer_id', $site)->where('entrada_id', $entradaId)->get(['connection_id', 'largo_px'])
                ->map(fn ($r) => ['connection_id' => (int) $r->connection_id, 'largo_px' => (int) $r->largo_px])->all(),
            'total_hilos' => $filas->count(), 'buffers' => $buffers,
            'hilos' => $filas->map(fn ($f) => (array) $f)->all(), 'resumen' => $resumen,
        ];
    }

    /** Quita el cable de la entrada y desconecta sus hilos, todo en una transacción. @return array{desconectados:int,token:?string} */
    public static function quitar(int $site, int $entradaId, int $cableId, ?int $usuario): array
    {
        $token = null;
        $n = DB::transaction(function () use ($site, $entradaId, $cableId, $usuario, &$token) {
            $entrada = MapaRedSiteEntrada::where('layer_id', $site)->lockForUpdate()->findOrFail($entradaId);
            $fila = MapaRedSiteEntradaCable::where('layer_id', $site)->where('entrada_id', $entradaId)->where('cable_id', $cableId)->firstOrFail();
            $hilos = MapaRedAsignacionHilo::where('layer_id', $site)->where('cable_id', $cableId)->pluck('hilo_id')->all();
            $n = $hilos ? AsignacionesHilo::desasignar($site, $hilos, $usuario, $token) : 0;
            $fila->delete();
            if ((int) $entrada->cable_id === $cableId) {
                $sig = MapaRedSiteEntradaCable::where('entrada_id', $entradaId)->orderBy('orden')->orderBy('id')->value('cable_id');
                $entrada->update(['cable_id' => $sig]);
            }
            MapaRedHistorial::registrarEdicion('site_entrada', $entradaId, 'cables', '+cable '.$cableId, "-cable $cableId ($n hilos desconectados)");

            return $n;
        });

        return ['desconectados' => $n, 'token' => $token];
    }

    /** #1983 — mueve un cable a otra entrada del mismo site. Las conexiones de sus hilos no se tocan. */
    public static function mover(int $site, int $entradaId, int $cableId, int $destinoId): array
    {
        if ($entradaId === $destinoId) {
            throw ValidationException::withMessages(['destino_id' => 'El cable ya está en esa entrada.']);
        }
        DB::transaction(function () use ($site, $entradaId, $cableId, $destinoId) {
            $origen = MapaRedSiteEntrada::where('layer_id', $site)->lockForUpdate()->findOrFail($entradaId);
            $destino = MapaRedSiteEntrada::where('layer_id', $site)->lockForUpdate()->findOrFail($destinoId);
            $fila = MapaRedSiteEntradaCable::where('layer_id', $site)->where('entrada_id', $entradaId)->where('cable_id', $cableId)->lockForUpdate()->firstOrFail();
            $fila->update(['entrada_id' => $destino->id, 'orden' => (int) MapaRedSiteEntradaCable::where('entrada_id', $destino->id)->max('orden') + 1]);
            if ((int) $origen->cable_id === $cableId) {
                $origen->update(['cable_id' => MapaRedSiteEntradaCable::where('entrada_id', $origen->id)->orderBy('orden')->orderBy('id')->value('cable_id')]);
            }
            if (! $destino->cable_id) {
                $destino->update(['cable_id' => $cableId]);
            }
            MapaRedHistorial::registrarEdicion('site_entrada', $destino->id, 'cables', "cable $cableId en {$origen->id}", "cable $cableId en {$destino->id}");
        });

        return ['origen' => self::entrada($site, $entradaId), 'destino' => self::entrada($site, $destinoId)];
    }

    /** #1983 — qué pasa al borrar una entrada con cables: por cable, los hilos que se desconectarían. Solo lectura. */
    public static function vistaPreviaBorrado(int $site, int $entradaId): array
    {
        $entrada = MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entradaId);
        $cables = MapaRedSiteEntradaCable::where('layer_id', $site)->where('entrada_id', $entradaId)->orderBy('orden')->pluck('cable_id');
        $porCable = $cables->map(fn ($c) => self::vistaPrevia($site, $entradaId, (int) $c))->all();
        $total = array_sum(array_column($porCable, 'total_hilos'));
        $resumen = ! $cables->count()
            ? "La entrada «{$entrada->nombre}» no tiene cables: se borra sin desconectar nada."
            : "La entrada «{$entrada->nombre}» tiene {$cables->count()} cable(s). Si los quitas se desconectan $total hilo(s); si los mueves a otra entrada no se desconecta ninguno.";

        return ['entrada' => ['id' => $entrada->id, 'nombre' => $entrada->nombre], 'cables' => $porCable, 'total_hilos' => $total, 'cables_sin_ducto' => $cables->count(), 'troncales_borradas' => 0, 'resumen' => $resumen];
    }

    /**
     * #1983 — borra la entrada. Con cables exige decidir: `mover` (a `destinoId`) o `quitar` (desconecta sus hilos).
     * @return array{desconectados:int,token:?string}
     */
    public static function borrarEntrada(int $site, int $entradaId, ?string $accion, ?int $destinoId, ?int $usuario): array
    {
        $desconectados = 0;
        $token = null;
        $cables = MapaRedSiteEntradaCable::where('layer_id', $site)->where('entrada_id', $entradaId)->pluck('cable_id')->all();
        if ($cables && ! in_array($accion, ['mover', 'quitar'], true)) {
            throw ValidationException::withMessages(['accion' => 'La entrada tiene cables: elige moverlos a otra entrada o quitarlos.']);
        }
        if ($cables && $accion === 'mover') {
            if (! $destinoId || $destinoId === $entradaId || ! MapaRedSiteEntrada::where('layer_id', $site)->where('id', $destinoId)->exists()) {
                throw ValidationException::withMessages(['destino_id' => 'Elige otra entrada del site para mover los cables.']);
            }
            foreach ($cables as $c) {
                self::mover($site, $entradaId, (int) $c, $destinoId);
            }
        }
        if ($cables && $accion === 'quitar') {
            foreach ($cables as $c) {
                $r = self::quitar($site, $entradaId, (int) $c, $usuario);
                $desconectados += $r['desconectados'];
                $token = $r['token'] ?? $token;
            }
        }
        DB::transaction(function () use ($site, $entradaId) {
            MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entradaId)->delete();
            MapaRedHistorial::registrarEdicion('site_entrada', $entradaId, 'entrada', 'existe', 'borrada');
        });

        return ['desconectados' => $desconectados, 'token' => $token];
    }
}
