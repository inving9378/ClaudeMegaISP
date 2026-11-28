<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use Illuminate\Support\Facades\DB;

/**
 * #1478 (M-S8 F2a) — entradas del site con su cable, tubos (color por el helper único #1337) e hilos
 * asignados/instalados (F1), y ruta por rejillas entrada → equipo con su largo. Aditivo: no migra nada;
 * la ruta se guarda en `mapared_rutas_rejilla` (M-S2), ligada a la entrada.
 */
class EntradasSite
{
    /** Por entrada: cable, tubos con hilos totales / asignados / instalados. Pocas consultas, sin N+1. */
    public static function detalle(int $site): array
    {
        $entradas = MapaRedSiteEntrada::where('layer_id', $site)->orderBy('id')->get();
        $cables = $entradas->pluck('cable_id')->filter()->unique()->values();
        $nombres = $cables->isEmpty() ? collect() : DB::table('mapared_cables')->whereIn('id', $cables)->pluck('nombre', 'id');
        $hilos = $cables->isEmpty() ? collect() : DB::table('mapared_hilos')->whereIn('cable_id', $cables)->get(['id', 'cable_id', 'buffer', 'numero'])->groupBy('cable_id');
        $asig = $cables->isEmpty() ? collect() : DB::table('mapared_asignaciones_hilo')->whereIn('cable_id', $cables)->get(['hilo_id', 'estado'])->keyBy('hilo_id');
        $rutas = MapaRedRutaRejilla::where('layer_id', $site)->whereNotNull('entrada_id')->get()->groupBy('entrada_id');

        return $entradas->map(function ($e) use ($nombres, $hilos, $asig, $rutas) {
            $tubos = [];
            foreach (($hilos[$e->cable_id] ?? collect())->groupBy('buffer') as $buffer => $hs) {
                $color = FiberColorScheme::posicion((int) $buffer)['fibra'];
                $a = $hs->map(fn ($h) => $asig[$h->id]->estado ?? null)->filter();
                $tubos[] = ['tubo' => (int) $buffer, 'color' => $color['nombre'], 'hex' => $color['hex'], 'hilos' => $hs->count(),
                    'asignados' => $a->count(), 'instalados' => $a->filter(fn ($s) => $s === 'instalado')->count(),
                    // #1982: números de hilo ligados a un puerto trasero — misma fuente que «asignados».
                    'hilos_asignados' => $hs->filter(fn ($h) => isset($asig[$h->id]))->pluck('numero')->map(fn ($n) => (int) $n)->values()->all()];
            }

            return ['id' => $e->id, 'nombre' => $e->nombre, 'lado' => $e->lado, 'posicion' => $e->posicion, 'tipo' => $e->tipo, 'cable_id' => $e->cable_id,
                'cable' => $nombres[$e->cable_id] ?? null, 'tubos' => $tubos,
                'hilos' => array_sum(array_column($tubos, 'hilos')),
                'asignados' => array_sum(array_column($tubos, 'asignados')),
                'instalados' => array_sum(array_column($tubos, 'instalados')),
                'rutas' => ($rutas[$e->id] ?? collect())->map(fn ($r) => ['connection_id' => $r->connection_id, 'largo_px' => (int) $r->largo_px])->values()];
        })->values()->all();
    }

    /** Puertos traseros del equipo con su estado (libre/asignado), para elegir destino de la ruta. */
    public static function puertosTraseros(int $equipo): array
    {
        $puertos = CaraPuerto::traseros($equipo); // #2067
        $usados = DB::table('mapared_asignaciones_hilo')->whereIn('device_port_id', $puertos->pluck('id'))->pluck('estado', 'device_port_id');

        // #1480: conexión ya hecha en el puerto (lienzo), a la que se amarra la ruta por rejillas.
        $conexiones = DB::table('mapared_devices_ports_connections')
            ->where(fn ($q) => $q->whereIn('to_id', $puertos->pluck('id'))->orWhereIn('from_id', $puertos->pluck('id')))
            ->get(['id', 'from_id', 'to_id']);
        $conexionDe = fn ($pid) => $conexiones->first(fn ($c) => $c->to_id == $pid || $c->from_id == $pid)->id ?? null;

        $conHiloViejo = TroncalesOrganizador::puertosConHilo($puertos->pluck('id')); // #2037

        return $puertos->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->name, 'libre' => ! isset($usados[$p->id]) && ! isset($conHiloViejo[$p->id]), 'estado' => $usados[$p->id] ?? null, 'conexion_id' => $conexionDe($p->id)])->all();
    }

    /** Ruta por rejillas entre dos puntos (los mide la pantalla). null si ninguna rejilla sirve. */
    public static function proponer(int $site, array $desde, array $hasta): ?array
    {
        $rejillas = MapaRedRejilla::where('layer_id', $site)->get(['id', 'puntos'])->map(fn ($r) => ['id' => $r->id, 'puntos' => $r->puntos])->all();

        return EnrutadorRejillas::ruta(self::punto($desde), self::punto($hasta), $rejillas);
    }

    /** Guarda la ruta de una conexión del site ligada a la entrada, con su largo. */
    public static function guardar(int $site, int $entrada, int $conexion, array $desde, array $hasta): array
    {
        $desde = self::punto($desde);
        $hasta = self::punto($hasta);
        $ruta = self::proponer($site, $desde, $hasta);
        if (! $ruta) {
            return ['guardada' => false, 'aviso' => 'Ninguna rejilla del site sirve para esa ruta.'];
        }
        $fila = MapaRedRutaRejilla::firstOrNew(['connection_id' => $conexion]);
        $fila->fill(['layer_id' => $site, 'entrada_id' => $entrada, 'desde' => $desde, 'hasta' => $hasta,
            'rejillas' => $ruta['rejillas'], 'puntos' => $ruta['puntos'], 'largo_px' => $ruta['largo_px']])->save();

        return ['guardada' => true, 'connection_id' => $conexion, 'entrada_id' => $entrada] + $ruta;
    }

    private static function punto(array $p): array
    {
        return ['x' => (int) $p['x'], 'y' => (int) $p['y']];
    }
}
