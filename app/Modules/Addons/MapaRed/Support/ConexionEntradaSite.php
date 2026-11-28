<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedAsignacionHilo;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Support\Facades\DB;

/**
 * #1953 (2/3 de la cascada de entradas) — conexión por la cara trasera al soltar la punta del cable.
 * Reutiliza `mapared_asignaciones_hilo` (un hilo ↔ un puerto, índices únicos). A diferencia de
 * AsignacionesHilo::asignar (que salta puertos ocupados), aquí los puertos deben ser CONSECUTIVOS desde
 * el puerto donde se suelta, y si falta uno (ocupado o no alcanza) no se conecta nada.
 * Historial en `mapared_historial` (entidad = site, campo `conexion_entrada`); «Deshacer» revierte la última
 * conexión de la persona en el site y también queda registrado (`conexion_entrada_deshecha`).
 */
class ConexionEntradaSite
{
    public const CAMPO = 'conexion_entrada';
    public const CAMPO_DESHECHA = 'conexion_entrada_deshecha';

    /**
     * Qué pasaría al soltar la punta en $puertoInicial: lista de puertos con su estado para pintarlos
     * (verde = cabe, rojo = ocupado o falta). No escribe nada.
     *
     * #2036: `omitidos` = hilos ya conectados que se saltan; `caben`/`faltan` cuando no entran todos; `buffers` = qué
     * puertos toca cada buffer. Con el cable completo, `completos` dice cuántos buffers caben sin partir ninguno y
     * `$soloCompletos` arma el plan solo con esos.
     *
     * @return array{cabe:bool,mensaje:?string,hilos:int,puertos:array<int,array<string,mixed>>}
     */
    public static function previsualizar(int $cable, int $equipo, ?int $tubo, ?int $hilo, ?int $puertoInicial, bool $soloCompletos = false): array
    {
        $hilos = AsignacionesHilo::hilos($cable, $tubo, $hilo);
        $ocupadosHilo = MapaRedAsignacionHilo::whereIn('hilo_id', $hilos->pluck('id'))->pluck('hilo_id')->flip();
        // #2037: los hilos ya conectados a un organizador del site del equipo (mapa viejo o mismo nombre) no se ofrecen.
        $enOrganizador = TroncalesOrganizador::hilosDeCable((int) DB::table('mapared_devices')->where('id', $equipo)->value('layer_id'), $cable);
        $libres = $hilos->reject(fn ($h) => isset($ocupadosHilo[$h->id]) || isset($enOrganizador[$h->id]))->values();
        $n = $libres->count();
        $omitidos = $hilos->count() - $n;
        $nada = fn (string $mensaje) => ['cabe' => false, 'mensaje' => $mensaje, 'hilos' => $n, 'omitidos' => $omitidos, 'puertos' => [], 'pares' => [], 'buffers' => []];
        if ($hilos->isEmpty()) {
            return $nada('Esos hilos no existen en ese cable.');
        }
        if ($n === 0) {
            $donde = self::donde($hilos->pluck('id')->all(), $enOrganizador);

            return $nada(self::mensajeYaConectado($omitidos, $tubo, $hilo, array_column($donde, 'equipo'))) + ['ya_conectado' => true, 'donde' => $donde];
        }

        // #2067: solo la cara trasera de un organizador (regla única en CaraPuerto).
        if (! CaraPuerto::esOrganizador(DB::table('mapared_devices')->where('id', $equipo)->value('type'))) {
            return $nada(CaraPuerto::AVISO_EQUIPO);
        }
        $traseros = CaraPuerto::traseros($equipo);
        $conHiloViejo = TroncalesOrganizador::puertosConHilo($traseros->pluck('id'));
        if ($puertoInicial === null) {
            // #1975: soltada sobre el cuerpo del equipo → empieza en el primer puerto trasero libre.
            $ocupados = MapaRedAsignacionHilo::whereIn('device_port_id', $traseros->pluck('id'))->pluck('device_port_id')->flip();
            $puertoInicial = $traseros->first(fn ($p) => ! isset($ocupados[$p->id]) && ! isset($conHiloViejo[$p->id]))->id ?? 0;
        }
        $idx = $traseros->search(fn ($p) => $p->id === $puertoInicial);
        if ($idx === false) {
            return $nada($puertoInicial === 0 ? 'Este equipo no tiene puertos traseros libres.' : CaraPuerto::AVISO_FRENTE);
        }
        $cableCompleto = $tubo === null && $hilo === null;
        if ($cableCompleto && self::bufferPorFila($equipo, $libres)) {
            return self::planPorFila($libres, $traseros, $idx, $conHiloViejo, $soloCompletos) + ['hilos' => $n, 'omitidos' => $omitidos];
        }
        if ($cableCompleto) {
            // #2036: buffers que entran enteros, en orden, en el tramo libre seguido desde el puerto inicial.
            $tramo = $traseros->slice($idx)->values();
            $usadosTramo = MapaRedAsignacionHilo::whereIn('device_port_id', $tramo->pluck('id'))->pluck('device_port_id')->flip();
            $seguidos = $tramo->takeUntil(fn ($p) => isset($usadosTramo[$p->id]) || isset($conHiloViejo[$p->id]))->count();
            $grupos = $libres->groupBy('buffer');
            $enteros = $suma = 0;
            foreach ($grupos as $g) {
                if ($suma + $g->count() > $seguidos) {
                    break;
                }
                $suma += $g->count();
                $enteros++;
            }
            $completos = ['buffers' => $enteros, 'total_buffers' => $grupos->count(), 'hilos' => $suma];
            if ($soloCompletos) {
                if ($enteros === 0) {
                    return $nada('No cabe ningún buffer completo desde ese punto.') + ['completos' => $completos];
                }
                $libres = $libres->take($suma)->values();
                $n = $suma;
            }
        }
        $ventana = $traseros->slice($idx, $n)->values();
        $usados = MapaRedAsignacionHilo::whereIn('device_port_id', $ventana->pluck('id'))->pluck('device_port_id')->flip();

        $puertos = [];
        $pares = [];
        foreach ($ventana as $i => $p) {
            $ocupado = isset($usados[$p->id]) || isset($conHiloViejo[$p->id]);
            $puertos[] = ['id' => $p->id, 'nombre' => $p->name, 'estado' => $ocupado ? 'ocupado' : 'libre'];
            if (! $ocupado) {
                $pares[] = self::par($libres[$i], $p);
            }
        }
        $faltan = $n - $ventana->count();
        $hayOcupados = count($pares) < $ventana->count();
        $mensaje = null;
        if ($faltan > 0) {
            $mensaje = "No cabe: faltan {$faltan} puerto(s) traseros después de ese punto.";
        } elseif ($hayOcupados) {
            $mensaje = 'No cabe: hay puertos ocupados en ese tramo.';
        }
        for ($k = 0; $k < $faltan; $k++) {
            $puertos[] = ['id' => null, 'nombre' => null, 'estado' => 'falta'];
        }

        $r = ['cabe' => $mensaje === null, 'mensaje' => $mensaje, 'hilos' => $n, 'omitidos' => $omitidos, 'puertos' => $puertos,
            'pares' => $mensaje === null ? $pares : [], 'buffers' => $mensaje === null ? self::porBuffer($pares) : []];
        if ($cableCompleto) {
            $caben = min($n, $seguidos);
            $r += ['caben' => $caben, 'faltan' => $n - $caben, 'completos' => $completos];
        }

        return $r;
    }

    /**
     * #2158 — a qué equipos y puertos están conectados esos hilos (lienzo y, si no tienen asignación, mapa viejo).
     * Una consulta para las asignaciones y otra para los nombres de equipo; ninguna por hilo.
     *
     * @return array<int,array{equipo_id:int,equipo:string,puerto_ids:array<int,int>}>
     */
    private static function donde(array $hiloIds, array $enOrganizador): array
    {
        $filas = DB::table('mapared_asignaciones_hilo as a')->join('mapared_devices_ports as p', 'p.id', '=', 'a.device_port_id')
            ->whereIn('a.hilo_id', $hiloIds)->get(['a.hilo_id', 'p.id as puerto_id', 'p.device_id as equipo_id']);
        $conAsignacion = $filas->pluck('hilo_id')->flip();
        foreach (array_intersect_key($enOrganizador, array_flip($hiloIds)) as $hilo => $m) {
            if (! isset($conAsignacion[$hilo])) {
                $filas->push((object) ['hilo_id' => $hilo, 'puerto_id' => $m['puerto_id'], 'equipo_id' => $m['equipo_id']]);
            }
        }
        $nombres = DB::table('mapared_devices')->whereIn('id', $filas->pluck('equipo_id')->unique())->pluck('name', 'id');

        return $filas->groupBy('equipo_id')->map(fn ($g, $equipo) => [
            'equipo_id' => (int) $equipo, 'equipo' => (string) ($nombres[$equipo] ?? "Equipo {$equipo}"),
            'puerto_ids' => $g->pluck('puerto_id')->filter()->map(fn ($id) => (int) $id)->sort()->values()->all(),
        ])->values()->all();
    }

    private static function mensajeYaConectado(int $hilos, ?int $tubo, ?int $hilo, array $equipos): string
    {
        $a = $equipos ? ' a '.implode(' y ', $equipos) : '';
        if ($hilo !== null) {
            return "Este hilo ya está conectado{$a}.";
        }
        $que = $tubo === null ? 'cable' : 'buffer';

        return "Este {$que} ya está conectado completo ({$hilos} de {$hilos} hilos){$a}.";
    }

    private static function par(object $hilo, object $puerto): array
    {
        return ['hilo_id' => $hilo->id, 'tubo' => $hilo->buffer, 'hilo' => $hilo->numero, 'puerto_id' => $puerto->id, 'puerto' => $puerto->name];
    }

    /** Resumen por buffer del plan: cuántos hilos y de qué puerto a qué puerto. */
    private static function porBuffer(array $pares): array
    {
        return collect($pares)->groupBy('tubo')->map(fn ($g, $tubo) => [
            'buffer' => (int) $tubo, 'hilos' => $g->count(), 'hilo_desde' => $g->first()['hilo'], 'hilo_hasta' => $g->last()['hilo'],
            'puerto_desde' => $g->first()['puerto'], 'puerto_hasta' => $g->last()['puerto'],
        ])->values()->all();
    }

    private const COLUMNAS_FILA = 12;

    /** Organizador en modo «un buffer por fila» (cuadrícula de 12 columnas con `buffer12`) y buffers de hasta 12 hilos. */
    private static function bufferPorFila(int $equipo, $libres): bool
    {
        $d = DB::table('mapared_devices')->where('id', $equipo)->first(['type', 'data']);
        $data = json_decode((string) ($d->data ?? ''), true) ?: [];

        return ($d->type ?? null) === 'organizer' && ! empty($data['cuadricula']) && ! empty($data['buffer12'])
            && (int) ($data['columns'] ?? 0) === self::COLUMNAS_FILA && $libres->max('numero') <= self::COLUMNAS_FILA;
    }

    /**
     * Cada buffer cae entero en su propia fila (hilo N en la columna N), en la siguiente fila donde caben sus hilos
     * libres a partir de la fila del puerto inicial. Un buffer que no encuentra fila corta la secuencia.
     */
    private static function planPorFila($libres, $traseros, int $idx, array $conHiloViejo, bool $soloCompletos): array
    {
        $usados = MapaRedAsignacionHilo::whereIn('device_port_id', $traseros->pluck('id'))->pluck('device_port_id')->flip();
        $filas = $traseros->chunk(self::COLUMNAS_FILA)->map->values()->values();
        $grupos = $libres->groupBy('buffer');
        $fila = intdiv($idx, self::COLUMNAS_FILA);
        $pares = [];
        $enteros = 0;
        foreach ($grupos as $g) {
            $puesto = null;
            for (; $puesto === null && $fila < $filas->count(); $fila++) {
                $intento = [];
                foreach ($g as $h) {
                    $p = $filas[$fila][$h->numero - 1] ?? null;
                    if (! $p || isset($usados[$p->id]) || isset($conHiloViejo[$p->id])) {
                        continue 2;
                    }
                    $intento[] = self::par($h, $p);
                }
                $puesto = $intento;
            }
            if ($puesto === null) {
                break;
            }
            array_push($pares, ...$puesto);
            $enteros++;
        }
        $faltan = $libres->count() - count($pares);
        $completos = ['buffers' => $enteros, 'total_buffers' => $grupos->count(), 'hilos' => count($pares)];
        $mensaje = null;
        if ($enteros === 0) {
            $mensaje = $soloCompletos ? 'No cabe ningún buffer completo desde ese punto.' : "No cabe: no hay fila libre para ningún buffer (faltan {$faltan} puerto(s)).";
        } elseif ($faltan > 0 && ! $soloCompletos) {
            $mensaje = 'No cabe: solo hay fila libre para '.$enteros.' de '.$grupos->count()." buffers (faltan {$faltan} puerto(s)).";
        }
        $puertos = array_map(fn ($p) => ['id' => $p['puerto_id'], 'nombre' => $p['puerto'], 'estado' => 'libre'], $pares);
        for ($k = 0; $mensaje !== null && $k < $faltan; $k++) {
            $puertos[] = ['id' => null, 'nombre' => null, 'estado' => 'falta'];
        }

        return ['cabe' => $mensaje === null, 'mensaje' => $mensaje, 'puertos' => $puertos, 'pares' => $mensaje === null ? $pares : [],
            'buffers' => $mensaje === null ? self::porBuffer($pares) : [], 'caben' => count($pares), 'faltan' => $faltan,
            'completos' => $completos, 'por_fila' => true];
    }

    /**
     * Conecta en una sola transacción. Lanza ConexionEntradaException (422) si no cabe, sin tocar nada.
     *
     * @return array{conectados:int,pares:array,puertos:array}
     */
    public static function conectar(int $site, int $cable, int $equipo, ?int $tubo, ?int $hilo, ?int $puertoInicial, ?int $entradaId, ?int $usuario, bool $soloCompletos = false, bool $filaCompleta = false): array
    {
        return DB::transaction(function () use ($site, $cable, $equipo, $tubo, $hilo, $puertoInicial, $entradaId, $usuario, $soloCompletos, $filaCompleta) {
            // Candado sobre el equipo: dos soltadas simultáneas sobre el mismo ODF se serializan.
            DB::table('mapared_devices')->where('id', $equipo)->lockForUpdate()->first();
            $plan = self::previsualizar($cable, $equipo, $tubo, $hilo, $puertoInicial, $soloCompletos);
            if (! $plan['cabe']) {
                throw new ConexionEntradaException($plan['mensaje'] ?? 'No cabe.');
            }
            if ($filaCompleta && ($motivo = self::motivoFilaIncompleta($equipo, $tubo, $hilo, $puertoInicial, $plan))) {
                throw new ConexionEntradaException($motivo);
            }
            $ahora = now();
            $filas = $hist = [];
            foreach ($plan['pares'] as $p) {
                $filas[] = [
                    'layer_id' => $site, 'entrada_id' => $entradaId, 'cable_id' => $cable, 'hilo_id' => $p['hilo_id'],
                    'device_port_id' => $p['puerto_id'], 'estado' => 'planeado', 'marcada_por' => $usuario, 'marcada_en' => $ahora,
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ];
                $hist[] = ['layer_id' => $site, 'hilo_id' => $p['hilo_id'], 'device_port_id' => $p['puerto_id'], 'accion' => 'asignar',
                    'estado_antes' => null, 'estado_despues' => 'planeado', 'usuario_id' => $usuario, 'nota' => 'Conexión trasera', 'creado_en' => $ahora];
            }
            foreach (array_chunk($filas, 500) as $c) {
                DB::table('mapared_asignaciones_hilo')->insert($c);
            }
            foreach (array_chunk($hist, 500) as $c) {
                DB::table('mapared_asignaciones_hilo_historial')->insert($c);
            }
            $resumen = ['equipo_id' => $equipo, 'cable_id' => $cable, 'hilo_ids' => array_column($plan['pares'], 'hilo_id'), 'puerto_ids' => array_column($plan['pares'], 'puerto_id')];
            MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $site, self::CAMPO, null, $resumen);

            return ['conectados' => count($filas), 'pares' => $plan['pares'], 'puertos' => $plan['puertos']];
        });
    }

    /**
     * #2175 — «buffer completo en una fila»: se exige un buffer sin hilos colocados que quepa en doce, y el puerto
     * inicial al principio de una fila de doce puertos traseros TODOS libres. null = se puede.
     */
    private static function motivoFilaIncompleta(int $equipo, ?int $tubo, ?int $hilo, ?int $puertoInicial, array $plan): ?string
    {
        if ($tubo === null || $hilo !== null) {
            return 'Para colocar una fila elige un buffer completo.';
        }
        if ($plan['omitidos'] > 0) {
            return "El buffer {$tubo} ya tiene hilos colocados. No se colocó nada.";
        }
        if ($plan['hilos'] > self::COLUMNAS_FILA) {
            return "El buffer {$tubo} no cabe en una fila de doce puertos.";
        }
        $traseros = CaraPuerto::traseros($equipo);
        $idx = $traseros->search(fn ($p) => $p->id === $puertoInicial);
        if ($idx === false || $idx % self::COLUMNAS_FILA !== 0) {
            return 'Ese puerto no es el primero de una fila.';
        }
        $ids = $traseros->slice($idx, self::COLUMNAS_FILA)->pluck('id');
        $ocupados = MapaRedAsignacionHilo::whereIn('device_port_id', $ids)->pluck('device_port_id')->flip()->all()
            + TroncalesOrganizador::puertosConHilo($ids);

        return $ids->count() < self::COLUMNAS_FILA || $ocupados
            ? 'La fila no tiene doce puertos libres. No se colocó nada.'
            : null;
    }

    /** Revierte la última conexión (no deshecha) de esa persona en el site. null = no hay nada que deshacer. */
    public static function deshacer(int $site, ?int $usuario): ?int
    {
        return DB::transaction(function () use ($site, $usuario) {
            $q = fn (string $campo) => MapaRedHistorial::where('entidad_tipo', MapaRedLayer::class)->where('entidad_id', $site)
                ->where('campo', $campo)->where('usuario_id', $usuario);
            $deshechas = $q(self::CAMPO_DESHECHA)->pluck('valor_nuevo')->map(fn ($v) => (int) $v)->all();
            $ultima = $q(self::CAMPO)->whereNotIn('id', $deshechas)->orderByDesc('id')->lockForUpdate()->first();
            if (! $ultima) {
                return null;
            }
            $d = json_decode((string) $ultima->valor_nuevo, true) ?: [];
            $ids = $d['hilo_ids'] ?? [];
            $as = MapaRedAsignacionHilo::where('layer_id', $site)->whereIn('hilo_id', $ids)->get();
            $ahora = now();
            $hist = $as->map(fn ($a) => ['layer_id' => $site, 'hilo_id' => $a->hilo_id, 'device_port_id' => $a->device_port_id, 'accion' => 'desasignar',
                'estado_antes' => $a->estado, 'estado_despues' => null, 'usuario_id' => $usuario, 'nota' => 'Deshacer conexión trasera', 'creado_en' => $ahora])->all();
            foreach (array_chunk($as->pluck('id')->all(), 500) as $c) {
                MapaRedAsignacionHilo::whereIn('id', $c)->delete();
            }
            foreach (array_chunk($hist, 500) as $c) {
                DB::table('mapared_asignaciones_hilo_historial')->insert($c);
            }
            MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $site, self::CAMPO_DESHECHA, $ultima->id, $ultima->id);

            return $as->count();
        });
    }
}
