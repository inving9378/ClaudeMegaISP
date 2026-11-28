<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedHilo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2060 — correspondencia entre una troncal dibujada (mapared_layers dialog=route) y su cable (mapared_cables).
 * Primero por la liga `ruta_layer_id`; si no, por nombre, solo cuando UNA sola ruta lleva ese nombre (los nombres
 * genéricos repetidos no identifican un cable). Crear es aditivo e idempotente: nunca modifica un cable existente.
 */
class CableDeRuta
{
    /**
     * @param  array<int,string>  $rutas  id de la ruta => nombre
     * @return array<int,object> id de la ruta => fila de mapared_cables (solo las que ya tienen cable)
     */
    public static function existentes(array $rutas): array
    {
        if (! $rutas) {
            return [];
        }
        $columnas = ['id', 'nombre', 'codigo_tipo', 'numero_hilos', 'ruta_layer_id'];
        $ligados = DB::table('mapared_cables')->whereIn('ruta_layer_id', array_keys($rutas))->get($columnas)->keyBy('ruta_layer_id');
        $nombres = array_values(array_unique($rutas));
        $porNombre = DB::table('mapared_cables')->whereNull('ruta_layer_id')->whereIn('nombre', $nombres)->orderByDesc('id')->get($columnas)
            ->keyBy(fn ($c) => self::clave($c->nombre)); // con repetidos gana el id menor
        $repetidos = $porNombre->isEmpty() ? [] : DB::table('mapared_layers')->where('dialog', 'route')->whereIn('nombre_gen', $nombres)
            ->groupBy('nombre_gen')->havingRaw('count(*) > 1')->pluck('nombre_gen')->map(fn ($n) => self::clave($n))->flip()->all();

        $salida = [];
        foreach ($rutas as $id => $nombre) {
            $k = self::clave($nombre);
            $cable = $ligados[$id] ?? (isset($repetidos[$k]) ? null : ($porNombre[$k] ?? null));
            if ($cable) {
                $salida[$id] = $cable;
            }
        }

        return $salida;
    }

    /** @return int id del cable de la ruta; si no tenía, lo crea con sus hilos y su trazo. */
    public static function asegurar(int $rutaId): int
    {
        return DB::transaction(function () use ($rutaId) {
            // El candado sobre la ruta serializa dos «Agregar» simultáneos.
            $ruta = DB::table('mapared_layers')->where('id', $rutaId)->where('dialog', 'route')->lockForUpdate()->first(['id', 'coords', 'data', 'text', 'project_id']);
            if (! $ruta) {
                throw ValidationException::withMessages(['ruta_id' => 'La troncal ya no existe en el mapa.']);
            }
            $nombre = mb_substr(TroncalesCercanas::nombre($ruta), 0, 255);
            if ($cable = self::existentes([$rutaId => $nombre])[$rutaId] ?? null) {
                return (int) $cable->id;
            }
            $pts = TroncalesCercanas::puntos($ruta->coords);
            if (count($pts) < 2) {
                throw ValidationException::withMessages(['ruta_id' => 'La troncal no tiene trazo en el mapa.']);
            }
            $fibras = TroncalesOrganizador::conBufferCorrido(DB::table('mapared_fibers')->where('fiber_id', $rutaId)
                ->orderBy('parent_buffer')->orderBy('buffer')->orderBy('number')->get(['parent_buffer', 'buffer', 'number', 'color']));
            $total = self::numeroHilos($fibras->count(), $nombre);
            if (! $total) {
                throw ValidationException::withMessages(['ruta_id' => 'La troncal no tiene hilos registrados: configúralos en el mapa y vuelve a intentar.']);
            }
            $porBuffer = $fibras->isEmpty() ? 12 : (int) $fibras->countBy('corrido')->max();
            $lats = array_column($pts, 0);
            $lngs = array_column($pts, 1);
            $ahora = now();
            $id = (int) DB::table('mapared_cables')->insertGetId([
                'nombre' => $nombre, 'codigo_tipo' => self::tipo($total, $nombre), 'numero_hilos' => $total, 'hilos_por_buffer' => $porBuffer,
                'geom_json' => json_encode(['type' => 'LineString', 'coordinates' => array_map(fn ($p) => [$p[1], $p[0]], $pts)]),
                'estado' => 'activo', 'proyecto_id' => $ruta->project_id, 'ruta_layer_id' => $rutaId,
                'lat' => $pts[0][0], 'lng' => $pts[0][1],
                'bbox_min_lat' => min($lats), 'bbox_max_lat' => max($lats), 'bbox_min_lng' => min($lngs), 'bbox_max_lng' => max($lngs),
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            // Sin hilos dibujados (solo el tipo en el nombre) se numeran de 12 en 12.
            $hilos = $fibras->isNotEmpty()
                ? $fibras->values()->map(fn ($f) => [(int) $f->corrido, (int) $f->number, $f->color])
                : collect(range(0, $total - 1))->map(fn ($i) => [intdiv($i, 12) + 1, $i % 12 + 1, config('fibers_color', [])[$i % 12] ?? null]);
            foreach ($hilos->map(fn ($h, $i) => ['cable_id' => $id, 'buffer' => $h[0], 'numero' => $h[1], 'numero_global' => $i + 1,
                'color' => $h[2], 'estado' => 'libre', 'created_at' => $ahora, 'updated_at' => $ahora])->chunk(500) as $lote) {
                MapaRedHilo::insert($lote->values()->all());
            }

            return $id;
        });
    }

    /** Hilos de una ruta: los dibujados; si no hay, el «FOnn» del nombre; 0 = no se sabe. */
    public static function numeroHilos(int $dibujados, string $nombre): int
    {
        return $dibujados ?: (preg_match('/\bFO\s*-?\s*(\d{1,4})\b/i', $nombre, $m) ? (int) $m[1] : 0);
    }

    public static function tipo(int $hilos, string $nombre): ?string
    {
        if (preg_match('/\bFO\s*-?\s*(\d{1,4})\b/i', $nombre, $m)) {
            return 'FO'.$m[1];
        }

        return $hilos ? 'FO'.$hilos : null;
    }

    private static function clave(?string $nombre): string
    {
        return mb_strtolower(trim((string) $nombre));
    }
}
