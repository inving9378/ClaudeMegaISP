<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedAsignacionHilo;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * #1438 (M-S8 F1) — asignación hilo → puerto trasero. Un hilo va a un solo puerto y viceversa
 * (índices únicos + validación previa). Cada cambio deja una fila en el historial.
 */
class AsignacionesHilo
{
    private const HIST = 'mapared_asignaciones_hilo_historial';
    /** #1481 — ventana (segundos) en que el token de Deshacer sigue valiendo. */
    public const DESHACER_SEGUNDOS = 6;

    /** Hilos de un cable, o de un tubo (buffer), o uno solo. @return \Illuminate\Support\Collection<int,object> */
    public static function hilos(int $cable, ?int $tubo = null, ?int $hilo = null)
    {
        $q = DB::table('mapared_hilos')->where('cable_id', $cable)->orderBy('buffer')->orderBy('numero');
        if ($tubo !== null) {
            $q->where('buffer', $tubo);
        }
        if ($hilo !== null) {
            $q->where('id', $hilo);
        }

        return $q->get(['id', 'cable_id', 'buffer', 'numero', 'numero_global', 'color']);
    }

    /**
     * Empareja hilos con puertos libres en orden. Con $aplicar=false solo devuelve la vista previa.
     * @return array{pares:array,sin_puerto:int,aplicado:bool}
     */
    public static function asignar(int $site, int $cable, int $equipo, ?int $tubo, ?int $hilo, ?int $entradaId, ?int $usuario, bool $aplicar, ?int $puertoInicial = null): array
    {
        if ($entradaId) {
            MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entradaId);
        }
        $tipo = (string) DB::table('mapared_devices')->where('id', $equipo)->value('type');
        if (! CaraPuerto::esOrganizador($tipo)) {
            throw ValidationException::withMessages(['equipo_id' => CaraPuerto::AVISO_EQUIPO]);
        }
        $hilos = self::hilos($cable, $tubo, $hilo);
        if ($hilos->isEmpty()) {
            throw ValidationException::withMessages(['cable_id' => 'El cable no tiene hilos con ese filtro.']);
        }
        $ya = MapaRedAsignacionHilo::whereIn('hilo_id', $hilos->pluck('id'))->pluck('hilo_id')->all();
        // #2037: tampoco los ya conectados a un organizador del site (mapa viejo o mismo nombre).
        $ya = array_unique(array_merge($ya, array_intersect($hilos->pluck('id')->all(), array_keys(TroncalesOrganizador::hilosDeCable($site, $cable)))));
        $hilos = $hilos->reject(fn ($h) => in_array($h->id, $ya))->values();
        $traseros = CaraPuerto::traseros($equipo, $tipo); // #2067
        $puertos = $traseros->whereNotIn('id', MapaRedAsignacionHilo::pluck('device_port_id')->all())->values();
        $conHiloViejo = TroncalesOrganizador::puertosConHilo($puertos->pluck('id'));
        $puertos = $puertos->reject(fn ($p) => isset($conHiloViejo[$p->id]))->values();
        if ($puertoInicial) {
            if (! $traseros->contains('id', $puertoInicial)) {
                throw ValidationException::withMessages(['puerto_inicial_id' => CaraPuerto::AVISO_FRENTE]);
            }
            $puertos = $puertos->filter(fn ($p) => $p->id >= $puertoInicial)->values();
        }
        $ruta = self::rutaDe($site, $equipo, $entradaId);

        $pares = [];
        foreach ($hilos as $i => $h) {
            $p = $puertos[$i] ?? null;
            if (! $p) {
                break;
            }
            $pares[] = ['hilo_id' => $h->id, 'tubo' => $h->buffer, 'hilo' => $h->numero, 'puerto_id' => $p->id, 'puerto' => $p->name];
        }
        $res = ['pares' => $pares, 'sin_puerto' => $hilos->count() - count($pares), 'ya_asignados' => count($ya), 'aplicado' => false];
        if (! $aplicar) {
            return $res;
        }

        DB::transaction(function () use ($pares, $site, $cable, $entradaId, $ruta, $usuario) {
            $ahora = now();
            $filas = $hist = [];
            foreach ($pares as $p) {
                $filas[] = [
                    'layer_id' => $site, 'entrada_id' => $entradaId, 'cable_id' => $cable,
                    'hilo_id' => $p['hilo_id'], 'device_port_id' => $p['puerto_id'],
                    'ruta_connection_id' => $ruta['connection_id'] ?? null, 'largo_px' => $ruta['largo_px'] ?? null,
                    'estado' => 'planeado', 'marcada_por' => $usuario, 'marcada_en' => $ahora,
                    'nota' => null, 'created_at' => $ahora, 'updated_at' => $ahora,
                ];
                $hist[] = self::filaHistoria($site, $p['hilo_id'], $p['puerto_id'], 'asignar', null, 'planeado', $usuario);
            }
            foreach (array_chunk($filas, 500) as $c) {
                DB::table('mapared_asignaciones_hilo')->insert($c);
            }
            self::historiaLote($hist);
        });
        $res['aplicado'] = true;
        $res['deshacer'] = self::tokenDeshacer($site, $usuario, ['tipo' => 'asignar', 'hilo_ids' => array_column($pares, 'hilo_id')]);

        return $res;
    }

    public static function desasignar(int $site, array $hiloIds, ?int $usuario, ?string &$token = null): int
    {
        $filas = [];
        $n = DB::transaction(function () use ($site, $hiloIds, $usuario, &$filas) {
            $hist = [];
            $as = MapaRedAsignacionHilo::where('layer_id', $site)->whereIn('hilo_id', $hiloIds)->get();
            foreach ($as as $a) {
                $hist[] = self::filaHistoria($site, $a->hilo_id, $a->device_port_id, 'desasignar', $a->estado, null, $usuario);
                // #2178: la fusión capturada vuelve con el «Deshacer» (la columna solo se copia si ya existe).
                $filas[] = $a->only(['layer_id', 'entrada_id', 'cable_id', 'hilo_id', 'device_port_id', 'ruta_connection_id', 'largo_px', 'estado', 'marcada_por', 'marcada_en', 'nota'])
                    + array_intersect_key($a->getAttributes(), ['perdida_fusion_db' => 1]);
            }
            self::historiaLote($hist);
            foreach (array_chunk($as->pluck('id')->all(), 500) as $ids) {
                MapaRedAsignacionHilo::whereIn('id', $ids)->delete();
            }

            return $as->count();
        });
        $token = $n ? self::tokenDeshacer($site, $usuario, ['tipo' => 'desasignar', 'filas' => $filas]) : null;

        return $n;
    }

    /**
     * #2178 — pérdida capturada de la fusión de un hilo colocado (dB, dos decimales). null = vuelve a «estimada».
     * Queda en el historial del hilo. @return bool false = ese hilo no está colocado desde el lienzo en este site.
     */
    public static function fusion(int $site, int $hilo, ?float $db, ?int $usuario): bool
    {
        if (! Schema::hasColumn('mapared_asignaciones_hilo', 'perdida_fusion_db')) {
            throw ValidationException::withMessages(['perdida_db' => 'Falta aplicar la migración de la pérdida por fusión.']);
        }

        return DB::transaction(function () use ($site, $hilo, $db, $usuario) {
            $a = MapaRedAsignacionHilo::where('layer_id', $site)->where('hilo_id', $hilo)->lockForUpdate()->first();
            if (! $a) {
                return false;
            }
            $antes = $a->perdida_fusion_db === null ? null : (float) $a->perdida_fusion_db;
            $db = $db === null ? null : round($db, 2);
            if ($antes !== $db) {
                MapaRedAsignacionHilo::where('id', $a->id)->update(['perdida_fusion_db' => $db, 'updated_at' => now()]);
                $texto = fn (?float $v) => $v === null ? 'estimada' : number_format($v, 2).' dB';
                self::historiaLote([self::filaHistoria($site, $hilo, $a->device_port_id, 'fusion', $a->estado, $a->estado, $usuario,
                    'Fusión: '.$texto($antes).' → '.$texto($db))]);
            }

            return true;
        });
    }

    /** Guarda en caché lo necesario para revertir; vale DESHACER_SEGUNDOS y un solo uso. */
    private static function tokenDeshacer(int $site, ?int $usuario, array $datos): string
    {
        $token = bin2hex(random_bytes(16));
        Cache::put('mapared:deshacer:'.$token, ['site' => $site, 'usuario' => $usuario] + $datos, now()->addSeconds(self::DESHACER_SEGUNDOS));

        return $token;
    }

    /** Revierte la última acción amparada por el token. @return int|null filas revertidas; null = token vencido/usado/ajeno. */
    public static function deshacer(int $site, string $token, ?int $usuario): ?int
    {
        $d = Cache::pull('mapared:deshacer:'.$token);
        if (! $d || $d['site'] !== $site || $d['usuario'] !== $usuario) {
            return null;
        }

        return DB::transaction(function () use ($d, $site, $usuario) {
            $hist = [];
            if ($d['tipo'] === 'asignar') {
                $as = MapaRedAsignacionHilo::where('layer_id', $site)->whereIn('hilo_id', $d['hilo_ids'])->get();
                foreach ($as as $a) {
                    $hist[] = self::filaHistoria($site, $a->hilo_id, $a->device_port_id, 'desasignar', $a->estado, null, $usuario, 'Deshacer');
                }
                foreach (array_chunk($as->pluck('id')->all(), 500) as $ids) {
                    MapaRedAsignacionHilo::whereIn('id', $ids)->delete();
                }
                $n = $as->count();
            } elseif ($d['tipo'] === 'desasignar') {
                // Una lectura de lo ocupado en vez de dos consultas por fila.
                $hilos = array_column($d['filas'], 'hilo_id');
                $puertos = array_filter(array_column($d['filas'], 'device_port_id'));
                $ocupados = MapaRedAsignacionHilo::whereIn('hilo_id', $hilos)->orWhereIn('device_port_id', $puertos)->get(['hilo_id', 'device_port_id']);
                $hilosOc = $ocupados->pluck('hilo_id')->flip();
                $puertosOc = $ocupados->pluck('device_port_id')->flip();
                $ahora = now();
                $nuevas = [];
                foreach ($d['filas'] as $f) {
                    if (isset($hilosOc[$f['hilo_id']]) || isset($puertosOc[$f['device_port_id']])) {
                        continue; // ya reasignado por otra vía
                    }
                    if ($f['marcada_en'] instanceof \DateTimeInterface) {
                        $f['marcada_en'] = $f['marcada_en']->format('Y-m-d H:i:s');
                    }
                    $nuevas[] = $f + ['created_at' => $ahora, 'updated_at' => $ahora];
                    $hist[] = self::filaHistoria($site, $f['hilo_id'], $f['device_port_id'], 'asignar', null, $f['estado'], $usuario, 'Deshacer');
                }
                foreach (array_chunk($nuevas, 500) as $c) {
                    DB::table('mapared_asignaciones_hilo')->insert($c);
                }
                $n = count($nuevas);
            } else {
                $as = MapaRedAsignacionHilo::where('layer_id', $site)->whereIn('id', array_column($d['previos'], 'id'))->get()->keyBy('id');
                $ahora = now();
                $n = 0;
                foreach ($d['previos'] as $pv) {
                    $a = $as[$pv['id']] ?? null;
                    if ($a) {
                        $hist[] = self::filaHistoria($site, $a->hilo_id, $a->device_port_id, $pv['estado'] === 'instalado' ? 'instalar' : 'planear', $a->estado, $pv['estado'], $usuario, 'Deshacer');
                        $n++;
                    }
                }
                // Los hilos que vuelven a cada estado previo se actualizan juntos (mismo marcador).
                $grupos = [];
                foreach ($d['previos'] as $pv) {
                    if (isset($as[$pv['id']])) {
                        $grupos[$pv['estado'].'|'.($pv['marcada_por'] ?? '').'|'.($pv['marcada_en'] ?? '')][] = $pv;
                    }
                }
                foreach ($grupos as $g) {
                    MapaRedAsignacionHilo::whereIn('id', array_column($g, 'id'))
                        ->update(['estado' => $g[0]['estado'], 'marcada_por' => $g[0]['marcada_por'], 'marcada_en' => $g[0]['marcada_en'], 'updated_at' => $ahora]);
                }
            }
            self::historiaLote($hist);

            return $n;
        });
    }

    /** Marca planeado|instalado por hilo, tubo, cable o puertos (fila de equipo). */
    public static function marcar(int $site, string $estado, array $f, ?int $usuario, ?string $nota = null, ?string &$token = null): int
    {
        $q = MapaRedAsignacionHilo::where('layer_id', $site);
        if (! empty($f['hilo_ids'])) {
            $q->whereIn('hilo_id', $f['hilo_ids']);
        }
        if (! empty($f['puerto_ids'])) {
            $q->whereIn('device_port_id', $f['puerto_ids']);
        }
        if (! empty($f['cable_id'])) {
            $q->where('cable_id', $f['cable_id']);
            if (isset($f['tubo'])) {
                $q->whereIn('hilo_id', DB::table('mapared_hilos')->where('cable_id', $f['cable_id'])->where('buffer', $f['tubo'])->pluck('id'));
            }
        }

        $previos = [];
        $n = DB::transaction(function () use ($q, $estado, $usuario, $nota, $site, &$previos) {
            $hist = $ids = [];
            foreach ($q->where('estado', '!=', $estado)->get() as $a) {
                $hist[] = self::filaHistoria($site, $a->hilo_id, $a->device_port_id, $estado === 'instalado' ? 'instalar' : 'planear', $a->estado, $estado, $usuario, $nota);
                $previos[] = ['id' => $a->id, 'estado' => $a->estado, 'marcada_por' => $a->marcada_por, 'marcada_en' => $a->marcada_en?->toDateTimeString()];
                $ids[] = $a->id;
            }
            $cambios = ['estado' => $estado, 'marcada_por' => $usuario, 'marcada_en' => now(), 'updated_at' => now()];
            if ($nota !== null) {
                $cambios['nota'] = $nota;
            }
            foreach (array_chunk($ids, 500) as $c) {
                MapaRedAsignacionHilo::whereIn('id', $c)->update($cambios);
            }
            self::historiaLote($hist);

            return count($ids);
        });
        $token = $n ? self::tokenDeshacer($site, $usuario, ['tipo' => 'marcar', 'previos' => $previos]) : null;

        return $n;
    }

    /** Resumen «X de Y instalados» por cable (todo el site) o por entrada. */
    public static function resumen(int $site, ?int $entrada = null): array
    {
        $q = MapaRedAsignacionHilo::where('layer_id', $site);
        if ($entrada) {
            $q->where('entrada_id', $entrada);
        }
        $filas = $q->selectRaw('cable_id, count(*) total, sum(estado = "instalado") instalados')->groupBy('cable_id')->get();

        return [
            'total' => (int) $filas->sum('total'),
            'instalados' => (int) $filas->sum('instalados'),
            'por_cable' => $filas->map(fn ($f) => ['cable_id' => $f->cable_id, 'total' => (int) $f->total, 'instalados' => (int) $f->instalados])->all(),
        ];
    }

    /** Lectura bajo demanda: por entrada y/o equipo. */
    public static function listar(int $site, ?int $entrada, ?int $equipo): array
    {
        $q = DB::table('mapared_asignaciones_hilo as a')
            ->join('mapared_hilos as h', 'h.id', '=', 'a.hilo_id')
            ->join('mapared_devices_ports as p', 'p.id', '=', 'a.device_port_id')
            ->where('a.layer_id', $site);
        if ($entrada) {
            $q->where('a.entrada_id', $entrada);
        }
        if ($equipo) {
            $q->where('p.device_id', $equipo);
        }
        $filas = $q->orderBy('a.cable_id')->orderBy('h.buffer')->orderBy('h.numero')
            ->get(['a.id', 'a.entrada_id', 'a.cable_id', 'a.hilo_id', 'h.buffer as tubo', 'h.numero as hilo', 'h.color',
                'a.device_port_id as puerto_id', 'p.name as puerto', 'p.device_id as equipo_id', 'a.estado', 'a.largo_px',
                'a.marcada_por', 'a.marcada_en', 'a.nota']);

        return ['asignaciones' => $filas, 'resumen' => self::resumen($site, $entrada)];
    }

    public static function historial(int $site, ?int $hilo, int $limite = 100): array
    {
        $q = DB::table(self::HIST)->where('layer_id', $site)->orderByDesc('id')->limit(min($limite, 500));
        if ($hilo) {
            $q->where('hilo_id', $hilo);
        }

        return $q->get()->all();
    }

    /** Ruta persistida (M-S2) que llega a un puerto del equipo, preferentemente de la misma entrada. */
    private static function rutaDe(int $site, int $equipo, ?int $entrada): array
    {
        // Una sola consulta (#2245): puertos del equipo y sus conexiones van como subconsultas.
        $conexiones = DB::table('mapared_devices_ports_connections')->select('id')->whereIn('to_id',
            DB::table('mapared_devices_ports')->select('id')->where('device_id', $equipo));
        $q = MapaRedRutaRejilla::where('layer_id', $site)->whereIn('connection_id', $conexiones);
        if ($entrada) {
            $q->where('entrada_id', $entrada);
        }
        $r = $q->first();

        return $r ? ['connection_id' => $r->connection_id, 'largo_px' => (int) $r->largo_px] : [];
    }

    private static function filaHistoria(int $site, int $hilo, ?int $puerto, string $accion, ?string $antes, ?string $despues, ?int $usuario, ?string $nota = null): array
    {
        return ['layer_id' => $site, 'hilo_id' => $hilo, 'device_port_id' => $puerto, 'accion' => $accion,
            'estado_antes' => $antes, 'estado_despues' => $despues, 'usuario_id' => $usuario, 'nota' => $nota, 'creado_en' => now()];
    }

    /** Historial con un insert por tanda de 500 filas en vez de uno por hilo. */
    private static function historiaLote(array $filas): void
    {
        foreach (array_chunk($filas, 500) as $c) {
            DB::table(self::HIST)->insert($c);
        }
    }
}
